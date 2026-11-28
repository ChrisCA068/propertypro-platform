<?php

use App\Domains\Geography\Exceptions\InvalidGeographyHierarchyException;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\District;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use App\Domains\Property\Actions\CreatePropertyAction;
use App\Domains\Property\Actions\UpdatePropertyAction;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Services\PropertyDiscoveryService;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\GeographySeeder;

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
    $this->seed(GeographySeeder::class);
});

it('seeds baseline Nigeria geography hierarchy idempotently', function () {
    $this->seed(GeographySeeder::class);

    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $fct = State::where('country_id', $ng->id)->where('name', 'FCT')->firstOrFail();
    $lekki = Locality::where('name', 'Lekki')->firstOrFail();
    $gwarinpa = Locality::where('name', 'Gwarinpa')->firstOrFail();

    expect(Country::count())->toBe(1)
        ->and(State::count())->toBe(2)
        ->and($fct->is_federal_capital)->toBeTrue()
        ->and(Lga::count())->toBe(5)
        ->and(Locality::count())->toBe(7)
        ->and(District::count())->toBe(7)
        ->and($lekki->lgas()->count())->toBe(2)
        ->and($gwarinpa->lgas()->count())->toBe(2);
});

it('validates and persists geographic foreign keys in CreatePropertyAction and UpdatePropertyAction', function () {
    $creator = User::factory()->create();
    $createAction = app(CreatePropertyAction::class);
    $updateAction = app(UpdatePropertyAction::class);

    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();
    $ikeja = Lga::where('state_id', $lagos->id)->where('name', 'Ikeja')->firstOrFail();
    $lekki = Locality::where('state_id', $lagos->id)->where('name', 'Lekki')->firstOrFail();
    $phase1 = District::where('locality_id', $lekki->id)->where('name', 'Lekki Phase 1')->firstOrFail();

    $basePayload = [
        'title'            => 'Lekki Admiralty Villa',
        'property_type'    => PropertyType::RESIDENTIAL->value,
        'investment_model' => InvestmentModel::WHOLE->value,
        'status'           => PropertyStatus::ACTIVE->value,
        'currency'         => 'NGN',
        'price_total'      => 75000000,
        'location_address' => '12 Admiralty Way',
        'location_city'    => 'Lagos',
        'location_state'   => 'Lagos',
        'location_country' => 'Nigeria',
        'description'      => 'Prime residential asset in Lekki Phase 1.',
    ];

    // Invalid combination rejected on create
    expect(fn () => $createAction->execute(array_merge($basePayload, [
        'country_id'  => $ng->id,
        'state_id'    => $lagos->id,
        'lga_id'      => $ikeja->id,
        'locality_id' => $lekki->id,
    ]), $creator))->toThrow(InvalidGeographyHierarchyException::class);

    // Valid combination persisted on create
    $property = $createAction->execute(array_merge($basePayload, [
        'country_id'  => $ng->id,
        'state_id'    => $lagos->id,
        'lga_id'      => $etiOsa->id,
        'locality_id' => $lekki->id,
        'district_id' => $phase1->id,
    ]), $creator);

    expect($property->country_id)->toBe($ng->id)
        ->and($property->state_id)->toBe($lagos->id)
        ->and($property->lga_id)->toBe($etiOsa->id)
        ->and($property->locality_id)->toBe($lekki->id)
        ->and($property->district_id)->toBe($phase1->id);

    // Partial invalid update rejected against existing locality_id
    expect(fn () => $updateAction->execute($property, [
        'lga_id' => $ikeja->id,
    ]))->toThrow(InvalidGeographyHierarchyException::class);

    // Valid update (changing to Ibeju-Lekki which also spans Lekki)
    $ibeju = Lga::where('state_id', $lagos->id)->where('name', 'Ibeju-Lekki')->firstOrFail();
    $updated = $updateAction->execute($property, [
        'lga_id' => $ibeju->id,
    ]);

    expect($updated->lga_id)->toBe($ibeju->id)
        ->and($updated->locality_id)->toBe($lekki->id);
});

it('filters properties by geographic foreign keys in PropertyDiscoveryService while preserving legacy filters', function () {
    $creator = User::factory()->create();
    $createAction = app(CreatePropertyAction::class);
    $discovery = app(PropertyDiscoveryService::class);

    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $fct = State::where('name', 'FCT')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();
    $amac = Lga::where('state_id', $fct->id)->where('name', 'AMAC')->firstOrFail();
    $lekki = Locality::where('state_id', $lagos->id)->where('name', 'Lekki')->firstOrFail();
    $maitama = Locality::where('state_id', $fct->id)->where('name', 'Maitama')->firstOrFail();
    $phase1 = District::where('locality_id', $lekki->id)->where('name', 'Lekki Phase 1')->firstOrFail();

    $lagosProp = $createAction->execute([
        'title'            => 'Lagos Lekki Asset',
        'property_type'    => PropertyType::RESIDENTIAL->value,
        'investment_model' => InvestmentModel::WHOLE->value,
        'status'           => PropertyStatus::ACTIVE->value,
        'currency'         => 'NGN',
        'price_total'      => 40000000,
        'location_address' => '1 Lekki Road',
        'location_city'    => 'Lagos',
        'location_state'   => 'Lagos',
        'description'      => 'Lagos property.',
        'country_id'       => $ng->id,
        'state_id'         => $lagos->id,
        'lga_id'           => $etiOsa->id,
        'locality_id'      => $lekki->id,
        'district_id'      => $phase1->id,
    ], $creator);

    $fctProp = $createAction->execute([
        'title'            => 'Abuja Maitama Asset',
        'property_type'    => PropertyType::RESIDENTIAL->value,
        'investment_model' => InvestmentModel::WHOLE->value,
        'status'           => PropertyStatus::ACTIVE->value,
        'currency'         => 'NGN',
        'price_total'      => 60000000,
        'location_address' => '5 Nile Street',
        'location_city'    => 'Abuja',
        'location_state'   => 'FCT',
        'description'      => 'Abuja property.',
        'country_id'       => $ng->id,
        'state_id'         => $fct->id,
        'lga_id'           => $amac->id,
        'locality_id'      => $maitama->id,
    ], $creator);

    expect($discovery->search(['country_id' => $ng->id])->total())->toBe(2)
        ->and($discovery->search(['state_id' => $lagos->id])->items()[0]->id)->toBe($lagosProp->id)
        ->and($discovery->search(['lga_id' => $amac->id])->items()[0]->id)->toBe($fctProp->id)
        ->and($discovery->search(['locality_id' => $lekki->id])->total())->toBe(1)
        ->and($discovery->search(['district_id' => $phase1->id])->total())->toBe(1)
        ->and($discovery->search(['state' => 'FCT'])->items()[0]->id)->toBe($fctProp->id);
});
