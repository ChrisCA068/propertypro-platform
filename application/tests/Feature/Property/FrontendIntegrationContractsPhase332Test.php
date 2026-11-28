<?php

use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PlotStatus;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Services\EstatePlotInventoryService;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

it('shares auth.user.email_verified on Properties/Show and enforces verified vs unverified reservation gates', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $verifiedInvestor = User::factory()->create(['email_verified_at' => now()]);
    $verifiedInvestor->assignRole('investor');

    $unverifiedInvestor = User::factory()->unverified()->create();
    $unverifiedInvestor->assignRole('investor');

    $property = Property::create([
        'uuid'                   => (string) Str::uuid(),
        'title'                  => 'Ikoyi Harbour Plots',
        'slug'                   => 'ikoyi-harbour-plots',
        'property_type'          => PropertyType::RESIDENTIAL_LAND,
        'investment_model'       => InvestmentModel::WHOLE,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'            => 100000000,
        'min_investment_amount'  => 25000000,
        'location_address'       => 'Bourdillon Road',
        'location_city'          => 'Ikoyi',
        'location_state'         => 'Lagos',
        'location_country'       => 'Nigeria',
        'description'            => 'Serviced residential plots.',
        'created_by_id'          => $admin->id,
    ]);

    $plot = app(EstatePlotInventoryService::class)->createPlot($property, [
        'plot_number' => 'IH-01',
        'price_ngn'   => 25000000,
    ], $admin);

    $this->actingAs($unverifiedInvestor)
        ->get(route('properties.show', $property->slug))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Properties/Show')
            ->where('auth.user.email_verified', false)
            ->missing('auth.user.email_verified_at')
        );

    $this->actingAs($verifiedInvestor)
        ->get(route('properties.show', $property->slug))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Properties/Show')
            ->where('auth.user.email_verified', true)
            ->where('plots.0.status', PlotStatus::AVAILABLE->value)
        );

    $this->actingAs($verifiedInvestor)
        ->post(route('properties.plots.reserve', [$property->slug, $plot->uuid]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $this->actingAs($verifiedInvestor)
        ->get(route('properties.show', $property->slug))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Properties/Show')
            ->where('plots.0.status', PlotStatus::RESERVED->value)
            ->where('plots.0.is_reserved_by_me', true)
            ->where('plots.0.reserved_until', fn ($val) => is_string($val) && strtotime($val) > time())
        );
});

it('provides estate phases, pagination links, and estate validation feedback for admin estate and plot UIs', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $inventory = app(EstatePlotInventoryService::class);

    $estateA = $inventory->createEstate([
        'name'             => 'Victoria Island Estate A',
        'code'             => 'VIEA01',
        'location_address' => 'Adeola Odeku',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'status'           => PropertyStatus::ACTIVE->value,
    ], $admin);

    $estateB = $inventory->createEstate([
        'name'             => 'Abuja Estate B',
        'code'             => 'ABJB02',
        'location_address' => 'Maitama Avenue',
        'city'             => 'Abuja',
        'state'            => 'FCT Abuja',
        'status'           => PropertyStatus::ACTIVE->value,
    ], $admin);

    $phaseA = $inventory->createPhase($estateA, ['name' => 'Phase Alpha', 'code' => 'PHA'], $admin);
    $phaseB = $inventory->createPhase($estateB, ['name' => 'Phase Beta', 'code' => 'PHB'], $admin);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'VI Alpha Parcels',
        'slug'                  => 'vi-alpha-parcels',
        'property_type'         => PropertyType::RESIDENTIAL_LAND,
        'estate_id'             => $estateA->id,
        'estate_phase_id'       => $phaseA->id,
        'investment_model'      => InvestmentModel::WHOLE,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'NGN',
        'price_total'           => 80000000,
        'min_investment_amount' => 20000000,
        'location_address'      => 'Adeola Odeku',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Phase-linked parcels.',
        'created_by_id'         => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.estates.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Estates/Index')
            ->has('estates.data', 2)
            ->has('estates.links')
        );

    $this->actingAs($admin)
        ->post(route('admin.estates.store'), ['name' => ''])
        ->assertSessionHasErrors(['name', 'location_address', 'city', 'state']);

    $this->actingAs($admin)
        ->put(route('admin.estates.update', $estateA->uuid), [
            'name'             => 'Victoria Island Estate A Edited',
            'location_address' => 'Adeola Odeku Street',
            'city'             => 'Lagos',
            'state'            => 'Lagos',
            'status'           => PropertyStatus::ACTIVE->value,
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $this->actingAs($admin)
        ->get(route('admin.properties.plots.index', $property->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Estates/Plots')
            ->where('property.estate.phases.0.id', $phaseA->id)
        );

    $this->actingAs($admin)
        ->post(route('admin.properties.plots.store', $property->uuid), [
            'estate_phase_id' => $phaseB->id,
            'plot_number'     => 'VI-ERR-01',
            'price_ngn'       => 20000000,
        ])
        ->assertSessionHasErrors('plot');
});

it('paginates investor favourites when more than twelve listings are saved', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = User::factory()->create();
    $investor->assignRole('investor');

    foreach (range(1, 13) as $i) {
        $prop = Property::create([
            'uuid'                  => (string) Str::uuid(),
            'title'                 => "Saved Estate Asset {$i}",
            'slug'                  => "saved-estate-asset-{$i}",
            'property_type'         => PropertyType::RESIDENTIAL_LAND,
            'investment_model'      => InvestmentModel::WHOLE,
            'status'                => PropertyStatus::ACTIVE,
            'currency'              => 'NGN',
            'price_total'           => 50000000,
            'min_investment_amount' => 10000000,
            'location_address'      => 'Lekki Phase 1',
            'location_city'         => 'Lagos',
            'location_state'        => 'Lagos',
            'location_country'      => 'Nigeria',
            'description'           => 'Active property.',
            'created_by_id'         => $admin->id,
        ]);

        $this->actingAs($investor)->postJson(route('properties.favourite.toggle', $prop->slug))->assertOk();
    }

    $this->actingAs($investor)
        ->get(route('favourites.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Properties/Favourites')
            ->has('favourites.data', 12)
            ->has('favourites.links', 4)
        );
});
