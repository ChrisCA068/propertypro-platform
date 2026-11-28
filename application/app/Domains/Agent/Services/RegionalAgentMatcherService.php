<?php

namespace App\Domains\Agent\Services;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Enums\TerritoryStatus;
use App\Domains\Agent\Models\AgentTerritory;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Property\Models\Property;
use App\Models\User;

class RegionalAgentMatcherService
{
    /**
     * Deterministically match the most-specific eligible regional agent for a property.
     *
     * @return array{user: User, territory: AgentTerritory, specificity: int}|null
     */
    public function matchForProperty(Property $property): ?array
    {
        if (
            $property->country_id === null
            && $property->state_id === null
            && $property->lga_id === null
            && $property->locality_id === null
            && $property->district_id === null
        ) {
            return null;
        }

        $territories = AgentTerritory::query()
            ->with(['agentProfile.user'])
            ->where('status', TerritoryStatus::ACTIVE)
            ->whereHas('agentProfile', function ($query): void {
                $query->where('agent_status', AgentStatus::APPROVED)
                    ->whereHas('user', fn ($uq) => $uq->where('account_status', AccountStatus::ACTIVE));
            })
            ->where(function ($query) use ($property): void {
                if ($property->district_id !== null) {
                    $query->orWhere('district_id', $property->district_id);
                }
                if ($property->locality_id !== null) {
                    $query->orWhere('locality_id', $property->locality_id);
                }
                if ($property->lga_id !== null) {
                    $query->orWhere('lga_id', $property->lga_id);
                }
                if ($property->state_id !== null) {
                    $query->orWhere('state_id', $property->state_id);
                }
                if ($property->country_id !== null) {
                    $query->orWhere('country_id', $property->country_id);
                }
            })
            ->get();

        $candidates = [];

        foreach ($territories as $territory) {
            $profile = $territory->agentProfile;
            $user = $profile?->user;

            if (
                $profile === null
                || $user === null
                || $profile->agent_status !== AgentStatus::APPROVED
                || $user->account_status !== AccountStatus::ACTIVE
                || ! $user->hasRole('agent')
            ) {
                continue;
            }

            $specificity = $this->resolveSpecificity($territory, $property);
            if ($specificity === 0) {
                continue;
            }

            $candidates[] = [
                'user'        => $user,
                'territory'   => $territory,
                'specificity' => $specificity,
            ];
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($a['specificity'] !== $b['specificity']) {
                return $b['specificity'] <=> $a['specificity'];
            }

            $primaryCmp = ((int) $b['territory']->is_primary) <=> ((int) $a['territory']->is_primary);
            if ($primaryCmp !== 0) {
                return $primaryCmp;
            }

            $profileCmp = $a['territory']->agent_profile_id <=> $b['territory']->agent_profile_id;
            if ($profileCmp !== 0) {
                return $profileCmp;
            }

            return $a['territory']->id <=> $b['territory']->id;
        });

        return $candidates[0];
    }

    /**
     * Effective scope level: 5=District, 4=Locality, 3=LGA, 2=State, 1=Country, 0=No match.
     */
    private function resolveSpecificity(AgentTerritory $territory, Property $property): int
    {
        if (
            $territory->country_id !== null
            && $property->country_id !== null
            && (int) $territory->country_id !== (int) $property->country_id
        ) {
            return 0;
        }

        if (
            $territory->state_id !== null
            && $property->state_id !== null
            && (int) $territory->state_id !== (int) $property->state_id
        ) {
            return 0;
        }

        if (
            $territory->lga_id !== null
            && $property->lga_id !== null
            && (int) $territory->lga_id !== (int) $property->lga_id
        ) {
            return 0;
        }

        if ($territory->district_id !== null) {
            return ($property->district_id !== null && (int) $territory->district_id === (int) $property->district_id)
                ? 5
                : 0;
        }

        if ($territory->locality_id !== null) {
            return ($property->locality_id !== null && (int) $territory->locality_id === (int) $property->locality_id)
                ? 4
                : 0;
        }

        if ($territory->lga_id !== null) {
            return ($property->lga_id !== null && (int) $territory->lga_id === (int) $property->lga_id)
                ? 3
                : 0;
        }

        if ($territory->state_id !== null) {
            return ($property->state_id !== null && (int) $territory->state_id === (int) $property->state_id)
                ? 2
                : 0;
        }

        if ($territory->country_id !== null) {
            return ($property->country_id !== null && (int) $territory->country_id === (int) $property->country_id)
                ? 1
                : 0;
        }

        return 0;
    }
}
