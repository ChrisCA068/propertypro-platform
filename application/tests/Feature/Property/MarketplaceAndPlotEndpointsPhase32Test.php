<?php

use App\Domains\Audit\Models\AuditLog;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\Property\Actions\UpdatePropertyAction;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PlotStatus;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Estate;
use App\Domains\Property\Models\EstatePhase;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyFavourite;
use App\Domains\Property\Models\PropertyPlot;
use App\Domains\Property\Services\EstatePlotInventoryService;
use App\Models\User;
use App\Notifications\PropertyAvailabilityNotification;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

it('filters and sorts marketplace properties across all Phase 3 facets', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $estate = app(EstatePlotInventoryService::class)->createEstate([
        'name'             => 'Lekki Lagoon Precinct',
        'code'             => 'LLP01',
        'location_address' => 'Freedom Way',
        'city'             => 'Lekki',
        'state'            => 'Lagos',
        'status'           => PropertyStatus::ACTIVE->value,
        'is_featured'      => true,
    ], $admin);

    $p1 = Property::create([
        'uuid'                    => (string) Str::uuid(),
        'title'                   => 'Lagoon Terrace Villa',
        'slug'                    => 'lagoon-terrace-villa',
        'property_code'           => 'PRP-LLP-100',
        'property_type'           => PropertyType::RESIDENTIAL_HOUSE,
        'estate_id'               => $estate->id,
        'investment_model'        => InvestmentModel::WHOLE,
        'status'                  => PropertyStatus::ACTIVE,
        'legal_clearance_status'  => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'                => 'NGN',
        'price_total'             => 120000000,
        'min_investment_amount'   => 120000000,
        'projected_tenure_months' => 12,
        'land_size_sqm'           => 650,
        'expected_roi_percent'    => 22.50,
        'supports_outright'       => true,
        'supports_instalments'    => true,
        'is_featured'             => true,
        'popularity_score'        => 40,
        'location_address'        => 'Block A Freedom Way',
        'location_city'           => 'Lekki',
        'location_state'          => 'Lagos',
        'location_country'        => 'Nigeria',
        'description'             => 'Luxury villa with instalment plan.',
        'created_by_id'           => $admin->id,
        'published_at'            => now()->subDays(2),
    ]);

    $p2 = Property::create([
        'uuid'                    => (string) Str::uuid(),
        'title'                   => 'Wuse Commercial Plaza',
        'slug'                    => 'wuse-commercial-plaza',
        'property_code'           => 'PRP-ABJ-200',
        'property_type'           => PropertyType::COMMERCIAL_BUILDING,
        'investment_model'        => InvestmentModel::FRACTIONAL,
        'status'                  => PropertyStatus::ACTIVE,
        'legal_clearance_status'  => LegalClearanceStatus::TITLE_VERIFIED,
        'currency'                => 'NGN',
        'price_total'             => 80000000,
        'price_per_unit'          => 5000000,
        'min_investment_amount'   => 5000000,
        'projected_tenure_months' => 36,
        'unit_size_sqm'           => 250,
        'expected_roi_percent'    => 14.00,
        'supports_outright'       => true,
        'supports_instalments'    => false,
        'popularity_score'        => 95,
        'location_address'        => 'Aminu Kano Crescent',
        'location_city'           => 'Abuja',
        'location_state'          => 'FCT Abuja',
        'location_country'        => 'Nigeria',
        'description'             => 'Commercial office space.',
        'created_by_id'           => $admin->id,
        'published_at'            => now()->subDay(),
    ]);

    // Filter by state, payment_method=instalments, min_roi=20, duration<=18, min_size=500, title_status
    $filtered = $this->get(route('properties.index', [
        'state'          => 'Lagos',
        'payment_method' => 'instalments',
        'min_roi'        => 20,
        'duration'       => 18,
        'min_size'       => 500,
        'title_status'   => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE->value,
        'estate_id'      => $estate->id,
    ]));

    $filtered->assertOk()->assertInertia(fn ($page) => $page
        ->component('Properties/Index')
        ->has('properties.data', 1)
        ->where('properties.data.0.id', $p1->id)
    );

    // Sort by popularity -> p2 first
    $this->get(route('properties.index', ['sort' => 'popular']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('properties.data.0.id', $p2->id));

    // Sort by roi_desc -> p1 first
    $this->get(route('properties.index', ['sort' => 'roi_desc']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('properties.data.0.id', $p1->id));

    // Sort by price_asc -> p2 first (5M < 120M)
    $this->get(route('properties.index', ['sort' => 'price_asc']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('properties.data.0.id', $p2->id));

    // Sort by price_desc -> p1 first
    $this->get(route('properties.index', ['sort' => 'price_desc']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('properties.data.0.id', $p1->id));
});

it('supports property comparison route without colliding with slug route and excludes drafts publicly', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $active = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Compare Asset One',
        'slug'                  => 'compare-asset-one',
        'property_type'         => PropertyType::APARTMENT,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'NGN',
        'price_total'           => 50000000,
        'min_investment_amount' => 1000000,
        'location_address'      => 'Ikoyi',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Active listing.',
        'created_by_id'         => $admin->id,
    ]);

    $draft = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Hidden Draft Asset',
        'slug'                  => 'hidden-draft-asset',
        'property_type'         => PropertyType::APARTMENT,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::DRAFT,
        'currency'              => 'NGN',
        'price_total'           => 50000000,
        'min_investment_amount' => 1000000,
        'location_address'      => 'Ikoyi',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Draft listing.',
        'created_by_id'         => $admin->id,
    ]);

    $this->get(route('properties.compare', ['ids' => "{$active->slug},{$draft->slug}"]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Properties/Compare')
            ->has('properties', 1)
            ->where('properties.0.slug', $active->slug)
        );
});

it('supports favourites, availability notification toggles, and dispatches alerts when property or plot becomes available', function () {
    Notification::fake();

    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $watcherOn = User::factory()->create();
    $watcherOn->assignRole('investor');
    $watcherOff = User::factory()->create();
    $watcherOff->assignRole('investor');

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Banana Island Plots',
        'slug'                  => 'banana-island-plots',
        'property_type'         => PropertyType::RESIDENTIAL_LAND,
        'investment_model'      => InvestmentModel::WHOLE,
        'status'                => PropertyStatus::COMING_SOON,
        'currency'              => 'NGN',
        'price_total'           => 400000000,
        'min_investment_amount' => 400000000,
        'location_address'      => 'Banana Island',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Exclusive plots.',
        'created_by_id'         => $admin->id,
    ]);

    // Admin can favourite a coming_soon property, whereas public investor cannot toggle draft/coming_soon
    $this->actingAs($watcherOn)
        ->post(route('properties.favourite.toggle', $property->slug))
        ->assertNotFound();

    // Activate property via UpdatePropertyAction (preserving existing units)
    app(UpdatePropertyAction::class)->execute($property, [
        'status' => PropertyStatus::ACTIVE->value,
    ]);

    // Watchers toggle favourite & alert preference
    $this->actingAs($watcherOn)->postJson(route('properties.favourite.toggle', $property->slug))
        ->assertOk()
        ->assertJson(['favourited' => true, 'notify_on_availability' => true]);

    $this->actingAs($watcherOff)->postJson(route('properties.favourite.toggle', $property->slug))->assertOk();
    $this->actingAs($watcherOff)->patchJson(route('properties.favourite.alert', $property->slug), [
        'notify_on_availability' => false,
    ])->assertOk()->assertJson(['notify_on_availability' => false]);

    $this->actingAs($watcherOn)->get(route('favourites.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Properties/Favourites')
            ->has('favourites.data', 1)
        );

    // Reserve a plot and then release it -> triggers PropertyAvailabilityNotification ONLY for watcherOn
    $inventory = app(EstatePlotInventoryService::class);
    $plot = $inventory->createPlot($property, ['plot_number' => 'BI-01', 'price_ngn' => 200000000], $admin);
    $inventory->reservePlot($property, $plot, $watcherOff, 24);
    $inventory->cancelOrReleasePlot($property, $plot, $admin, 'Released for watchlist test');

    Notification::assertSentTo($watcherOn, PropertyAvailabilityNotification::class);
    Notification::assertNotSentTo($watcherOff, PropertyAvailabilityNotification::class);

    // Toggle off removes favourite
    $this->actingAs($watcherOn)->postJson(route('properties.favourite.toggle', $property->slug))
        ->assertOk()
        ->assertJson(['favourited' => false]);
    expect(PropertyFavourite::where('user_id', $watcherOn->id)->exists())->toBeFalse();
});

it('handles investor plot reservation endpoint without leaking holder PII and enforces admin plot RBAC endpoints', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super_admin');

    $compliance = User::factory()->create();
    $compliance->assignRole('compliance_officer');

    $nonAdminManager = User::factory()->create();
    $managerRole = Role::findOrCreate('custom_property_staff', 'web');
    $managerRole->givePermissionTo('manage_properties');
    $nonAdminManager->assignRole($managerRole);

    $investorA = User::factory()->create(['email' => 'investora@propertypro.ng']);
    $investorA->assignRole('investor');
    $investorB = User::factory()->create(['email' => 'investorb@propertypro.ng']);
    $investorB->assignRole('investor');

    // Unauthorized role blocked from /admin/estates
    $this->actingAs($compliance)->get(route('admin.estates.index'))->assertForbidden();

    // Super admin creates Estate + Phase via endpoint
    $this->actingAs($superAdmin)->post(route('admin.estates.store'), [
        'name'             => 'Eko Crest Estate',
        'code'             => 'EKOCREST',
        'location_address' => 'Lekki Expressway',
        'city'             => 'Lekki',
        'state'            => 'Lagos',
        'status'           => PropertyStatus::ACTIVE->value,
    ])->assertSessionHasNoErrors();

    $estate = Estate::where('code', 'EKOCREST')->firstOrFail();

    $this->actingAs($superAdmin)->post(route('admin.estates.phases.store', $estate->uuid), [
        'name' => 'Phase One',
        'code' => 'P1',
    ])->assertSessionHasNoErrors();

    $phase = EstatePhase::where('estate_id', $estate->id)->firstOrFail();

    // Create Property linked to Estate + Phase via AdminPropertyController
    $this->actingAs($superAdmin)->post(route('admin.properties.store'), [
        'title'                 => 'Eko Crest Residence',
        'property_code'         => 'PRP-EKO-01',
        'property_type'         => PropertyType::RESIDENTIAL_LAND->value,
        'estate_id'             => $estate->id,
        'estate_phase_id'       => $phase->id,
        'investment_model'      => InvestmentModel::WHOLE->value,
        'status'                => PropertyStatus::ACTIVE->value,
        'currency'              => 'NGN',
        'price_total'           => 80000000,
        'min_investment_amount' => 20000000,
        'location_address'      => 'Lekki Expressway',
        'location_city'         => 'Lekki',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Serviced plots.',
    ])->assertSessionHasNoErrors();

    $property = Property::where('property_code', 'PRP-EKO-01')->firstOrFail();

    // Admin batch-creates 2 plots
    $this->actingAs($superAdmin)->post(route('admin.properties.plots.batch', $property->uuid), [
        'estate_phase_id' => $phase->id,
        'prefix'          => 'EC-',
        'start_number'    => 1,
        'count'           => 2,
        'columns'         => 2,
        'price_ngn'       => 20000000,
    ])->assertSessionHasNoErrors();

    $plot1 = PropertyPlot::where('property_id', $property->id)->where('plot_number', 'EC-001')->firstOrFail();

    // Investor A reserves plot1 via endpoint
    $this->actingAs($investorA)
        ->post(route('properties.plots.reserve', [$property->slug, $plot1->uuid]))
        ->assertSessionHasNoErrors();

    expect($plot1->fresh()->status)->toBe(PlotStatus::RESERVED);

    // Investor B fails to reserve the already-reserved plot
    $this->actingAs($investorB)
        ->post(route('properties.plots.reserve', [$property->slug, $plot1->uuid]))
        ->assertSessionHasErrors('plot');

    // Public show page exposes sanitized plot without holder PII and increments popularity_score
    $beforePopularity = $property->popularity_score;
    $this->actingAs($investorB)->get(route('properties.show', $property->slug))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Properties/Show')
            ->has('plots', 2)
            ->missing('plots.0.reserved_by')
            ->missing('plots.0.allocated_to')
            ->where('plots.0.is_reserved_by_me', false)
        );
    expect($property->fresh()->popularity_score)->toBe($beforePopularity + 1);

    // Non-admin manager with manage_properties can view plot desk, but gets 403 on final allocate/sell
    $this->actingAs($nonAdminManager)->get(route('admin.properties.plots.index', $property->uuid))->assertOk();
    $this->actingAs($nonAdminManager)->post(route('admin.properties.plots.allocate', [$property->uuid, $plot1->uuid]), [
        'user_id' => $investorA->id,
    ])->assertForbidden();

    // Cannot record payment progress against investorA's reserved plot for investorB without releasing first
    $this->actingAs($superAdmin)->post(route('admin.properties.plots.payment', [$property->uuid, $plot1->uuid]), [
        'status'    => PlotStatus::PAYMENT_PENDING->value,
        'user_id'   => $investorB->id,
        'reference' => 'HIJACK-PAY',
    ])->assertSessionHasErrors('plot');

    // Super admin records payment progress, allocates, and marks sold
    $this->actingAs($superAdmin)->post(route('admin.properties.plots.payment', [$property->uuid, $plot1->uuid]), [
        'status'    => PlotStatus::PAYMENT_PENDING->value,
        'user_id'   => $investorA->id,
        'reference' => 'PAY-PLT-1',
    ])->assertSessionHasNoErrors();

    // Cannot allocate a payment_pending plot held by investorA to investorB
    $this->actingAs($superAdmin)->post(route('admin.properties.plots.allocate', [$property->uuid, $plot1->uuid]), [
        'user_id'   => $investorB->id,
        'reference' => 'MISMATCH',
    ])->assertSessionHasErrors('plot');

    $this->actingAs($superAdmin)->post(route('admin.properties.plots.allocate', [$property->uuid, $plot1->uuid]), [
        'user_id'   => $investorA->id,
        'reference' => 'ALLOC-1',
    ])->assertSessionHasNoErrors();

    $this->actingAs($superAdmin)->post(route('admin.properties.plots.sell', [$property->uuid, $plot1->uuid]), [
        'reference' => 'DEED-1',
    ])->assertSessionHasNoErrors();

    expect($plot1->fresh()->status)->toBe(PlotStatus::SOLD);

    // Sold plot protected against subsequent edits/releases & parent property cannot be deleted
    $this->actingAs($superAdmin)->patch(route('admin.properties.plots.update', [$property->uuid, $plot1->uuid]), [
        'price_ngn' => 99999999,
    ])->assertSessionHasErrors('plot');

    $this->actingAs($superAdmin)->post(route('admin.properties.plots.release', [$property->uuid, $plot1->uuid]), [
        'reason' => 'Should fail',
    ])->assertSessionHasErrors('plot');

    $this->actingAs($superAdmin)->delete(route('admin.properties.destroy', $property->uuid))
        ->assertSessionHasErrors('property');
    expect(Property::where('id', $property->id)->exists())->toBeTrue();

    // Updating estate writes AuditLog entry
    $this->actingAs($superAdmin)->put(route('admin.estates.update', $estate->uuid), [
        'name'             => 'Eko Crest Estate Updated',
        'location_address' => 'Lekki Expressway',
        'city'             => 'Lekki',
        'state'            => 'Lagos',
    ])->assertSessionHasNoErrors();
    expect(AuditLog::where('action', 'estate.updated')->where('entity_id', $estate->id)->exists())->toBeTrue();
});

it('persists availability alerts to the notifications table and deduplicates batch expiry alerts per property', function () {
    Mail::fake();

    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $watcher = User::factory()->create();
    $watcher->assignRole('investor');
    $reserver = User::factory()->create();
    $reserver->assignRole('investor');

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Kano Commercial Hub',
        'slug'                  => 'kano-commercial-hub',
        'property_type'         => PropertyType::COMMERCIAL_LAND,
        'investment_model'      => InvestmentModel::WHOLE,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'NGN',
        'price_total'           => 90000000,
        'min_investment_amount' => 15000000,
        'location_address'      => 'Zaria Road',
        'location_city'         => 'Kano',
        'location_state'        => 'Kano',
        'location_country'      => 'Nigeria',
        'description'           => 'Commercial plots.',
        'created_by_id'         => $admin->id,
    ]);

    PropertyFavourite::create([
        'user_id'                => $watcher->id,
        'property_id'            => $property->id,
        'notify_on_availability' => true,
    ]);

    $inventory = app(EstatePlotInventoryService::class);
    $plots = $inventory->createPlotBatch($property, [
        'prefix'    => 'KCH-',
        'count'     => 2,
        'price_ngn' => 15000000,
    ], $admin);

    $inventory->reservePlot($property, $plots[0], $reserver, 24);
    $inventory->reservePlot($property, $plots[1], $reserver, 24);
    PropertyPlot::whereIn('id', $plots->pluck('id'))->update(['reserved_until' => now()->subMinute()]);

    $this->artisan('plots:release-expired')->assertSuccessful();

    // Real notifications table receives 1 consolidated database notification (not 2) after commit
    expect($watcher->notifications()->count())->toBe(1);
    expect($watcher->notifications()->first()->data['title'])->toBe('Kano Commercial Hub');
});
