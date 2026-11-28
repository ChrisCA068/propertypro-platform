<?php

namespace App\Domains\Property\Models;

use App\Domains\Property\Enums\PlotStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PropertyPlot extends Model
{
    use HasUuids;

    protected $table = 'property_plots';

    protected $fillable = [
        'uuid',
        'property_id',
        'estate_phase_id',
        'plot_number',
        'block_label',
        'survey_reference',
        'dimensions',
        'area_sqm',
        'price_ngn',
        'grid_row',
        'grid_col',
        'status',
        'reserved_by_user_id',
        'reserved_until',
        'allocated_to_user_id',
        'approved_by_id',
        'approved_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'area_sqm'       => 'decimal:2',
            'price_ngn'      => 'decimal:2',
            'grid_row'       => 'integer',
            'grid_col'       => 'integer',
            'status'         => PlotStatus::class,
            'reserved_until' => 'datetime',
            'approved_at'    => 'datetime',
        ];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function estatePhase(): BelongsTo
    {
        return $this->belongsTo(EstatePhase::class, 'estate_phase_id');
    }

    public function reservedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reserved_by_user_id');
    }

    public function allocatedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_to_user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function allocationLogs(): HasMany
    {
        return $this->hasMany(PlotAllocationLog::class, 'property_plot_id')->latest('id');
    }

    public function isSold(): bool
    {
        return $this->status === PlotStatus::SOLD;
    }

    public function isReservationExpired(): bool
    {
        return $this->status === PlotStatus::RESERVED
            && $this->reserved_until !== null
            && $this->reserved_until->isPast();
    }
}
