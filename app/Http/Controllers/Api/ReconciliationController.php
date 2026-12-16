<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\FinancialTransaction;
use App\Models\Sale;
use App\Services\ReconciliationService;
use App\Support\DateRange;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReconciliationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $validated = $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        [$start, $end] = DateRange::forBusiness($request, $business);

        $transactions = $business->financialTransactions()
            ->whereIn('status', ['unmatched', 'review'])
            ->whereDoesntHave('correction')
            ->whereBetween('occurred_at', [$start, $end])
            ->with('paymentChannel:id,name,type')
            ->latest('occurred_at')
            ->paginate(25, ['*'], 'page', $validated['page'] ?? 1)
            ->through(function (FinancialTransaction $transaction) use ($business) {
                $candidates = $business->sales()
                    ->where('amount', $transaction->amount)
                    ->whereDoesntHave('correction')
                    ->whereBetween('sold_at', [
                        $transaction->occurred_at->subDays(30),
                        $transaction->occurred_at->addDays(30),
                    ])
                    ->whereDoesntHave('financialTransactions', fn ($query) => $query->whereDoesntHave('correction'))
                    ->latest('sold_at')
                    ->limit(10)
                    ->get(['id', 'reference', 'customer_name', 'amount', 'sold_at']);

                return [
                    'id' => $transaction->id,
                    'transaction_code' => $transaction->transaction_code,
                    'payer_name' => $transaction->payer_name,
                    'payment_channel' => $transaction->paymentChannel?->name,
                    'amount' => (int) $transaction->amount,
                    'currency' => $transaction->currency,
                    'status' => $transaction->status,
                    'occurred_at' => $transaction->occurred_at,
                    'candidates' => $candidates,
                ];
            });

        $auditLogs = $business->auditLogs()
            ->whereIn('event', ['transaction.auto_matched', 'transaction.flagged_for_review', 'transaction.manually_matched'])
            ->whereBetween('created_at', [$start, $end])
            ->latest('created_at')
            ->limit(25)
            ->get(['id', 'actor_id', 'event', 'subject_type', 'subject_id', 'before_state', 'after_state', 'reason', 'created_at']);

        return response()->json(['data' => ['transactions' => $transactions, 'audit_logs' => $auditLogs]]);
    }

    public function run(Request $request, ReconciliationService $reconciliation): JsonResponse
    {
        return response()->json([
            'data' => $reconciliation->reconcile($request->attributes->get('currentBusiness')),
        ]);
    }

    public function match(Request $request, string $business, string $transaction): JsonResponse
    {
        /** @var Business $currentBusiness */
        $currentBusiness = $request->attributes->get('currentBusiness');
        $validated = $request->validate([
            'sale_id' => [
                'required', 'integer',
                Rule::exists('sales', 'id')->where(fn (Builder $query) => $query->where('business_id', $currentBusiness->id)),
            ],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $result = DB::transaction(function () use ($request, $currentBusiness, $transaction, $validated) {
            $payment = $currentBusiness->financialTransactions()->whereKey($transaction)->lockForUpdate()->firstOrFail();

            abort_if($payment->correction()->exists(), 409, 'This payment has been voided and cannot be reconciled.');

            if (! in_array($payment->status, ['unmatched', 'review'], true) || $payment->sale_id !== null) {
                abort(409, 'This payment has already been reconciled or is not available for matching.');
            }

            $sale = $currentBusiness->sales()->whereKey($validated['sale_id'])->lockForUpdate()->firstOrFail();

            abort_if($sale->correction()->exists(), 409, 'This sale has been voided and cannot be matched.');

            if ((int) $sale->amount !== (int) $payment->amount) {
                throw ValidationException::withMessages(['sale_id' => 'The sale amount must equal the payment amount.']);
            }

            if ($sale->financialTransactions()->whereDoesntHave('correction')->exists()) {
                abort(409, 'This sale is already linked to a payment.');
            }

            $before = ['sale_id' => $payment->sale_id, 'status' => $payment->status];
            $payment->forceFill(['sale_id' => $sale->id, 'status' => 'matched'])->save();

            AuditLog::create([
                'business_id' => $currentBusiness->id,
                'actor_id' => $request->user()->id,
                'event' => 'transaction.manually_matched',
                'subject_type' => FinancialTransaction::class,
                'subject_id' => $payment->id,
                'before_state' => $before,
                'after_state' => ['sale_id' => $sale->id, 'status' => 'matched'],
                'reason' => $validated['reason'],
            ]);

            return $payment->load(['paymentChannel:id,name,type', 'sale:id,reference']);
        });

        return response()->json(['data' => $result]);
    }
}
