<?php

namespace App\Services;

use App\Models\Business;
use App\Models\FinancialTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReconciliationService
{
    /**
     * Match only a single exact-amount sale recorded within 24 hours of a payment.
     * Ambiguous candidates are marked for review; no financial amount is rewritten.
     *
     * @return array{matched: int, needs_review: int, unmatched: int}
     */
    public function reconcile(Business $business): array
    {
        return DB::transaction(function () use ($business) {
            $summary = ['matched' => 0, 'needs_review' => 0, 'unmatched' => 0];

            $business->financialTransactions()
                ->where('status', 'unmatched')
                ->whereNull('sale_id')
                ->orderBy('occurred_at')
                ->lockForUpdate()
                ->chunkById(100, function ($transactions) use ($business, &$summary) {
                    foreach ($transactions as $transaction) {
                        $candidates = $business->sales()
                            ->where('amount', $transaction->amount)
                            ->whereBetween('sold_at', [
                                Carbon::instance($transaction->occurred_at)->subHours(24),
                                Carbon::instance($transaction->occurred_at)->addHours(24),
                            ])
                            ->whereDoesntHave('financialTransactions')
                            ->orderBy('sold_at')
                            ->limit(2)
                            ->lockForUpdate()
                            ->get();

                        if ($candidates->count() === 1) {
                            $transaction->forceFill([
                                'sale_id' => $candidates->first()->id,
                                'status' => 'matched',
                            ])->save();
                            $summary['matched']++;
                        } elseif ($candidates->count() > 1) {
                            $transaction->forceFill(['status' => 'review'])->save();
                            $summary['needs_review']++;
                        } else {
                            $summary['unmatched']++;
                        }
                    }
                });

            return $summary;
        });
    }
}
