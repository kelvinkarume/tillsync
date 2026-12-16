<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPayment extends Model
{
    protected $fillable = [
        'business_id', 'plan_key', 'amount_minor', 'currency_code', 'phone_number', 'status',
        'merchant_request_id', 'checkout_request_id', 'mpesa_receipt', 'result_code',
        'result_description', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'result_code' => 'integer',
            'paid_at' => 'immutable_datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
