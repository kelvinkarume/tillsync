<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

class FinancialCorrection extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'business_id', 'recorded_by', 'subject_type', 'subject_id', 'action', 'original_state', 'reason', 'created_at',
    ];

    protected function casts(): array
    {
        return ['original_state' => 'array', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Financial correction records are immutable.'));
        static::deleting(fn () => throw new LogicException('Financial correction records are immutable.'));
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
