<?php

namespace App\Services;

use App\Models\Business;
use App\Models\AuditLog;
use App\Models\FinancialTransaction;
use App\Services\BusinessAttentionNotifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReconciliationService
{
    public function __construct(private readonly BusinessAttentionNotifier $notifier) {}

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
                ->whereDoesntHave('correction')
                ->whereNull('sale_id')
                ->orderBy('occurred_at')
                ->lockForUpdate()
                ->chunkById(100, function ($transactions) use ($business, &$summary) {
                    foreach ($transactions as $transaction) {
                        $candidates = $business->sales()
                            ->where('amount', $transaction->amount)
                            ->whereDoesntHave('correction')
                            ->whereBetween('sold_at', [
                                Carbon::instance($transaction->occurred_at)->subHours(24),
                                Carbon::instance($transaction->occurred_at)->addHours(24),
                            ])
                            ->whereDoesntHave('financialTransactions', fn ($query) => $query->whereDoesntHave('correction'))
                            ->orderBy('sold_at')
                            ->limit(2)
                            ->lockForUpdate()
                            ->get();

                        if ($candidates->count() === 1) {
                            $before = ['sale_id' => null, 'status' => $transaction->status];
                            $transaction->forceFill([
                                'sale_id' => $candidates->first()->id,
                                'status' => 'matched',
                            ])->save();
                            AuditLog::create([
                                'business_id' => $business->id,
                                'event' => 'transaction.auto_matched',
                                'subject_type' => FinancialTransaction::class,
                                'subject_id' => $transaction->id,
                                'before_state' => $before,
                                'after_state' => ['sale_id' => $candidates->first()->id, 'status' => 'matched'],
                                'reason' => 'One exact-amount sale was found within 24 hours of the payment.',
                            ]);
                            $summary['matched']++;
                        } elseif ($candidates->count() > 1) {
                            $before = ['sale_id' => null, 'status' => $transaction->status];
                            $transaction->forceFill(['status' => 'review'])->save();
                            AuditLog::create([
                                'business_id' => $business->id,
                                'event' => 'transaction.flagged_for_review',
                                'subject_type' => FinancialTransaction::class,
                                'subject_id' => $transaction->id,
                                'before_state' => $before,
                                'after_state' => ['sale_id' => null, 'status' => 'review'],
                                'reason' => 'More than one exact-amount sale was found within 24 hours of the payment.',
                            ]);
                            $this->notifier->reviewPayment($business, $transaction);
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
