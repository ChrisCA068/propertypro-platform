<?php

use App\Domains\Geography\Exceptions\InvalidGeographyHierarchyException;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\District;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use App\Domains\Geography\Services\GeographyConsistencyValidator;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Estate;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
});

it('builds the geography hierarchy, supports multi-LGA localities, and generates 16-byte binary UUIDs', function () {
    $country = Country::create([
        'name'     => 'Nigeria',
        'iso_code' => 'NG',
    ]);

    $state = State::create([
        'country_id'         => $country->id,
        'name'               => 'Lagos',
        'code'               => 'LA',
        'is_federal_capital' => false,
    ]);

    $lgaOne = Lga::create(['state_id' => $state->id, 'name' => 'Eti-Osa', 'code' => 'ETI']);
    $lgaTwo = Lga::create(['state_id' => $state->id, 'name' => 'Ibeju-Lekki', 'code' => 'IBE']);

    $locality = Locality::create(['state_id' => $state->id, 'name' => 'Lekki', 'code' => 'LEK']);
    $locality->lgas()->attach([$lgaOne->id, $lgaTwo->id]);

    $district = District::create(['locality_id' => $locality->id, 'name' => 'Lekki Phase 1', 'code' => 'LP1']);

    expect(strlen($country->uuid))->toBe(16)
        ->and($country->uuidString())->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/')
        ->and($country->states)->toHaveCount(1)
        ->and($state->lgas)->toHaveCount(2)
        ->and($locality->lgas)->toHaveCount(2)
        ->and($district->locality->is($locality))->toBeTrue();
});

it('enforces restrictive deletes across the geography hierarchy and linked estates/properties', function () {
    $user = User::factory()->create();
    $country = Country::create(['name' => 'Nigeria', 'iso_code' => 'NG']);
    $state = State::create(['country_id' => $country->id, 'name' => 'FCT', 'code' => 'FC', 'is_federal_capital' => true]);
    $lga = Lga::create(['state_id' => $state->id, 'name' => 'AMAC']);
    $locality = Locality::create(['state_id' => $state->id, 'name' => 'Maitama']);
    $locality->lgas()->attach($lga->id);
    $district = District::create(['locality_id' => $locality->id, 'name' => 'Maitama Central']);

    Estate::create([
        'name'             => 'Maitama Heights',
        'slug'             => 'maitama-heights',
        'code'             => 'MH-01',
        'location_address' => '10 Nile Street',
        'city'             => 'Abuja',
        'state'            => 'FCT',
        'country'          => 'Nigeria',
        'country_id'       => $country->id,
        'state_id'         => $state->id,
        'lga_id'           => $lga->id,
        'locality_id'      => $locality->id,
        'district_id'      => $district->id,
        'status'           => PropertyStatus::ACTIVE->value,
        'created_by_id'    => $user->id,
    ]);

    expect(fn () => $country->delete())->toThrow(QueryException::class)
        ->and(fn () => $state->delete())->toThrow(QueryException::class)
        ->and(fn () => $lga->delete())->toThrow(QueryException::class)
        ->and(fn () => $locality->delete())->toThrow(QueryException::class)
        ->and(fn () => $district->delete())->toThrow(QueryException::class);
});

it('links estates and properties via five nullable geographic foreign keys while preserving legacy fields', function () {
    $user = User::factory()->create();
    $country = Country::create(['name' => 'Nigeria', 'iso_code' => 'NG']);
    $state = State::create(['country_id' => $country->id, 'name' => 'Lagos', 'code' => 'LA', 'is_federal_capital' => false]);
    $lga = Lga::create(['state_id' => $state->id, 'name' => 'Eti-Osa']);
    $locality = Locality::create(['state_id' => $state->id, 'name' => 'Ikoyi']);
    $locality->lgas()->attach($lga->id);
    $district = District::create(['locality_id' => $locality->id, 'name' => 'Old Ikoyi']);

    $estate = Estate::create([
        'name'             => 'Ikoyi Palms',
        'slug'             => 'ikoyi-palms',
        'code'             => 'IP-01',
        'location_address' => '1 Bourdillon Road',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'country_id'       => $country->id,
        'state_id'         => $state->id,
        'lga_id'           => $lga->id,
        'locality_id'      => $locality->id,
        'district_id'      => $district->id,
        'status'           => PropertyStatus::ACTIVE->value,
        'created_by_id'    => $user->id,
    ]);

    $property = Property::create([
        'uuid'             => (string) Str::uuid(),
        'title'            => 'Ikoyi Palms Plot A1',
        'slug'             => 'ikoyi-palms-plot-a1',
        'property_type'    => PropertyType::RESIDENTIAL->value,
        'estate_id'        => $estate->id,
        'investment_model' => InvestmentModel::WHOLE->value,
        'status'           => PropertyStatus::ACTIVE->value,
        'currency'              => 'NGN',
        'price_total'           => 50000000,
        'min_investment_amount' => 5000000,
        'location_address'      => '1 Bourdillon Road',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'NG',
        'description'           => 'Luxury residential plot in Old Ikoyi.',
        'country_id'       => $country->id,
        'state_id'         => $state->id,
        'lga_id'           => $lga->id,
        'locality_id'      => $locality->id,
        'district_id'      => $district->id,
        'created_by_id'    => $user->id,
    ]);

    expect($estate->countryRecord->is($country))->toBeTrue()
        ->and($estate->stateRecord->is($state))->toBeTrue()
        ->and($estate->lga->is($lga))->toBeTrue()
        ->and($estate->locality->is($locality))->toBeTrue()
        ->and($estate->district->is($district))->toBeTrue()
        ->and($estate->country)->toBe('Nigeria')
        ->and($property->countryRecord->is($country))->toBeTrue()
        ->and($property->stateRecord->is($state))->toBeTrue()
        ->and($property->lga->is($lga))->toBeTrue()
        ->and($property->locality->is($locality))->toBeTrue()
        ->and($property->district->is($district))->toBeTrue();
});

it('validates geographic hierarchy consistency without inferring LGA from locality', function () {
    $validator = app(GeographyConsistencyValidator::class);

    $countryOne = Country::create(['name' => 'Nigeria', 'iso_code' => 'NG']);
    $countryTwo = Country::create(['name' => 'Ghana', 'iso_code' => 'GH']);

    $lagos = State::create(['country_id' => $countryOne->id, 'name' => 'Lagos', 'is_federal_capital' => false]);
    $accra = State::create(['country_id' => $countryTwo->id, 'name' => 'Greater Accra', 'is_federal_capital' => true]);

    $etiOsa = Lga::create(['state_id' => $lagos->id, 'name' => 'Eti-Osa']);
    $ikeja = Lga::create(['state_id' => $lagos->id, 'name' => 'Ikeja']);

    $lekki = Locality::create(['state_id' => $lagos->id, 'name' => 'Lekki']);
    $lekki->lgas()->attach($etiOsa->id);

    $district = District::create(['locality_id' => $lekki->id, 'name' => 'Phase 1']);
    $otherLocality = Locality::create(['state_id' => $lagos->id, 'name' => 'Victoria Island']);

    // Valid full tuple
    $validator->validate([
        'country_id'  => $countryOne->id,
        'state_id'    => $lagos->id,
        'lga_id'      => $etiOsa->id,
        'locality_id' => $lekki->id,
        'district_id' => $district->id,
    ]);

    // Valid partial tuple (locality without lga)
    $validator->validate([
        'country_id'  => $countryOne->id,
        'state_id'    => $lagos->id,
        'locality_id' => $lekki->id,
    ]);

    // Mismatched state -> country
    expect(fn () => $validator->validate([
        'country_id' => $countryOne->id,
        'state_id'   => $accra->id,
    ]))->toThrow(InvalidGeographyHierarchyException::class);

    // Unlinked locality <-> lga
    expect(fn () => $validator->validate([
        'state_id'    => $lagos->id,
        'lga_id'      => $ikeja->id,
        'locality_id' => $lekki->id,
    ]))->toThrow(InvalidGeographyHierarchyException::class);

    // Mismatched district -> locality
    expect(fn () => $validator->validate([
        'locality_id' => $otherLocality->id,
        'district_id' => $district->id,
    ]))->toThrow(InvalidGeographyHierarchyException::class);
});
