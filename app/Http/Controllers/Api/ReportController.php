<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $validated = $request->validate([
            'period' => ['sometimes', 'in:daily,weekly,monthly'],
            'date' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $period = $validated['period'] ?? 'daily';
        $anchor = CarbonImmutable::parse($validated['date'] ?? 'today', $business->timezone);
        $now = CarbonImmutable::now($business->timezone);
        $start = match ($period) {
            'weekly' => $anchor->startOfWeek(CarbonImmutable::MONDAY)->startOfDay(),
            'monthly' => $anchor->startOfMonth()->startOfDay(),
            default => $anchor->startOfDay(),
        };
        $periodEnd = match ($period) {
            'weekly' => $start->addDays(6)->endOfDay(),
            'monthly' => $start->endOfMonth(),
            default => $start->endOfDay(),
        };
        $end = $periodEnd->greaterThan($now) ? $now : $periodEnd;
        $transactions = $business->financialTransactions()->whereDoesntHave('correction')->whereBetween('occurred_at', [$start, $end]);
        $sales = $business->sales()->whereDoesntHave('correction')->whereBetween('sold_at', [$start, $end]);
        $expenses = $business->expenses()->whereDoesntHave('correction')->whereBetween('incurred_at', [$start, $end]);

        $paymentSummary = (clone $transactions)->where('status', '<>', 'duplicate')
            ->selectRaw('COUNT(*) as item_count, COALESCE(SUM(amount), 0) as item_total')
            ->selectRaw("SUM(CASE WHEN status = 'matched' THEN 1 ELSE 0 END) as matched_count")
            ->selectRaw("SUM(CASE WHEN status IN ('unmatched', 'review') THEN 1 ELSE 0 END) as attention_count")
            ->first();
        $salesSummary = (clone $sales)->selectRaw('COUNT(*) as item_count, COALESCE(SUM(amount), 0) as item_total')->first();
        $expenseSummary = (clone $expenses)->selectRaw('COUNT(*) as item_count, COALESCE(SUM(amount), 0) as item_total')->first();
        $transactionCount = (int) $paymentSummary->item_count;

        $channels = (clone $transactions)->where('financial_transactions.status', '<>', 'duplicate')
            ->leftJoin('payment_channels as channels', 'channels.id', '=', 'financial_transactions.payment_channel_id')
            ->selectRaw("COALESCE(channels.name, 'Unassigned') as name")
            ->selectRaw('COUNT(*) as transaction_count')
            ->selectRaw('COALESCE(SUM(financial_transactions.amount), 0) as amount')
            ->groupBy('channels.name')->orderByDesc('amount')->get()
            ->map(fn ($channel) => ['name' => $channel->name, 'count' => (int) $channel->transaction_count, 'amount' => (int) $channel->amount]);

        $bucketExpression = $period === 'daily'
            ? (DB::connection()->getDriverName() === 'sqlite'
                ? "CAST(strftime('%H', occurred_at) AS INTEGER)"
                : 'HOUR(occurred_at)')
            : 'DATE(occurred_at)';
        $paymentBuckets = (clone $transactions)->where('status', '<>', 'duplicate')
            ->selectRaw("{$bucketExpression} as bucket")->selectRaw('SUM(amount) as amount')->groupBy('bucket')->pluck('amount', 'bucket');
        $salesBuckets = (clone $sales)->selectRaw('DATE(sold_at) as bucket')->selectRaw('SUM(amount) as amount')->groupBy('bucket')->pluck('amount', 'bucket');
        $expenseBuckets = (clone $expenses)->selectRaw('DATE(incurred_at) as bucket')->selectRaw('SUM(amount) as amount')->groupBy('bucket')->pluck('amount', 'bucket');

        $bucketCount = match ($period) {
            'weekly' => 7,
            'monthly' => $start->daysInMonth,
            default => 24,
        };
        $trend = collect(range(0, $bucketCount - 1))->map(function ($index) use ($period, $start, $end, $paymentBuckets, $salesBuckets, $expenseBuckets, $business) {
            $pointDate = $period === 'daily' ? null : $start->addDays($index);
            if ($pointDate && $pointDate->greaterThan($end)) {
                return null;
            }
            $key = $period === 'daily' ? $index : $pointDate->toDateString();
            $label = $period === 'daily'
                ? CarbonImmutable::createFromTime($index, 0, 0, $business->timezone)->format('g A')
                : ($period === 'weekly' ? $pointDate->format('D j') : $pointDate->format('j'));

            return [
                'label' => $label,
                'date' => $pointDate?->toDateString(),
                'sales' => (int) ($salesBuckets[$key] ?? 0),
                'payments' => (int) ($paymentBuckets[(string) $key] ?? $paymentBuckets[$key] ?? 0),
                'expenses' => (int) ($expenseBuckets[$key] ?? 0),
            ];
        })->filter()->values();

        return response()->json(['data' => [
            'period' => $period,
            'date' => $anchor->toDateString(),
            'range' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
            'currency' => $business->currency,
            'summary' => [
                'sales_total' => (int) $salesSummary->item_total,
                'sales_count' => (int) $salesSummary->item_count,
                'payments_total' => (int) $paymentSummary->item_total,
                'payments_count' => $transactionCount,
                'matched_count' => (int) $paymentSummary->matched_count,
                'attention_count' => (int) $paymentSummary->attention_count,
                'reconciliation_rate' => $transactionCount > 0 ? round(((int) $paymentSummary->matched_count / $transactionCount) * 100, 1) : 0,
                'expenses_total' => (int) $expenseSummary->item_total,
                'expenses_count' => (int) $expenseSummary->item_count,
                'net_after_expenses' => (int) $paymentSummary->item_total - (int) $expenseSummary->item_total,
            ],
            'channels' => $channels,
            'trend' => $trend,
        ]]);
    }
}
