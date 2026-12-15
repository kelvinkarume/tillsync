<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    protected $fillable = ['key', 'name', 'trial_days', 'amount_minor', 'currency_code', 'is_active'];

    protected function casts(): array
    {
        return ['trial_days' => 'integer', 'amount_minor' => 'integer', 'is_active' => 'boolean'];
    }
}
