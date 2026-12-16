<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\DailyClosing;
use App\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DailyClosingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $range = $request->query('range', 'day');
        $closing = null;
        if ($range === 'day') {
            $validated = $request->validate(['date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']]);
            $date = $validated['date'];
            $start = CarbonImmutable::parse($date, $business->timezone)->startOfDay();
            $end = $start->isSameDay(CarbonImmutable::now($business->timezone)) ? CarbonImmutable::now($business->timezone) : $start->endOfDay();
            $closing = $business->dailyClosings()->whereDate('business_date', $date)->first();
        } else {
            [$start, $end] = DateRange::forBusiness($request, $business);
            $date = $start->toDateString();
        }
        $summary = $closing ? collect($closing->only([
            'sales_total', 'sales_count', 'payments_total', 'payments_count',
            'unmatched_count', 'expenses_total', 'expenses_count',
        ]))->all() : $this->totals($business, $start, $end);

        return response()->json(['data' => [
            'date' => $date,
            'range' => $range,
            'currency' => $business->currency,
            'summary' => $summary,
            'closing' => $closing,
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $date = $validated['date'];

        $closing = DB::transaction(function () use ($request, $business, $date, $validated) {
            Business::query()->whereKey($business->id)->lockForUpdate()->firstOrFail();
            if ($business->dailyClosings()->whereDate('business_date', $date)->exists()) {
                return null;
            }

            $start = CarbonImmutable::parse($date, $business->timezone)->startOfDay();
            $summary = $this->totals($business, $start, $start->endOfDay());
            $closing = $business->dailyClosings()->create([
                ...$summary,
                'closed_by' => $request->user()->id,
                'business_date' => $date,
                'currency' => $business->currency,
                'note' => $validated['note'] ?? null,
                'closed_at' => CarbonImmutable::now($business->timezone),
            ]);

            AuditLog::create([
                'business_id' => $business->id,
                'actor_id' => $request->user()->id,
                'event' => 'daily_closing.recorded',
                'subject_type' => DailyClosing::class,
                'subject_id' => $closing->id,
                'after_state' => [...$summary, 'business_date' => $date, 'currency' => $business->currency],
                'reason' => $validated['note'] ?? 'Daily financial closing recorded.',
            ]);

            return $closing;
        });

        if ($closing === null) {
            return response()->json(['message' => 'This business date has already been closed.'], 409);
        }

        return response()->json(['data' => $closing], 201);
    }

    /** @return array{sales_total:int,sales_count:int,payments_total:int,payments_count:int,unmatched_count:int,expenses_total:int,expenses_count:int} */
    private function totals(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $sales = $business->sales()->whereDoesntHave('correction')->whereBetween('sold_at', [$start, $end])
            ->selectRaw('COUNT(*) as row_count, COALESCE(SUM(amount), 0) as row_total')->first();
        $payments = $business->financialTransactions()->whereDoesntHave('correction')->whereBetween('occurred_at', [$start, $end])->where('status', '<>', 'duplicate')
            ->selectRaw('COUNT(*) as row_count, COALESCE(SUM(amount), 0) as row_total')
            ->selectRaw("SUM(CASE WHEN status IN ('unmatched', 'review') THEN 1 ELSE 0 END) as unmatched_count")->first();
        $expenses = $business->expenses()->whereDoesntHave('correction')->whereBetween('incurred_at', [$start, $end])
            ->selectRaw('COUNT(*) as row_count, COALESCE(SUM(amount), 0) as row_total')->first();

        return [
            'sales_total' => (int) $sales->row_total,
            'sales_count' => (int) $sales->row_count,
            'payments_total' => (int) $payments->row_total,
            'payments_count' => (int) $payments->row_count,
            'unmatched_count' => (int) $payments->unmatched_count,
            'expenses_total' => (int) $expenses->row_total,
            'expenses_count' => (int) $expenses->row_count,
        ];
    }
}
