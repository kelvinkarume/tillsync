<?php

namespace App\Services;

use App\Models\Business;
use App\Models\FinancialTransaction;
use App\Notifications\BusinessAttentionNotification;
use Illuminate\Support\Facades\Notification;

class BusinessAttentionNotifier
{
    public function unmatchedPayment(Business $business, FinancialTransaction $transaction): void
    {
        $this->send($business, $transaction, 'payment.unmatched', 'Payment needs matching',
            'A payment of '.number_format($transaction->amount).' '.$transaction->currency.' has no matching sale yet.');
    }

    public function reviewPayment(Business $business, FinancialTransaction $transaction): void
    {
        $this->send($business, $transaction, 'payment.review', 'Payment needs review',
            'More than one sale could match this payment. Review the possible matches.');
    }

    private function send(Business $business, FinancialTransaction $transaction, string $event, string $title, string $message): void
    {
        $members = $business->users()->wherePivotIn('role', ['owner', 'manager', 'accountant'])->get();
        Notification::send($members, new BusinessAttentionNotification(
            (int) $business->id,
            $event,
            $title,
            $message,
            FinancialTransaction::class,
            (int) $transaction->id,
        ));
    }
}
