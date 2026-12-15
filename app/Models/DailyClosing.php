<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class DailyClosing extends Model
{
    protected $fillable = [
        'business_id', 'closed_by', 'business_date', 'sales_total', 'sales_count',
        'payments_total', 'payments_count', 'unmatched_count', 'expenses_total',
        'expenses_count', 'currency', 'note', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'business_date' => 'date:Y-m-d',
            'sales_total' => 'integer', 'sales_count' => 'integer',
            'payments_total' => 'integer', 'payments_count' => 'integer',
            'unmatched_count' => 'integer', 'expenses_total' => 'integer', 'expenses_count' => 'integer',
            'closed_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Daily closing snapshots are immutable.'));
        static::deleting(fn () => throw new LogicException('Daily closing snapshots are immutable.'));
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
