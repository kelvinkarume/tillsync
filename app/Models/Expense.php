<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use LogicException;

class Expense extends Model
{
    protected $fillable = [
        'business_id', 'recorded_by', 'payment_channel_id', 'category',
        'description', 'amount', 'currency', 'receipt_reference', 'incurred_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'incurred_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Expense records are immutable.'));
        static::deleting(fn () => throw new LogicException('Expense records are immutable.'));
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function paymentChannel(): BelongsTo
    {
        return $this->belongsTo(PaymentChannel::class);
    }

    public function correction(): MorphOne
    {
        return $this->morphOne(FinancialCorrection::class, 'subject');
    }
}
