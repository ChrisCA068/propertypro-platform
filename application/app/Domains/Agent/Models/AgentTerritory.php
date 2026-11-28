<?php

namespace App\Domains\Agent\Models;

use App\Domains\Agent\Enums\TerritoryStatus;
use App\Domains\Geography\Models\Concerns\HasGeographicLocation;
use App\Domains\Geography\Services\GeographyConsistencyValidator;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentTerritory extends Model
{
    use HasGeographicLocation;

    protected $table = 'agent_territories';

    protected $fillable = [
        'agent_profile_id',
        'country_id',
        'state_id',
        'lga_id',
        'locality_id',
        'district_id',
        'is_primary',
        'status',
        'assigned_by_id',
        'assigned_at',
    ];

    protected function casts(): array
    {
        return [
            'agent_profile_id'         => 'integer',
            'country_id'               => 'integer',
            'state_id'                 => 'integer',
            'lga_id'                   => 'integer',
            'locality_id'              => 'integer',
            'district_id'              => 'integer',
            'is_primary'               => 'boolean',
            'primary_agent_profile_id' => 'integer',
            'status'                   => TerritoryStatus::class,
            'assigned_by_id'           => 'integer',
            'assigned_at'              => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $territory): void {
            $geo = [
                'country_id'  => $territory->country_id,
                'state_id'    => $territory->state_id,
                'lga_id'      => $territory->lga_id,
                'locality_id' => $territory->locality_id,
                'district_id' => $territory->district_id,
            ];

            app(GeographyConsistencyValidator::class)->validate($geo);

            // Always recompute scope_hash from actual geographic fields; never trust caller input.
            $territory->scope_hash = self::computeScopeHash($geo);
        });
    }

    /**
     * @param array<string, int|null> $geo
     */
    public static function computeScopeHash(array $geo): string
    {
        $parts = [
            $geo['country_id'] ?? '',
            $geo['state_id'] ?? '',
            $geo['lga_id'] ?? '',
            $geo['locality_id'] ?? '',
            $geo['district_id'] ?? '',
        ];

        return hash('sha256', implode('|', $parts));
    }

    public function agentProfile(): BelongsTo
    {
        return $this->belongsTo(AgentProfile::class, 'agent_profile_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', TerritoryStatus::ACTIVE);
    }
}
