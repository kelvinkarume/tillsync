<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BusinessSubscription;
use App\Models\SubscriptionPayment;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DarajaStkCallbackController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $callback = $request->input('Body.stkCallback');
        if (! is_array($callback) || ! filled($callback['CheckoutRequestID'] ?? null) || ! is_numeric($callback['ResultCode'] ?? null)) {
            Log::notice('Rejected malformed M-Pesa subscription callback.');

            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid callback.'], 400);
        }

        $checkoutId = (string) $callback['CheckoutRequestID'];
        $resultCode = (int) $callback['ResultCode'];
        $items = collect(data_get($callback, 'CallbackMetadata.Item', []))
            ->filter(fn ($item) => is_array($item) && isset($item['Name']))
            ->mapWithKeys(fn ($item) => [(string) $item['Name'] => $item['Value'] ?? null]);

        DB::transaction(function () use ($checkoutId, $resultCode, $callback, $items): void {
            $payment = SubscriptionPayment::query()->where('checkout_request_id', $checkoutId)->lockForUpdate()->first();
            if (! $payment) {
                Log::warning('M-Pesa subscription callback did not match a payment request.', ['checkout_request_id' => $checkoutId]);
                return;
            }

            if ($payment->status !== 'pending') {
                return;
            }

            $receipt = $items->get('MpesaReceiptNumber');
            $amount = $items->get('Amount');
            $phone = $items->get('PhoneNumber');
            $validSuccess = $resultCode === 0
                && is_string($receipt) && $receipt !== ''
                && is_numeric($amount) && (int) round((float) $amount * 100) === (int) $payment->amount_minor
                && (string) $phone === (string) $payment->phone_number;

            if ($validSuccess) {
                $now = CarbonImmutable::now();
                $payment->forceFill([
                    'status' => 'paid',
                    'mpesa_receipt' => $receipt,
                    'result_code' => 0,
                    'result_description' => 'Payment confirmed by M-Pesa.',
                    'paid_at' => $now,
                ])->save();

                $subscription = BusinessSubscription::query()->where('business_id', $payment->business_id)->lockForUpdate()->first();
                if ($subscription) {
                    $periodBase = $subscription->current_period_ends_at?->isFuture() ? $subscription->current_period_ends_at : $now;
                    $subscription->forceFill([
                        'plan_key' => 'monthly',
                        'status' => 'active',
                        'started_at' => $subscription->started_at ?? $now,
                        'current_period_ends_at' => $periodBase->addMonthNoOverflow(),
                        'cancel_at_period_end' => false,
                        'billing_provider' => 'daraja_stk',
                        'provider_reference' => $receipt,
                    ])->save();
                }

                return;
            }

            $description = $resultCode === 0
                ? 'The payment details from M-Pesa did not match this request. Contact TillSync support.'
                : (string) ($callback['ResultDesc'] ?? 'M-Pesa could not confirm the payment.');
            $payment->forceFill([
                'status' => 'failed',
                'result_code' => $resultCode,
                'result_description' => mb_substr($description, 0, 255),
            ])->save();
        });

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
