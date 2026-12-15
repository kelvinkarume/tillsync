<?php

namespace App\Services;

use App\Models\PaymentChannel;

class DarajaCallbackUrl
{
    public function signature(PaymentChannel $channel): string
    {
        $key = (string) config('app.key');
        abort_unless(filled($key), 503, 'The application key must be configured before publishing Daraja callbacks.');

        return hash_hmac('sha256', 'tillsync:daraja:c2b:'.$channel->getKey(), $key);
    }

    /** @return array{validation_url: string, confirmation_url: string} */
    public function forChannel(PaymentChannel $channel): array
    {
        $signature = $this->signature($channel);

        return [
            'validation_url' => route('daraja.c2b.callback', [
                'channel' => $channel->getKey(), 'signature' => $signature, 'kind' => 'validation',
            ]),
            'confirmation_url' => route('daraja.c2b.callback', [
                'channel' => $channel->getKey(), 'signature' => $signature, 'kind' => 'confirmation',
            ]),
        ];
    }
}
