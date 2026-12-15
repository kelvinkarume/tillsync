<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessSubscription extends Model
{
    protected $fillable = [
        'business_id', 'plan_key', 'status', 'started_at', 'trial_ends_at',
        'current_period_ends_at', 'cancel_at_period_end', 'billing_provider', 'provider_reference',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'trial_ends_at' => 'immutable_datetime',
            'current_period_ends_at' => 'immutable_datetime',
            'cancel_at_period_end' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_key', 'key');
    }

    public function effectiveStatus(): string
    {
        if ($this->status === 'trial' && $this->trial_ends_at?->isPast()) {
            return 'trial_ended';
        }

        if ($this->status === 'active' && $this->current_period_ends_at?->isPast()) {
            return 'past_due';
        }

        return $this->status;
    }
}
