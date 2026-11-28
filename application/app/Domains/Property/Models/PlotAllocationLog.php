<?php

namespace App\Domains\Property\Models;

use App\Domains\Property\Enums\PlotStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Immutable append-only audit history for every plot reservation, expiry, release, and allocation transition.
 */
class PlotAllocationLog extends Model
{
    protected $table = 'plot_allocation_logs';

    protected $fillable = [
        'property_plot_id',
        'from_status',
        'to_status',
        'user_id',
        'actor_id',
        'reference',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'from_status' => PlotStatus::class,
            'to_status'   => PlotStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('PlotAllocationLog records are immutable and cannot be modified.');
        });

        static::deleting(function () {
            throw new LogicException('PlotAllocationLog records are immutable and cannot be deleted.');
        });
    }

    public function plot(): BelongsTo
    {
        return $this->belongsTo(PropertyPlot::class, 'property_plot_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
