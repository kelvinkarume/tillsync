<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $validated = $request->validate(['period' => ['sometimes', 'in:today,week,month']]);
        $period = $validated['period'] ?? 'today';
        $timezone = $business->timezone;
        $now = CarbonImmutable::now($timezone);

        $start = match ($period) {
            'week' => $now->startOfWeek(CarbonImmutable::MONDAY)->startOfDay(),
            'month' => $now->startOfMonth()->startOfDay(),
            default => $now->startOfDay(),
        };
        $end = $period === 'today' ? $now->endOfDay() : $now;

        /** @var HasMany $query */
        $query = $business->financialTransactions()->whereDoesntHave('correction')->whereBetween('occurred_at', [$start, $end]);

        $summary = (clone $query)->leftJoin('payment_channels as channels', 'channels.id', '=', 'financial_transactions.payment_channel_id')
            ->selectRaw('COUNT(*) as transaction_count')
            ->selectRaw('COALESCE(SUM(financial_transactions.amount), 0) as received_total')
            ->selectRaw("SUM(CASE WHEN financial_transactions.status = 'matched' THEN 1 ELSE 0 END) as matched_count")
            ->selectRaw("SUM(CASE WHEN financial_transactions.status IN ('unmatched', 'review', 'duplicate') THEN 1 ELSE 0 END) as attention_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN channels.type = 'cash' THEN financial_transactions.amount ELSE 0 END), 0) as cash_total")
            ->selectRaw("SUM(CASE WHEN channels.type = 'cash' THEN 1 ELSE 0 END) as cash_count")
            ->first();

        $channels = (clone $query)
            ->leftJoin('payment_channels as channels', 'channels.id', '=', 'financial_transactions.payment_channel_id')
            ->selectRaw("COALESCE(channels.type, 'other') as type")
            ->selectRaw("COALESCE(channels.name, 'Other') as name")
            ->selectRaw('COUNT(*) as transaction_count')
            ->selectRaw('SUM(financial_transactions.amount) as amount')
            ->groupBy('channels.type', 'channels.name')
            ->orderByDesc('amount')
            ->get()
            ->map(function ($channel) use ($summary) {
                $total = (int) $summary->received_total;

                return [
                    'type' => $channel->type,
                    'name' => $channel->name,
                    'transaction_count' => (int) $channel->transaction_count,
                    'amount' => (int) $channel->amount,
                    'percentage' => $total > 0 ? round(((int) $channel->amount / $total) * 100, 1) : 0,
                ];
            });

        $activityExpression = $period === 'today'
            ? (DB::connection()->getDriverName() === 'sqlite'
                ? "CAST(strftime('%H', occurred_at) AS INTEGER)"
                : 'HOUR(occurred_at)')
            : (DB::connection()->getDriverName() === 'sqlite'
                ? "DATE(occurred_at)"
                : 'DATE(occurred_at)');

        $activityTotals = (clone $query)
            ->selectRaw("{$activityExpression} as bucket")
            ->selectRaw('SUM(amount) as amount')
            ->groupBy('bucket')
            ->pluck('amount', 'bucket');

        $activity = $period === 'today'
            ? collect(range(0, 23))->map(fn ($hour) => [
                'label' => CarbonImmutable::createFromTime($hour, 0, 0, $timezone)->format('g A'),
                'amount' => (int) ($activityTotals[(string) $hour] ?? $activityTotals[$hour] ?? 0),
            ])
            : collect(range(0, $period === 'week' ? 6 : $now->day - 1))->map(function ($index) use ($period, $start, $activityTotals) {
                $date = $start->addDays($index);
                $key = $date->toDateString();

                return [
                    'label' => $period === 'week' ? $date->format('D') : $date->format('j'),
                    'amount' => (int) ($activityTotals[$key] ?? 0),
                ];
            });

        $recentTransactions = $business->financialTransactions()
            ->with(['paymentChannel:id,name,type', 'correction'])
            ->whereBetween('occurred_at', [$start, $end])
            ->latest('occurred_at')
            ->limit(5)
            ->get()
            ->map(fn ($transaction) => [
                'id' => $transaction->id,
                'payer_name' => $transaction->payer_name ?: 'Customer',
                'payer_phone' => $transaction->payer_phone,
                'transaction_code' => $transaction->transaction_code,
                'channel_name' => $transaction->paymentChannel?->name ?? 'Unassigned channel',
                'channel_type' => $transaction->paymentChannel?->type ?? 'other',
                'amount' => (int) $transaction->amount,
                'currency' => $transaction->currency,
                'status' => $transaction->correction ? 'voided' : $transaction->status,
                'is_voided' => $transaction->correction !== null,
                'occurred_at' => $transaction->occurred_at->timezone($timezone)->toIso8601String(),
            ]);

        $count = (int) $summary->transaction_count;

        return response()->json([
            'data' => [
                'period' => $period,
                'currency' => $business->currency,
                'timezone' => $business->timezone,
                'summary' => [
                    'received_total' => (int) $summary->received_total,
                    'transaction_count' => $count,
                    'matched_count' => (int) $summary->matched_count,
                    'attention_count' => (int) $summary->attention_count,
                    'reconciliation_rate' => $count > 0 ? round(((int) $summary->matched_count / $count) * 100, 1) : 0,
                    'cash_total' => (int) $summary->cash_total,
                    'cash_count' => (int) $summary->cash_count,
                ],
                'channels' => $channels,
                'activity' => $activity,
                'recent_transactions' => $recentTransactions,
            ],
        ]);
    }
}
