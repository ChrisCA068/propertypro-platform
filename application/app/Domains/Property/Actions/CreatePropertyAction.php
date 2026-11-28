<?php

namespace App\Domains\Property\Actions;

use App\Domains\Financial\Exceptions\CurrencyMismatchException;
use App\Domains\Geography\Services\GeographyConsistencyValidator;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\EstatePhase;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Illuminate\Support\Str;

class CreatePropertyAction
{
    public function __construct(
        private readonly ?GeographyConsistencyValidator $geographyValidator = null,
    ) {
    }

    /**
     * Create a new property asset in the system.
     *
     * @param array<string, mixed> $data
     * @param User $creator
     * @return Property
     */
    public function execute(array $data, User $creator): Property
    {
        $title = (string) $data['title'];
        $baseSlug = Str::slug($title);
        $slug = $baseSlug;
        $counter = 1;

        while (Property::where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        $priceTotal = (float) $data['price_total'];
        $investmentModel = $data['investment_model'] instanceof InvestmentModel
            ? $data['investment_model']
            : InvestmentModel::from($data['investment_model'] ?? 'fractional');

        $pricePerUnit = isset($data['price_per_unit']) ? (float) $data['price_per_unit'] : null;
        $totalUnits = isset($data['total_units']) ? (int) $data['total_units'] : null;
        $availableUnits = $totalUnits;

        if ($investmentModel === InvestmentModel::WHOLE) {
            $pricePerUnit = $priceTotal;
            $totalUnits = 1;
            $availableUnits = 1;
        }

        $currency = strtoupper((string) ($data['currency'] ?? 'NGN'));
        if ($currency !== 'NGN') {
            throw new CurrencyMismatchException("Currency [{$currency}] is not supported. All properties must be denominated in NGN.");
        }

        $requestedStatus = $data['status'] ?? PropertyStatus::DRAFT;
        $statusValue = $requestedStatus instanceof PropertyStatus ? $requestedStatus->value : (string) $requestedStatus;

        $minInvestment = isset($data['min_investment_amount'])
            ? (float) $data['min_investment_amount']
            : ($pricePerUnit ?? $priceTotal);

        $estateId = isset($data['estate_id']) && $data['estate_id'] !== '' ? (int) $data['estate_id'] : null;
        $phaseId = isset($data['estate_phase_id']) && $data['estate_phase_id'] !== '' ? (int) $data['estate_phase_id'] : null;
        EstatePhase::assertBelongsToEstate($estateId, $phaseId);

        $geoIds = [
            'country_id'  => isset($data['country_id']) && $data['country_id'] !== '' ? (int) $data['country_id'] : null,
            'state_id'    => isset($data['state_id']) && $data['state_id'] !== '' ? (int) $data['state_id'] : null,
            'lga_id'      => isset($data['lga_id']) && $data['lga_id'] !== '' ? (int) $data['lga_id'] : null,
            'locality_id' => isset($data['locality_id']) && $data['locality_id'] !== '' ? (int) $data['locality_id'] : null,
            'district_id' => isset($data['district_id']) && $data['district_id'] !== '' ? (int) $data['district_id'] : null,
        ];
        ($this->geographyValidator ?? new GeographyConsistencyValidator())->validate($geoIds);

        return Property::create([
            'uuid'                              => (string) Str::uuid(),
            'title'                             => $title,
            'slug'                              => $slug,
            'property_code'                     => ! empty($data['property_code']) ? strtoupper(trim((string) $data['property_code'])) : null,
            'property_type'                     => $data['property_type'] instanceof PropertyType
                ? $data['property_type']
                : PropertyType::from($data['property_type']),
            'estate_id'                         => $estateId,
            'estate_phase_id'                   => $phaseId,
            'investment_model'                  => $investmentModel,
            'ownership_structure'               => isset($data['ownership_structure'])
                ? ($data['ownership_structure'] instanceof OwnershipStructure
                    ? $data['ownership_structure']
                    : OwnershipStructure::from($data['ownership_structure']))
                : OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
            'total_legal_ownership_percent'     => 100.000000,
            'allocated_legal_ownership_percent' => 0.000000,
            'legal_clearance_status'            => LegalClearanceStatus::PENDING_DUE_DILIGENCE,
            'status'                            => $requestedStatus,
            'currency'                          => 'NGN',
            'price_total'                       => $priceTotal,
            'price_per_unit'                    => $pricePerUnit,
            'total_units'                       => $totalUnits,
            'available_units'                   => $availableUnits,
            'min_investment_amount'             => $minInvestment,
            'max_investment_amount'             => isset($data['max_investment_amount']) ? (float) $data['max_investment_amount'] : null,
            'projected_tenure_months'           => isset($data['projected_tenure_months']) ? (int) $data['projected_tenure_months'] : null,
            'land_size_sqm'                     => isset($data['land_size_sqm']) ? (float) $data['land_size_sqm'] : null,
            'unit_size_sqm'                     => isset($data['unit_size_sqm']) ? (float) $data['unit_size_sqm'] : null,
            'expected_roi_percent'              => isset($data['expected_roi_percent']) ? (float) $data['expected_roi_percent'] : null,
            'supports_outright'                 => (bool) ($data['supports_outright'] ?? true),
            'supports_instalments'              => (bool) ($data['supports_instalments'] ?? false),
            'is_featured'                       => (bool) ($data['is_featured'] ?? false),
            'popularity_score'                  => (int) ($data['popularity_score'] ?? 0),
            'location_address'                  => (string) $data['location_address'],
            'location_city'                     => (string) $data['location_city'],
            'location_state'                    => (string) $data['location_state'],
            'location_country'                  => $data['location_country'] ?? 'Nigeria',
            'country_id'                        => $geoIds['country_id'],
            'state_id'                          => $geoIds['state_id'],
            'lga_id'                            => $geoIds['lga_id'],
            'locality_id'                       => $geoIds['locality_id'],
            'district_id'                       => $geoIds['district_id'],
            'location_postal_code'              => $data['location_postal_code'] ?? null,
            'latitude'                          => isset($data['latitude']) ? (float) $data['latitude'] : null,
            'longitude'                         => isset($data['longitude']) ? (float) $data['longitude'] : null,
            'description'                       => (string) $data['description'],
            'features'                          => $data['features'] ?? [],
            'created_by_id'                     => $creator->id,
            'published_at'                      => $statusValue === PropertyStatus::ACTIVE->value ? now() : null,
        ]);
    }
}
