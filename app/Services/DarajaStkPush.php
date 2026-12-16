<?php

namespace App\Services;

use App\Models\SubscriptionPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DarajaStkPush
{
    /** @return array{merchant_request_id:string,checkout_request_id:string,response_description:?string} */
    public function initiate(SubscriptionPayment $payment): array
    {
        foreach (['consumer_key', 'consumer_secret', 'stk_shortcode', 'stk_passkey'] as $key) {
            if (! filled(config('daraja.'.$key))) {
                throw new RuntimeException('TillSync M-Pesa STK Push is not configured.');
            }
        }

        $baseUrl = match (config('daraja.environment')) {
            'production' => 'https://api.safaricom.co.ke',
            'sandbox' => 'https://sandbox.safaricom.co.ke',
            default => null,
        };
        if ($baseUrl === null) {
            throw new RuntimeException('Set DARAJA_ENVIRONMENT to sandbox or production.');
        }

        $callbackPath = route('daraja.stk.callback', absolute: false);
        $callbackUrl = rtrim((string) config('app.url'), '/').'/'.ltrim($callbackPath, '/');
        $callbackParts = parse_url($callbackUrl);
        if (($callbackParts['scheme'] ?? null) !== 'https' || in_array($callbackParts['host'] ?? '', ['localhost', '127.0.0.1'], true)) {
            throw new RuntimeException('Set APP_URL to a public HTTPS domain before accepting subscription payments.');
        }

        $timestamp = CarbonImmutable::now('Africa/Nairobi')->format('YmdHis');
        $shortcode = (string) config('daraja.stk_shortcode');
        $password = base64_encode($shortcode.(string) config('daraja.stk_passkey').$timestamp);

        $tokenResponse = Http::acceptJson()
            ->withBasicAuth((string) config('daraja.consumer_key'), (string) config('daraja.consumer_secret'))
            ->connectTimeout(5)->timeout(15)
            ->get($baseUrl.'/oauth/v1/generate', ['grant_type' => 'client_credentials']);
        $tokenResponse->throw();
        $accessToken = $tokenResponse->json('access_token');
        if (! is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('Safaricom did not return an access token.');
        }

        $response = Http::acceptJson()->withToken($accessToken)
            ->connectTimeout(5)->timeout(20)
            ->post($baseUrl.'/'.ltrim((string) config('daraja.stk_process_path'), '/'), [
                'BusinessShortCode' => $shortcode,
                'Password' => $password,
                'Timestamp' => $timestamp,
                'TransactionType' => config('daraja.stk_transaction_type', 'CustomerPayBillOnline'),
                'Amount' => intdiv((int) $payment->amount_minor, 100),
                'PartyA' => $payment->phone_number,
                'PartyB' => $shortcode,
                'PhoneNumber' => $payment->phone_number,
                'CallBackURL' => $callbackUrl,
                'AccountReference' => 'TS'.$payment->business_id,
                'TransactionDesc' => 'TillSync monthly subscription',
            ]);
        $response->throw();

        $checkoutId = $response->json('CheckoutRequestID');
        $merchantId = $response->json('MerchantRequestID');
        if (! is_string($checkoutId) || $checkoutId === '' || ! is_string($merchantId) || $merchantId === '') {
            throw new RuntimeException((string) ($response->json('errorMessage') ?? $response->json('ResponseDescription') ?? 'Safaricom did not accept the STK request.'));
        }

        return [
            'merchant_request_id' => $merchantId,
            'checkout_request_id' => $checkoutId,
            'response_description' => $response->json('ResponseDescription'),
        ];
    }
}
