<?php

namespace App\Domains\Geography\Services;

use App\Domains\Geography\Exceptions\InvalidGeographyHierarchyException;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\District;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use Illuminate\Support\Facades\DB;

/**
 * Validates parent-child consistency across nullable geographic foreign keys
 * without inferring LGA from locality_lga.
 */
class GeographyConsistencyValidator
{
    /**
     * @param array{
     *     country_id?: int|string|null,
     *     state_id?: int|string|null,
     *     lga_id?: int|string|null,
     *     locality_id?: int|string|null,
     *     district_id?: int|string|null,
     * } $geographyIds
     */
    public function validate(array $geographyIds): void
    {
        $countryId  = $this->normalizeId($geographyIds['country_id'] ?? null);
        $stateId    = $this->normalizeId($geographyIds['state_id'] ?? null);
        $lgaId      = $this->normalizeId($geographyIds['lga_id'] ?? null);
        $localityId = $this->normalizeId($geographyIds['locality_id'] ?? null);
        $districtId = $this->normalizeId($geographyIds['district_id'] ?? null);

        if ($countryId !== null && ! Country::whereKey($countryId)->exists()) {
            throw new InvalidGeographyHierarchyException("Country {$countryId} does not exist.");
        }

        $state = $stateId !== null ? State::find($stateId) : null;
        if ($stateId !== null && $state === null) {
            throw new InvalidGeographyHierarchyException("State {$stateId} does not exist.");
        }
        if ($state !== null && $countryId !== null && $state->country_id !== $countryId) {
            throw new InvalidGeographyHierarchyException("State {$stateId} does not belong to country {$countryId}.");
        }

        $lga = $lgaId !== null ? Lga::find($lgaId) : null;
        if ($lgaId !== null && $lga === null) {
            throw new InvalidGeographyHierarchyException("LGA {$lgaId} does not exist.");
        }
        if ($lga !== null && $stateId !== null && $lga->state_id !== $stateId) {
            throw new InvalidGeographyHierarchyException("LGA {$lgaId} does not belong to state {$stateId}.");
        }

        $locality = $localityId !== null ? Locality::find($localityId) : null;
        if ($localityId !== null && $locality === null) {
            throw new InvalidGeographyHierarchyException("Locality {$localityId} does not exist.");
        }
        if ($locality !== null && $stateId !== null && $locality->state_id !== $stateId) {
            throw new InvalidGeographyHierarchyException("Locality {$localityId} does not belong to state {$stateId}.");
        }

        if ($localityId !== null && $lgaId !== null) {
            $linked = DB::table('locality_lga')
                ->where('locality_id', $localityId)
                ->where('lga_id', $lgaId)
                ->exists();

            if (! $linked) {
                throw new InvalidGeographyHierarchyException("Locality {$localityId} is not associated with LGA {$lgaId}.");
            }
        }

        $district = $districtId !== null ? District::find($districtId) : null;
        if ($districtId !== null && $district === null) {
            throw new InvalidGeographyHierarchyException("District {$districtId} does not exist.");
        }
        if ($district !== null && $localityId !== null && $district->locality_id !== $localityId) {
            throw new InvalidGeographyHierarchyException("District {$districtId} does not belong to locality {$localityId}.");
        }
    }

    private function normalizeId(int|string|null $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}
