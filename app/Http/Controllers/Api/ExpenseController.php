<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $validated = $request->validate([
            'period' => ['sometimes', 'in:today,week,month'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $period = $validated['period'] ?? 'month';
        $now = CarbonImmutable::now($business->timezone);
        $start = match ($period) {
            'today' => $now->startOfDay(),
            'week' => $now->startOfWeek(CarbonImmutable::MONDAY)->startOfDay(),
            default => $now->startOfMonth()->startOfDay(),
        };

        $query = $business->expenses()->whereBetween('incurred_at', [$start, $period === 'today' ? $now->endOfDay() : $now]);
        $summary = (clone $query)->whereDoesntHave('correction')->selectRaw('COUNT(*) as expense_count')->selectRaw('COALESCE(SUM(amount), 0) as expense_total')->first();
        $expenses = (clone $query)->with(['paymentChannel:id,name,type', 'correction'])->latest('incurred_at')->paginate(25);

        return response()->json([
            'data' => [
                'period' => $period,
                'currency' => $business->currency,
                'summary' => ['count' => (int) $summary->expense_count, 'total' => (int) $summary->expense_total],
                'expenses' => $expenses->items(),
                'categories' => $business->expenseCategories()->where('is_active', true)->orderBy('name')->get(['slug as value', 'name as label']),
                'pagination' => [
                    'current_page' => $expenses->currentPage(),
                    'last_page' => $expenses->lastPage(),
                    'per_page' => $expenses->perPage(),
                    'total' => $expenses->total(),
                ],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $validated = $request->validate([
            'payment_channel_id' => [
                'required', 'integer',
                Rule::exists('payment_channels', 'id')->where(fn (Builder $query) => $query
                    ->where('business_id', $business->id)->where('is_active', true)),
            ],
            'category' => [
                'required', 'string',
                Rule::exists('expense_categories', 'slug')->where(fn (Builder $query) => $query
                    ->where('is_active', true)
                    ->where(fn (Builder $scope) => $scope->whereNull('business_id')->orWhere('business_id', $business->id))),
            ],
            'description' => ['required', 'string', 'max:180'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'receipt_reference' => ['nullable', 'string', 'max:100'],
            'incurred_at' => ['required', 'date', 'before_or_equal:now'],
        ]);

        $expense = DB::transaction(function () use ($request, $business, $validated) {
            $lockedBusiness = Business::query()->whereKey($business->id)->lockForUpdate()->firstOrFail();
            $paymentChannel = $lockedBusiness->paymentChannels()->whereKey($validated['payment_channel_id'])->lockForUpdate()->firstOrFail();
            abort_unless($paymentChannel->is_active, 409, 'This payment channel was disabled. Choose an active channel and try again.');
            $expense = $lockedBusiness->expenses()->create([
                ...$validated,
                'recorded_by' => $request->user()->id,
                'currency' => $lockedBusiness->currency,
            ]);

            AuditLog::create([
                'business_id' => $lockedBusiness->id,
                'actor_id' => $request->user()->id,
                'event' => 'expense.recorded',
                'subject_type' => $expense::class,
                'subject_id' => $expense->id,
                'after_state' => [
                    'category' => $expense->category,
                    'amount' => $expense->amount,
                    'currency' => $expense->currency,
                    'payment_channel_id' => $expense->payment_channel_id,
                    'incurred_at' => $expense->incurred_at->toIso8601String(),
                ],
                'reason' => 'Expense recorded by a business user.',
            ]);

            return $expense;
        });

        return response()->json(['data' => $expense->load('paymentChannel:id,name,type')], 201);
    }
}
