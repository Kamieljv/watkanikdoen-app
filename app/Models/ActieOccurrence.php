<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One concrete date of an actie. One-off acties have exactly one; recurring acties one per date,
 * generated ahead by App\Services\ActieOccurrenceSync.
 */
class ActieOccurrence extends Model
{
    protected $fillable = [
        'actie_id',
        'start_date',
        'start_time',
        'end_date',
        'end_time',
        'starts_at',
        'ends_at',
        'cancelled',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'cancelled' => 'boolean',
    ];

    public function actie(): BelongsTo
    {
        return $this->belongsTo(Actie::class);
    }

    /**
     * Not cancelled and not over yet.
     */
    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('cancelled', false)->where('ends_at', '>', now());
    }
}
