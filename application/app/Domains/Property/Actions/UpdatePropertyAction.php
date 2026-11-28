<?php

namespace App\Domains\Property\Actions;

use App\Domains\Geography\Services\GeographyConsistencyValidator;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Models\EstatePhase;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Services\PropertyFavouriteService;
use Illuminate\Support\Facades\DB;

class UpdatePropertyAction
{
    public function __construct(
        private readonly ?GeographyConsistencyValidator $geographyValidator = null,
    ) {
    }

    /**
     * Update an existing property asset.
     *
     * @param Property $property
     * @param array<string, mixed> $data
     * @return Property
     * @throws PropertyLegalClearanceException
     */
    public function execute(Property $property, array $data): Property
    {
        // Prevent bypassing PropertyLegalClearanceService via general property update
        if (isset($data['legal_clearance_status'])) {
            $proposedStatus = is_object($data['legal_clearance_status'])
                ? $data['legal_clearance_status']->value
                : (string) $data['legal_clearance_status'];

            if ($proposedStatus !== $property->legal_clearance_status->value) {
                throw new PropertyLegalClearanceException(
                    'Property legal clearance status cannot be modified via standard property update. Use PropertyLegalClearanceService.'
                );
            }
        }

        $fillable = [
            'title',
            'property_code',
            'property_type',
            'estate_id',
            'estate_phase_id',
            'investment_model',
            'ownership_structure',
            'status',
            'price_total',
            'price_per_unit',
            'total_units',
            'available_units',
            'min_investment_amount',
            'max_investment_amount',
            'projected_tenure_months',
            'land_size_sqm',
            'unit_size_sqm',
            'expected_roi_percent',
            'supports_outright',
            'supports_instalments',
            'is_featured',
            'location_address',
            'location_city',
            'location_state',
            'location_country',
            'country_id',
            'state_id',
            'lga_id',
            'locality_id',
            'district_id',
            'location_postal_code',
            'latitude',
            'longitude',
            'description',
            'features',
        ];

        return DB::transaction(function () use ($property, $data, $fillable) {
            $lockedProperty = Property::lockForUpdate()->findOrFail($property->id);
            $updateData = array_intersect_key($data, array_flip($fillable));

            $targetEstateId = array_key_exists('estate_id', $updateData)
                ? ($updateData['estate_id'] !== null && $updateData['estate_id'] !== '' ? (int) $updateData['estate_id'] : null)
                : $lockedProperty->estate_id;
            $targetPhaseId = array_key_exists('estate_phase_id', $updateData)
                ? ($updateData['estate_phase_id'] !== null && $updateData['estate_phase_id'] !== '' ? (int) $updateData['estate_phase_id'] : null)
                : $lockedProperty->estate_phase_id;

            EstatePhase::assertBelongsToEstate($targetEstateId, $targetPhaseId);

            $geoKeys = ['country_id', 'state_id', 'lga_id', 'locality_id', 'district_id'];
            $mergedGeo = [];
            foreach ($geoKeys as $geoKey) {
                if (array_key_exists($geoKey, $updateData)) {
                    $val = $updateData[$geoKey];
                    $updateData[$geoKey] = $val !== null && $val !== '' ? (int) $val : null;
                    $mergedGeo[$geoKey] = $updateData[$geoKey];
                } else {
                    $mergedGeo[$geoKey] = $lockedProperty->{$geoKey};
                }
            }
            ($this->geographyValidator ?? new GeographyConsistencyValidator())->validate($mergedGeo);

            // Normalize status enum or string
            $proposedStatusValue = $lockedProperty->status?->value;
            if (isset($updateData['status'])) {
                $proposedStatusValue = $updateData['status'] instanceof PropertyStatus
                    ? $updateData['status']->value
                    : (string) $updateData['status'];
            }

            // Protect committed financial/unit structure once investments or ownership records exist
            $hasCommittedPositions = Investment::where('property_id', $lockedProperty->id)
                ->whereIn('status', [
                    InvestmentStatus::PENDING_PAYMENT->value,
                    InvestmentStatus::ESCROW_HELD->value,
                    InvestmentStatus::ALLOTTED->value,
                    InvestmentStatus::ACTIVE->value,
                ])->exists()
                || PropertyOwnershipRecord::where('property_id', $lockedProperty->id)
                    ->where('status', '!=', OwnershipStatus::TERMINATED->value)
                    ->exists();

            if ($hasCommittedPositions) {
                unset(
                    $updateData['currency'],
                    $updateData['price_total'],
                    $updateData['price_per_unit'],
                    $updateData['total_units'],
                    $updateData['available_units']
                );
            }

            $wasActive = $lockedProperty->status === PropertyStatus::ACTIVE;
            $previousUnits = (int) ($lockedProperty->available_units ?? 0);

            if ($proposedStatusValue === PropertyStatus::ACTIVE->value && ! $lockedProperty->published_at) {
                $updateData['published_at'] = now();
            }

            $lockedProperty->update($updateData);
            $updated = $lockedProperty->fresh();

            $becameActive = ! $wasActive && $updated->status === PropertyStatus::ACTIVE;
            $restockedUnits = $previousUnits === 0 && (int) ($updated->available_units ?? 0) > 0;
            if ($becameActive || ($updated->status === PropertyStatus::ACTIVE && $restockedUnits)) {
                app(PropertyFavouriteService::class)->notifyWatchersOfAvailability(
                    $updated,
                    $becameActive ? 'Listing is now open and active.' : 'New investment units are now available.'
                );
            }

            return $updated;
        });
    }
}
