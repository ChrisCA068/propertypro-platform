<?php

namespace App\Domains\Property\Actions;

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
     */
    public function execute(Property $property, array $data): Property
    {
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
