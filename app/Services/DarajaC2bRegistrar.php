<?php

namespace App\Services;

use App\Models\PaymentChannel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class DarajaC2bRegistrar
{
    public function register(PaymentChannel $channel, DarajaCallbackUrl $callbackUrl): PaymentChannel
    {
        if (! in_array($channel->type, ['mpesa_till', 'mpesa_paybill'], true)) {
            abort(422, 'Only M-Pesa channels can register Daraja callbacks.');
        }

        if (! filled($channel->account_reference)) {
            return $this->setStatus($channel, 'failed', 'Set the Till or Paybill number before registering callbacks.');
        }

        if ($channel->daraja_shortcode !== $channel->account_reference) {
            return $this->setStatus($channel, 'failed', 'This shortcode is already assigned to another workspace or needs administrator review.');
        }

        if (! filled(config('daraja.consumer_key')) || ! filled(config('daraja.consumer_secret'))) {
            return $this->setStatus($channel, 'awaiting_credentials', 'TillSync administrator must configure Daraja credentials.');
        }

        if (! filled(config('app.key'))) {
            return $this->setStatus($channel, 'failed', 'Configure APP_KEY before registering Daraja callbacks.');
        }

        $urls = $callbackUrl->forChannel($channel);
        $baseUrl = match (config('daraja.environment')) {
            'production' => 'https://api.safaricom.co.ke',
            'sandbox' => 'https://sandbox.safaricom.co.ke',
            default => null,
        };
        if ($baseUrl === null) {
            return $this->setStatus($channel, 'failed', 'Set DARAJA_ENVIRONMENT to sandbox or production.');
        }

        foreach ($urls as $url) {
            $parts = parse_url($url);
            if (($parts['scheme'] ?? null) !== 'https' || in_array($parts['host'] ?? '', ['localhost', '127.0.0.1'], true)) {
                return $this->setStatus($channel, 'failed', 'Set APP_URL to a public HTTPS domain before registering Daraja callbacks.');
            }
        }

        try {
            $tokenResponse = Http::acceptJson()
                ->withBasicAuth((string) config('daraja.consumer_key'), (string) config('daraja.consumer_secret'))
                ->connectTimeout(5)->timeout(15)
                ->get($baseUrl.'/oauth/v1/generate', ['grant_type' => 'client_credentials']);
            $tokenResponse->throw();
            $accessToken = $tokenResponse->json('access_token');
            if (! is_string($accessToken) || $accessToken === '') {
                throw new \RuntimeException('Safaricom did not return an access token.');
            }

            $registerPath = '/'.ltrim((string) config('daraja.c2b_register_path'), '/');
            $registerResponse = Http::acceptJson()->withToken($accessToken)
                ->connectTimeout(5)->timeout(20)
                ->post($baseUrl.$registerPath, [
                    'ShortCode' => $channel->account_reference,
                    'ResponseType' => config('daraja.response_type', 'Completed'),
                    'ConfirmationURL' => $urls['confirmation_url'],
                    'ValidationURL' => $urls['validation_url'],
                ]);
            $registerResponse->throw();

            $responseCode = (string) $registerResponse->json('ResponseCode', '');
            if ($registerResponse->json('errorCode') || ($responseCode !== '' && $responseCode !== '0')) {
                throw new \RuntimeException((string) ($registerResponse->json('errorMessage') ?? $registerResponse->json('ResponseDescription') ?? 'Safaricom declined callback registration.'));
            }

            $channel->forceFill([
                'daraja_callback_status' => 'registered',
                'daraja_callback_registered_at' => now(),
                'daraja_callback_error' => null,
            ])->save();

            return $channel->refresh();
        } catch (Throwable $exception) {
            report($exception);
            Log::warning('Daraja C2B callback registration failed.', [
                'payment_channel_id' => $channel->id,
                'environment' => config('daraja.environment'),
            ]);

            return $this->setStatus($channel, 'failed', 'Safaricom did not accept callback registration. Check the shortcode, Daraja app access, and server logs, then retry.');
        }
    }

    private function setStatus(PaymentChannel $channel, string $status, string $message): PaymentChannel
    {
        $channel->forceFill([
            'daraja_callback_status' => $status,
            'daraja_callback_error' => $message,
        ])->save();

        return $channel->refresh();
    }
}
