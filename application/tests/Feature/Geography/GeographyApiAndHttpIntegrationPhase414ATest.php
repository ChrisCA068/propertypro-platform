<?php

use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\District;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Estate;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
    $this->seed(GeographySeeder::class);
});

it('serves all five public geography lookup endpoints with safe JSON projections and multi-LGA locality support', function () {
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('country_id', $ng->id)->where('name', 'Lagos')->firstOrFail();
    $fct = State::where('country_id', $ng->id)->where('name', 'FCT')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();
    $ibeju = Lga::where('state_id', $lagos->id)->where('name', 'Ibeju-Lekki')->firstOrFail();
    $lekki = Locality::where('state_id', $lagos->id)->where('name', 'Lekki')->firstOrFail();

    $countriesRes = $this->getJson(route('geography.countries'))
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name', 'iso_code']]]);
    expect($countriesRes->json('data.0'))->not->toHaveKey('uuid');

    $this->getJson(route('geography.states', ['country_id' => $ng->id]))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data' => [['id', 'country_id', 'name', 'code', 'is_federal_capital']]]);

    $this->getJson(route('geography.lgas', ['state_id' => $lagos->id]))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure(['data' => [['id', 'state_id', 'name', 'code']]]);

    $localitiesRes = $this->getJson(route('geography.localities', ['state_id' => $lagos->id, 'lga_id' => $ibeju->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonStructure(['data' => [['id', 'state_id', 'name', 'code', 'lga_ids']]]);

    $lekkiPayload = $localitiesRes->json('data.0');
    expect($lekkiPayload['id'])->toBe($lekki->id)
        ->and($lekkiPayload['lga_ids'])->toContain($etiOsa->id, $ibeju->id)
        ->and($lekkiPayload)->not->toHaveKey('uuid');

    $this->getJson(route('geography.districts', ['locality_id' => $lekki->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonStructure(['data' => [['id', 'locality_id', 'name', 'code']]]);

    // Ensure FCT state filter does not leak Lagos localities
    $this->getJson(route('geography.localities', ['state_id' => $fct->id]))
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

it('filters public property discovery by geographic FKs while keeping legacy null-geography listings discoverable', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();
    $lekki = Locality::where('state_id', $lagos->id)->where('name', 'Lekki')->firstOrFail();
    $phase1 = District::where('locality_id', $lekki->id)->where('name', 'Lekki Phase 1')->firstOrFail();

    Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Lekki Geo Property',
        'slug'                  => 'lekki-geo-property',
        'property_type'         => PropertyType::RESIDENTIAL->value,
        'investment_model'      => InvestmentModel::WHOLE->value,
        'status'                => PropertyStatus::ACTIVE->value,
        'currency'              => 'NGN',
        'price_total'           => 50000000,
        'min_investment_amount' => 5000000,
        'location_address'      => '1 Admiralty Way',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'country_id'            => $ng->id,
        'state_id'              => $lagos->id,
        'lga_id'                => $etiOsa->id,
        'locality_id'           => $lekki->id,
        'district_id'           => $phase1->id,
        'description'           => 'Structured geo listing.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Legacy Abuja Property',
        'slug'                  => 'legacy-abuja-property',
        'property_type'         => PropertyType::RESIDENTIAL->value,
        'investment_model'      => InvestmentModel::WHOLE->value,
        'status'                => PropertyStatus::ACTIVE->value,
        'currency'              => 'NGN',
        'price_total'           => 40000000,
        'min_investment_amount' => 4000000,
        'location_address'      => '10 Maitama Road',
        'location_city'         => 'Abuja',
        'location_state'        => 'FCT',
        'location_country'      => 'Nigeria',
        'description'           => 'Legacy null-geo listing.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    // All five FK filters return the structured listing
    foreach ([
        ['country_id' => $ng->id],
        ['state_id' => $lagos->id],
        ['lga_id' => $etiOsa->id],
        ['locality_id' => $lekki->id],
        ['district_id' => $phase1->id],
    ] as $query) {
        $this->get(route('properties.index', $query))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Properties/Index')
                ->has('properties.data', 1)
                ->where('properties.data.0.slug', 'lekki-geo-property')
            );
    }

    // Legacy state filter still discovers null-geography listing
    $this->get(route('properties.index', ['state' => 'FCT']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('properties.data', 1)
            ->where('properties.data.0.slug', 'legacy-abuja-property')
        );

    // Omitted geo filters return both listings
    $this->get(route('properties.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('properties.data', 2));
});

it('enforces geography consistency on admin property HTTP create and update', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();
    $ikeja = Lga::where('state_id', $lagos->id)->where('name', 'Ikeja')->firstOrFail();
    $lekki = Locality::where('state_id', $lagos->id)->where('name', 'Lekki')->firstOrFail();
    $phase1 = District::where('locality_id', $lekki->id)->where('name', 'Lekki Phase 1')->firstOrFail();

    $payload = [
        'title'            => 'HTTP Geo Villa',
        'property_type'    => PropertyType::RESIDENTIAL->value,
        'investment_model' => InvestmentModel::WHOLE->value,
        'status'           => PropertyStatus::ACTIVE->value,
        'currency'         => 'NGN',
        'price_total'      => 80000000,
        'location_address' => '15 Admiralty Way',
        'location_city'    => 'Lagos',
        'location_state'   => 'Lagos',
        'location_country' => 'Nigeria',
        'description'      => 'HTTP property test.',
    ];

    // Invalid hierarchy rejected on store
    $this->actingAs($admin)
        ->post(route('admin.properties.store'), array_merge($payload, [
            'country_id'  => $ng->id,
            'state_id'    => $lagos->id,
            'lga_id'      => $ikeja->id,
            'locality_id' => $lekki->id,
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors(['geography']);

    // Valid hierarchy persisted on store
    $this->actingAs($admin)
        ->post(route('admin.properties.store'), array_merge($payload, [
            'country_id'  => $ng->id,
            'state_id'    => $lagos->id,
            'lga_id'      => $etiOsa->id,
            'locality_id' => $lekki->id,
            'district_id' => $phase1->id,
        ]))
        ->assertRedirect();

    $property = Property::where('title', 'HTTP Geo Villa')->firstOrFail();
    expect($property->district_id)->toBe($phase1->id);

    // Invalid partial update rejected
    $this->actingAs($admin)
        ->put(route('admin.properties.update', $property->uuid), array_merge($payload, [
            'lga_id' => $ikeja->id,
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors(['geography']);
});

it('enforces geography consistency, partial updates, and explicit null clearing on admin estate HTTP endpoints', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();
    $ikeja = Lga::where('state_id', $lagos->id)->where('name', 'Ikeja')->firstOrFail();
    $lekki = Locality::where('state_id', $lagos->id)->where('name', 'Lekki')->firstOrFail();
    $phase1 = District::where('locality_id', $lekki->id)->where('name', 'Lekki Phase 1')->firstOrFail();

    $base = [
        'name'             => 'Lekki Master Estate',
        'location_address' => '100 Lekki Expressway',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
    ];

    // Invalid hierarchy rejected on store
    $this->actingAs($admin)
        ->post(route('admin.estates.store'), array_merge($base, [
            'country_id'  => $ng->id,
            'state_id'    => $lagos->id,
            'lga_id'      => $ikeja->id,
            'locality_id' => $lekki->id,
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors(['geography']);

    // Valid hierarchy persisted on store
    $this->actingAs($admin)
        ->post(route('admin.estates.store'), array_merge($base, [
            'country_id'  => $ng->id,
            'state_id'    => $lagos->id,
            'lga_id'      => $etiOsa->id,
            'locality_id' => $lekki->id,
            'district_id' => $phase1->id,
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $estate = Estate::where('name', 'Lekki Master Estate')->firstOrFail();
    expect($estate->district_id)->toBe($phase1->id);

    // Omitted geographic fields remain unchanged on update
    $this->actingAs($admin)
        ->put(route('admin.estates.update', $estate->uuid), array_merge($base, [
            'name' => 'Lekki Master Estate Updated',
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $estate->refresh();
    expect($estate->name)->toBe('Lekki Master Estate Updated')
        ->and($estate->district_id)->toBe($phase1->id);

    // Invalid partial update rejected against existing locality_id
    $this->actingAs($admin)
        ->put(route('admin.estates.update', $estate->uuid), array_merge($base, [
            'lga_id' => $ikeja->id,
        ]))
        ->assertRedirect()
        ->assertSessionHasErrors(['geography']);

    // Explicit null clears district_id and lga_id cleanly
    $this->actingAs($admin)
        ->put(route('admin.estates.update', $estate->uuid), array_merge($base, [
            'lga_id'      => null,
            'district_id' => '',
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $estate->refresh();
    expect($estate->lga_id)->toBeNull()
        ->and($estate->district_id)->toBeNull()
        ->and($estate->locality_id)->toBe($lekki->id);
});
