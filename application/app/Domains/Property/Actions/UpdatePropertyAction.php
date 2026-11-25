<?php

namespace App\Domains\Property\Actions;

use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Models\Property;

class UpdatePropertyAction
{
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
            'property_type',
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
            'location_address',
            'location_city',
            'location_state',
            'location_country',
            'location_postal_code',
            'latitude',
            'longitude',
            'description',
            'features',
        ];

        $updateData = array_intersect_key($data, array_flip($fillable));

        if (isset($updateData['status']) && $updateData['status'] === PropertyStatus::ACTIVE->value && ! $property->published_at) {
            $updateData['published_at'] = now();
        }

        $property->update($updateData);

        return $property->fresh();
    }
}
