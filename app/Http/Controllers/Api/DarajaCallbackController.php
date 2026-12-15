<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FinancialTransaction;
use App\Models\PaymentChannel;
use App\Services\DarajaCallbackUrl;
use App\Services\ReconciliationService;
use App\Services\BusinessAttentionNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class DarajaCallbackController extends Controller
{
    public function __invoke(
        Request $request,
        string $channel,
        string $signature,
        string $kind,
        DarajaCallbackUrl $callbackUrls,
        ReconciliationService $reconciliation,
        BusinessAttentionNotifier $notifier,
    ): JsonResponse {
        $paymentChannel = PaymentChannel::with('business')->find($channel);

        abort_unless(
            $paymentChannel
                && in_array($paymentChannel->type, ['mpesa_till', 'mpesa_paybill'], true)
                && $paymentChannel->is_active
                && hash_equals($callbackUrls->signature($paymentChannel), $signature),
            404,
        );

        $payload = $request->all();
        $shortCode = $payload['BusinessShortCode'] ?? $payload['ShortCode'] ?? null;
        $payload['BusinessShortCode'] = is_scalar($shortCode) ? (string) $shortCode : null;
        $shortCodeCheck = Validator::make($payload, [
            'BusinessShortCode' => ['required', 'string', 'max:20'],
        ]);

        if ($shortCodeCheck->fails() || ! hash_equals((string) $paymentChannel->account_reference, (string) $payload['BusinessShortCode'])) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid business short code.']);
        }

        if ($kind === 'validation') {
            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }

        $validator = Validator::make($payload, [
            'TransID' => ['required', 'string', 'max:64'],
            'TransTime' => ['required', 'date_format:YmdHis'],
            'TransAmount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'BillRefNumber' => ['nullable', 'string', 'max:120'],
            'InvoiceNumber' => ['nullable', 'string', 'max:120'],
            'MSISDN' => ['nullable', 'string', 'max:20'],
            'FirstName' => ['nullable', 'string', 'max:100'],
            'MiddleName' => ['nullable', 'string', 'max:100'],
            'LastName' => ['nullable', 'string', 'max:100'],
            'TransactionType' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            Log::notice('Rejected invalid Daraja C2B callback.', [
                'channel_id' => $paymentChannel->id,
                'fields' => array_keys($validator->errors()->toArray()),
            ]);

            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid transaction details.']);
        }

        $data = $validator->validated();
        $occurredAt = CarbonImmutable::createFromFormat(
            '!YmdHis',
            $data['TransTime'],
            $paymentChannel->business->timezone,
        );

        if (! $occurredAt) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid transaction time.']);
        }

        $transactionId = strtoupper($data['TransID']);
        $amount = (int) $data['TransAmount'];
        $payerName = collect([$data['FirstName'] ?? null, $data['MiddleName'] ?? null, $data['LastName'] ?? null])
            ->filter(fn ($part) => filled($part))->implode(' ');
        $fingerprint = hash('sha256', json_encode([
            'transaction_id' => $transactionId,
            'short_code' => (string) $payload['BusinessShortCode'],
            'amount' => $amount,
            'occurred_at' => $occurredAt->toIso8601String(),
            'bill_reference' => $data['BillRefNumber'] ?? null,
            'phone' => $data['MSISDN'] ?? null,
        ], JSON_THROW_ON_ERROR));

        try {
            $outcome = DB::transaction(function () use ($paymentChannel, $data, $transactionId, $amount, $occurredAt, $payerName, $fingerprint) {
                $existing = $paymentChannel->business->financialTransactions()
                    ->where('source', 'daraja_c2b')
                    ->where('external_id', $transactionId)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return ['transaction' => $existing, 'created' => false, 'same' => hash_equals((string) $existing->idempotency_hash, $fingerprint)];
                }

                $sameReceipt = $paymentChannel->business->financialTransactions()
                    ->where('transaction_code', $transactionId)
                    ->first();

                if ($sameReceipt) {
                    return [
                        'transaction' => $sameReceipt,
                        'created' => false,
                        'same' => (int) $sameReceipt->amount === $amount && (int) $sameReceipt->payment_channel_id === (int) $paymentChannel->id,
                    ];
                }

                $transaction = $paymentChannel->business->financialTransactions()->create([
                    'payment_channel_id' => $paymentChannel->id,
                    'source' => 'daraja_c2b',
                    'external_id' => $transactionId,
                    'idempotency_hash' => $fingerprint,
                    'transaction_code' => $transactionId,
                    'amount' => $amount,
                    'currency' => 'KES',
                    'payer_name' => $payerName ?: null,
                    'payer_phone' => $data['MSISDN'] ?? null,
                    'status' => 'unmatched',
                    'occurred_at' => $occurredAt,
                    'metadata' => [
                        'transaction_type' => $data['TransactionType'] ?? null,
                        'bill_reference' => $data['BillRefNumber'] ?? null,
                        'invoice_number' => $data['InvoiceNumber'] ?? null,
                    ],
                ]);

                return ['transaction' => $transaction, 'created' => true, 'same' => true];
            });
        } catch (QueryException $exception) {
            $existing = $paymentChannel->business->financialTransactions()
                ->where('source', 'daraja_c2b')->where('external_id', $transactionId)->first();

            if (! $existing || ! hash_equals((string) $existing->idempotency_hash, $fingerprint)) {
                report($exception);

                return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Transaction could not be recorded.']);
            }

            $outcome = ['transaction' => $existing, 'created' => false, 'same' => true];
        }

        if (! $outcome['same']) {
            Log::warning('Daraja resent a transaction ID with different transaction details.', [
                'channel_id' => $paymentChannel->id,
                'transaction_id' => $transactionId,
            ]);

            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Transaction details conflict with an earlier receipt.']);
        }

        if ($outcome['created']) {
            $reconciliation->reconcile($paymentChannel->business);
            $outcome['transaction']->refresh();
            if ($outcome['transaction']->status === 'unmatched') {
                $notifier->unmatchedPayment($paymentChannel->business, $outcome['transaction']);
            }
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
