<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class FinancialTransaction extends Model
{
    protected $fillable = [
        'business_id', 'payment_channel_id', 'sale_id', 'source', 'external_id', 'idempotency_hash',
        'transaction_code', 'amount', 'currency', 'payer_name', 'payer_phone',
        'status', 'occurred_at', 'metadata',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'occurred_at' => 'immutable_datetime', 'metadata' => 'array'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function paymentChannel(): BelongsTo
    {
        return $this->belongsTo(PaymentChannel::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'subject_id')->where('subject_type', self::class);
    }

    public function correction(): MorphOne
    {
        return $this->morphOne(FinancialCorrection::class, 'subject');
    }
}
