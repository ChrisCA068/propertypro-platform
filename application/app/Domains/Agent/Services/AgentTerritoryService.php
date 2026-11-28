<?php

namespace App\Domains\Agent\Services;

use App\Domains\Agent\Enums\TerritoryStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Agent\Models\AgentTerritory;
use App\Domains\Geography\Exceptions\InvalidGeographyHierarchyException;
use App\Domains\Geography\Services\GeographyConsistencyValidator;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AgentTerritoryService
{
    public function __construct(
        private readonly GeographyConsistencyValidator $validator,
    ) {}

    /**
     * Assign a validated geographic territory to an agent under a pessimistic lock.
     *
     * @param array<string, mixed> $geography
     */
    public function assign(
        AgentProfile $agentProfile,
        array $geography,
        ?User $actor = null,
        bool $isPrimary = false,
        TerritoryStatus $status = TerritoryStatus::ACTIVE,
    ): AgentTerritory {
        $geo = $this->extractGeo($geography);
        if (array_filter($geo, fn ($v) => $v !== null) === []) {
            throw new InvalidGeographyHierarchyException('At least one geographic level must be provided for a territory assignment.');
        }
        $this->validator->validate($geo);

        return DB::transaction(function () use ($agentProfile, $geo, $actor, $isPrimary, $status): AgentTerritory {
            $lockedProfile = AgentProfile::whereKey($agentProfile->id)->lockForUpdate()->firstOrFail();

            if ($isPrimary) {
                AgentTerritory::where('agent_profile_id', $lockedProfile->id)
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);
            }

            return AgentTerritory::create([
                'agent_profile_id' => $lockedProfile->id,
                ...$geo,
                'is_primary'       => $isPrimary,
                'status'           => $status,
                'assigned_by_id'   => $actor?->id,
                'assigned_at'      => now(),
            ]);
        });
    }

    /**
     * Atomically designate a territory as the agent's single primary territory.
     */
    public function setPrimary(AgentTerritory $territory): AgentTerritory
    {
        return DB::transaction(function () use ($territory): AgentTerritory {
            $lockedProfile = AgentProfile::whereKey($territory->agent_profile_id)->lockForUpdate()->firstOrFail();
            $lockedTerritory = AgentTerritory::where('agent_profile_id', $lockedProfile->id)
                ->whereKey($territory->id)
                ->lockForUpdate()
                ->firstOrFail();

            AgentTerritory::where('agent_profile_id', $lockedProfile->id)
                ->where('id', '!=', $lockedTerritory->id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);

            if (! $lockedTerritory->is_primary) {
                $lockedTerritory->update(['is_primary' => true]);
            }

            return $lockedTerritory->fresh();
        });
    }

    public function suspend(AgentTerritory $territory): AgentTerritory
    {
        $territory->update(['status' => TerritoryStatus::SUSPENDED]);

        return $territory->fresh();
    }

    public function activate(AgentTerritory $territory): AgentTerritory
    {
        $territory->update(['status' => TerritoryStatus::ACTIVE]);

        return $territory->fresh();
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, int|null>
     */
    private function extractGeo(array $data): array
    {
        $result = [];
        foreach (['country_id', 'state_id', 'lga_id', 'locality_id', 'district_id'] as $key) {
            $val = $data[$key] ?? null;
            $result[$key] = ($val !== null && $val !== '') ? (int) $val : null;
        }

        return $result;
    }
}
