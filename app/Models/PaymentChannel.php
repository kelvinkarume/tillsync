<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentChannel extends Model
{
    protected $fillable = ['business_id', 'name', 'type', 'account_reference', 'is_active', 'daraja_shortcode', 'daraja_callback_status', 'daraja_callback_registered_at', 'daraja_callback_error'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'daraja_callback_registered_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function financialTransactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
