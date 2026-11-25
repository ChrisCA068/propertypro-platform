<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\MediaType;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyInspection;
use App\Domains\Property\Models\PropertyMedia;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

test('super admin can create a property with legal ownership defaults and syndication parameters', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $response = $this->actingAs($admin)->post(route('admin.properties.store'), [
        'title'                   => 'Eko Atlantic Pearl Towers',
        'property_type'           => PropertyType::RESIDENTIAL->value,
        'investment_model'        => InvestmentModel::FRACTIONAL->value,
        'ownership_structure'     => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT->value,
        'status'                  => PropertyStatus::DRAFT->value,
        'currency'                => 'NGN',
        'price_total'             => 250000000.00,
        'price_per_unit'          => 2500000.00,
        'total_units'             => 100,
        'min_investment_amount'   => 2500000.00,
        'projected_tenure_months' => 36,
        'location_address'        => 'Boulevard A, Eko Atlantic City',
        'location_city'           => 'Lagos',
        'location_state'          => 'Lagos',
        'location_country'        => 'Nigeria',
        'description'             => 'Prime waterfront residential towers in Eko Atlantic City.',
        'features'                => ['Ocean View', 'Independent Power', '24/7 Security'],
    ]);

    $property = Property::where('slug', 'eko-atlantic-pearl-towers')->first();
    expect($property)->not->toBeNull()
        ->and((float) $property->price_total)->toBe(250000000.00)
        ->and((float) $property->price_per_unit)->toBe(2500000.00)
        ->and($property->total_units)->toBe(100)
        ->and($property->available_units)->toBe(100)
        ->and((float) $property->total_legal_ownership_percent)->toBe(100.000000)
        ->and((float) $property->allocated_legal_ownership_percent)->toBe(0.000000);

    $response->assertRedirect(route('admin.properties.edit', $property->uuid));
});

test('super admin can update property asset details and financial metrics', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Maitama Luxury Villa',
        'slug'                              => 'maitama-luxury-villa',
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::WHOLE,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'status'                            => PropertyStatus::DRAFT,
        'currency'                          => 'NGN',
        'price_total'                       => 500000000.00,
        'min_investment_amount'             => 500000000.00,
        'location_address'                  => 'Gana Street',
        'location_city'                     => 'Abuja',
        'location_state'                    => 'FCT',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Diplomatic zone villa.',
        'created_by_id'                     => $admin->id,
    ]);

    $response = $this->actingAs($admin)->put(route('admin.properties.update', $property->uuid), [
        'title'                   => 'Maitama Luxury Villa Renovation',
        'property_type'           => PropertyType::RESIDENTIAL->value,
        'investment_model'        => InvestmentModel::WHOLE->value,
        'ownership_structure'     => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT->value,
        'status'                  => PropertyStatus::ACTIVE->value,
        'price_total'             => 550000000.00,
        'min_investment_amount'   => 550000000.00,
        'location_address'        => 'Gana Street Renovated',
        'location_city'           => 'Abuja',
        'location_state'          => 'FCT',
        'location_country'        => 'Nigeria',
        'description'             => 'Updated diplomatic zone luxury villa.',
    ]);

    $response->assertRedirect();
    $property->refresh();

    expect($property->title)->toBe('Maitama Luxury Villa Renovation')
        ->and((float) $property->price_total)->toBe(550000000.00)
        ->and($property->status)->toBe(PropertyStatus::ACTIVE)
        ->and($property->published_at)->not->toBeNull();
});

test('super admin can attach media files and external 3D virtual tour URLs and set hero image', function () {
    Storage::fake('public');

    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Ikoyi Panorama',
        'slug'                  => 'ikoyi-panorama',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::DRAFT,
        'currency'              => 'NGN',
        'price_total'           => 100000000.00,
        'min_investment_amount' => 1000000.00,
        'location_address'      => 'Bourdillon',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Test.',
        'created_by_id'         => $admin->id,
    ]);

    // 1. Upload Image Media
    $fakeFile = UploadedFile::fake()->create('front_view.jpg', 500, 'image/jpeg');
    $responseImage = $this->actingAs($admin)->post(route('admin.properties.media.store', $property->uuid), [
        'media_type'  => MediaType::IMAGE->value,
        'title'       => 'Front Facade View',
        'file'        => $fakeFile,
        'is_featured' => true,
    ]);

    $responseImage->assertRedirect();
    $imageMedia = PropertyMedia::where('property_id', $property->id)->first();
    expect($imageMedia)->not->toBeNull()
        ->and($imageMedia->media_type)->toBe(MediaType::IMAGE)
        ->and($imageMedia->is_featured)->toBeTrue()
        ->and($imageMedia->file_path)->not->toBeNull();

    // 2. Attach External 3D Tour Link
    $responseTour = $this->actingAs($admin)->post(route('admin.properties.media.store', $property->uuid), [
        'media_type'   => MediaType::VIRTUAL_TOUR->value,
        'title'        => '3D Matterport Virtual Walkthrough',
        'external_url' => 'https://my.matterport.com/show/?m=example123',
    ]);

    $responseTour->assertRedirect();
    $tourMedia = PropertyMedia::where('property_id', $property->id)->where('media_type', MediaType::VIRTUAL_TOUR)->first();
    expect($tourMedia)->not->toBeNull()
        ->and($tourMedia->external_url)->toBe('https://my.matterport.com/show/?m=example123')
        ->and($tourMedia->is_featured)->toBeFalse();

    // 3. Set Tour as Featured Hero
    $this->actingAs($admin)->patch(route('admin.properties.media.featured', $tourMedia->uuid));
    expect($tourMedia->fresh()->is_featured)->toBeTrue()
        ->and($imageMedia->fresh()->is_featured)->toBeFalse();

    // 4. Delete Media
    $this->actingAs($admin)->delete(route('admin.properties.media.destroy', $imageMedia->uuid));
    expect(PropertyMedia::find($imageMedia->id))->toBeNull();
});

test('verified investor can schedule a site visit inspection for an active property', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investor->assignRole('investor');

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Victoria Garden City Villa',
        'slug'                  => 'vgc-villa',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'NGN',
        'price_total'           => 120000000.00,
        'min_investment_amount' => 1200000.00,
        'location_address'      => 'Road 12, VGC',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Spacious duplex in VGC.',
        'created_by_id'         => $admin->id,
    ]);

    $tomorrow = now()->addDay()->toDateString();

    $response = $this->actingAs($investor)->post(route('properties.inspections.store', $property->slug), [
        'inspection_date' => $tomorrow,
        'time_slot'       => '10:00 AM - 12:00 PM',
        'attendees_count' => 2,
        'notes'           => 'Would like to inspect roofing and mechanical room.',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $inspection = PropertyInspection::where('property_id', $property->id)
        ->where('user_id', $investor->id)
        ->first();

    expect($inspection)->not->toBeNull()
        ->and($inspection->status)->toBe(InspectionStatus::PENDING)
        ->and($inspection->time_slot)->toBe('10:00 AM - 12:00 PM')
        ->and($inspection->attendees_count)->toBe(2)
        ->and($inspection->notes)->toBe('Would like to inspect roofing and mechanical room.');
});

test('inspection scheduling rejects dates in the past and duplicate active bookings for the same day', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Lekki Pearl',
        'slug'                  => 'lekki-pearl',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'NGN',
        'price_total'           => 100000000.00,
        'min_investment_amount' => 1000000.00,
        'location_address'      => 'Lekki',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Test.',
        'created_by_id'         => $admin->id,
    ]);

    // 1. Date in the past must fail validation
    $yesterday = now()->subDays(2)->toDateString();
    $responsePast = $this->actingAs($investor)->post(route('properties.inspections.store', $property->slug), [
        'inspection_date' => $yesterday,
        'time_slot'       => '10:00 AM - 12:00 PM',
        'attendees_count' => 1,
    ]);
    $responsePast->assertSessionHasErrors(['inspection_date']);

    // 2. Schedule valid future inspection
    $nextWeek = now()->addDays(5)->toDateString();
    $responseValid = $this->actingAs($investor)->post(route('properties.inspections.store', $property->slug), [
        'inspection_date' => $nextWeek,
        'time_slot'       => '10:00 AM - 12:00 PM',
        'attendees_count' => 1,
    ]);
    $responseValid->assertSessionHasNoErrors();

    // 3. Attempt duplicate booking for same user, property, and date -> Rejected
    $responseDuplicate = $this->actingAs($investor)->post(route('properties.inspections.store', $property->slug), [
        'inspection_date' => $nextWeek,
        'time_slot'       => '02:00 PM - 04:00 PM',
        'attendees_count' => 3,
    ]);
    $responseDuplicate->assertSessionHasErrors(['inspection']);
});

test('admin can review, confirm, add site guide notes, and mark inspection as attended', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $investor = User::factory()->create();
    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Banana Island Heights',
        'slug'                  => 'banana-island-heights',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'NGN',
        'price_total'           => 800000000.00,
        'min_investment_amount' => 8000000.00,
        'location_address'      => 'Banana Island',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Test.',
        'created_by_id'         => $admin->id,
    ]);

    $inspection = PropertyInspection::create([
        'uuid'            => (string) Str::uuid(),
        'property_id'     => $property->id,
        'user_id'         => $investor->id,
        'inspection_date' => now()->addDays(3)->toDateString(),
        'time_slot'       => '10:00 AM - 12:00 PM',
        'attendees_count' => 2,
        'status'          => InspectionStatus::PENDING,
    ]);

    // Admin confirms inspection and adds tour guide notes
    $responseConfirm = $this->actingAs($admin)->patch(route('admin.inspections.update', $inspection->uuid), [
        'status'      => InspectionStatus::CONFIRMED->value,
        'admin_notes' => 'Confirmed with site supervisor Engr. Ade. Transport arranged from gate.',
    ]);

    $responseConfirm->assertRedirect();
    $inspection->refresh();

    expect($inspection->status)->toBe(InspectionStatus::CONFIRMED)
        ->and($inspection->confirmed_by_id)->toBe($admin->id)
        ->and($inspection->confirmed_at)->not->toBeNull()
        ->and($inspection->admin_notes)->toContain('Engr. Ade');

    // After site visit, admin marks as attended
    $this->actingAs($admin)->patch(route('admin.inspections.update', $inspection->uuid), [
        'status' => InspectionStatus::ATTENDED->value,
    ]);

    expect($inspection->fresh()->status)->toBe(InspectionStatus::ATTENDED);
});

test('investor can cancel their own pending inspection appointment', function () {
    $admin = User::factory()->create();
    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Cancellable Inspection Property',
        'slug'                  => 'cancellable-insp-prop',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'NGN',
        'price_total'           => 100000000.00,
        'min_investment_amount' => 1000000.00,
        'location_address'      => 'Lagos',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Test.',
        'created_by_id'         => $admin->id,
    ]);

    $inspection = PropertyInspection::create([
        'uuid'            => (string) Str::uuid(),
        'property_id'     => $property->id,
        'user_id'         => $investor->id,
        'inspection_date' => now()->addDays(4)->toDateString(),
        'time_slot'       => '12:00 PM - 02:00 PM',
        'attendees_count' => 1,
        'status'          => InspectionStatus::PENDING,
    ]);

    $response = $this->actingAs($investor)->patch(route('investor.inspections.cancel', $inspection->uuid));
    $response->assertRedirect();
    $response->assertSessionHas('success');

    expect($inspection->fresh()->status)->toBe(InspectionStatus::CANCELLED);
});

test('investor cannot cancel another investors inspection appointment returning 403', function () {
    $admin = User::factory()->create();
    $investorA = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investorB = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Forbidden Inspection Property',
        'slug'                  => 'forbidden-insp-prop',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'NGN',
        'price_total'           => 100000000.00,
        'min_investment_amount' => 1000000.00,
        'location_address'      => 'Lagos',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Test.',
        'created_by_id'         => $admin->id,
    ]);

    $inspectionA = PropertyInspection::create([
        'uuid'            => (string) Str::uuid(),
        'property_id'     => $property->id,
        'user_id'         => $investorA->id,
        'inspection_date' => now()->addDays(4)->toDateString(),
        'time_slot'       => '12:00 PM - 02:00 PM',
        'attendees_count' => 1,
        'status'          => InspectionStatus::PENDING,
    ]);

    // Investor B attempts to cancel Investor A's inspection
    $response = $this->actingAs($investorB)->patch(route('investor.inspections.cancel', $inspectionA->uuid));
    $response->assertStatus(403);
});
