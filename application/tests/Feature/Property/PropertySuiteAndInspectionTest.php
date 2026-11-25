<?php

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Investment\Actions\CompleteInvestmentPaymentAction;
use App\Domains\Investment\Actions\CreateInvestmentOrderAction;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\LegalOwnership\Services\PropertyLegalClearanceService;
use App\Domains\Payment\Actions\ReviewOfflinePaymentAction;
use App\Domains\Payment\Actions\SubmitOfflinePaymentAction;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Exceptions\InvalidPaymentWebhookException;
use App\Domains\Payment\Models\Payment;
use App\Domains\Payment\Services\PaystackGatewayService;
use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\MediaType;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Exceptions\InvalidInspectionStatusTransitionException;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyInspection;
use App\Domains\Property\Models\PropertyMedia;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function createVerifiedInvestorWithKyc(): User {
    $user = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    KycProfile::create([
        'user_id'    => $user->id,
        'kyc_status' => KycStatus::APPROVED,
        'first_name' => 'Investor',
        'last_name'  => 'Verified',
        'bvn'        => '12345678901',
    ]);
    return $user;
}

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

test('property awaiting legal due diligence cannot accept investment orders', function () {
    $admin = User::factory()->create();
    $investor = createVerifiedInvestorWithKyc();

    // Active property but pending legal clearance
    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Uncleared Luxury Estate',
        'slug'                              => 'uncleared-luxury-estate',
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'status'                            => PropertyStatus::ACTIVE,
        'legal_clearance_status'            => LegalClearanceStatus::PENDING_DUE_DILIGENCE,
        'currency'                          => 'NGN',
        'price_total'                       => 100000000.00,
        'price_per_unit'                    => 1000000.00,
        'total_units'                       => 100,
        'available_units'                   => 100,
        'min_investment_amount'             => 1000000.00,
        'location_address'                  => 'Lagos',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Test.',
        'created_by_id'                     => $admin->id,
    ]);

    // Controller invocation
    $response = $this->actingAs($investor)->post(route('investor.invest', $property->slug), [
        'units_count' => 1,
    ]);
    $response->assertSessionHasErrors(['investment']);

    // Direct action invocation
    expect(fn () => app(CreateInvestmentOrderAction::class)->execute($investor, $property, 1))
        ->toThrow(PropertyLegalClearanceException::class);

    expect(Investment::count())->toBe(0);
});

test('property awaiting legal due diligence cannot initialize paystack payments', function () {
    $investor = createVerifiedInvestorWithKyc();

    $property = Property::create([
        'uuid'                   => (string) Str::uuid(),
        'title'                  => 'Uncleared Property For Paystack',
        'slug'                   => 'uncleared-paystack',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::RESTRICTED_LEGAL_HOLD,
        'currency'               => 'NGN',
        'price_total'            => 50000000.00,
        'price_per_unit'         => 1000000.00,
        'total_units'            => 50,
        'available_units'        => 50,
        'min_investment_amount'  => 1000000.00,
        'location_address'       => 'Lagos',
        'location_city'          => 'Lagos',
        'location_state'         => 'Lagos',
        'location_country'       => 'Nigeria',
        'description'            => 'Test.',
        'created_by_id'          => $investor->id,
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 1,
        'unit_price'       => 1000000.00,
        'total_amount'     => 1000000.00,
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);

    $response = $this->actingAs($investor)->postJson(route('payment.paystack.init', $investment->uuid));
    $response->assertStatus(422);

    expect(fn () => app(PaystackGatewayService::class)->initializePayment($investment, $investor, 'https://example.com'))
        ->toThrow(PropertyLegalClearanceException::class);
});

test('offline payments cannot be submitted or approved for uncleared properties', function () {
    Storage::fake('local');
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = createVerifiedInvestorWithKyc();

    $property = Property::create([
        'uuid'                   => (string) Str::uuid(),
        'title'                  => 'Uncleared Offline Property',
        'slug'                   => 'uncleared-offline',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::PENDING_DUE_DILIGENCE,
        'currency'               => 'NGN',
        'price_total'            => 50000000.00,
        'price_per_unit'         => 1000000.00,
        'total_units'            => 50,
        'available_units'        => 50,
        'min_investment_amount'  => 1000000.00,
        'location_address'       => 'Lagos',
        'location_city'          => 'Lagos',
        'location_state'         => 'Lagos',
        'location_country'       => 'Nigeria',
        'description'            => 'Test.',
        'created_by_id'          => $admin->id,
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 1,
        'unit_price'       => 1000000.00,
        'total_amount'     => 1000000.00,
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);

    $file = UploadedFile::fake()->create('teller.pdf', 200, 'application/pdf');

    // Submit attempt fails
    $response = $this->actingAs($investor)->post(route('payment.offline.store', $investment->uuid), [
        'bank_name'            => 'GTBank',
        'account_number_last4' => '1234',
        'bank_reference'       => 'GTB-TX-999',
        'transfer_date'        => now()->toDateString(),
        'receipt_file'         => $file,
    ]);
    $response->assertSessionHasErrors(['payment']);

    expect(fn () => app(SubmitOfflinePaymentAction::class)->execute($investment, $investor, [
        'bank_name'            => 'GTBank',
        'account_number_last4' => '1234',
        'bank_reference'       => 'GTB-TX-999',
        'transfer_date'        => now()->toDateString(),
    ], $file))->toThrow(PropertyLegalClearanceException::class);

    // If an offline payment somehow existed, reviewing and approving it is rejected
    $payment = Payment::create([
        'uuid'                 => (string) Str::uuid(),
        'investment_id'        => $investment->id,
        'user_id'              => $investor->id,
        'method'               => PaymentMethod::OFFLINE_BANK_TRANSFER,
        'currency'             => 'NGN',
        'amount'               => 1000000.00,
        'status'               => PaymentStatus::PENDING_VERIFICATION,
        'idempotency_key'      => 'idemp-offline-1',
        'bank_name'            => 'GTBank',
        'account_number_last4' => '1234',
        'bank_reference'       => 'REF1',
        'transfer_date'        => now()->toDateString(),
    ]);

    expect(fn () => app(ReviewOfflinePaymentAction::class)->execute($payment, true, $admin, 'Approve attempt'))
        ->toThrow(PropertyLegalClearanceException::class);
});

test('paystack webhook rejects payment fulfillment and allotment for uncleared property', function () {
    $investor = User::factory()->create();

    $property = Property::create([
        'uuid'                   => (string) Str::uuid(),
        'title'                  => 'Webhook Clearance Test Property',
        'slug'                   => 'webhook-clearance-prop',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::PENDING_DUE_DILIGENCE,
        'currency'               => 'NGN',
        'price_total'            => 50000000.00,
        'price_per_unit'         => 1000000.00,
        'total_units'            => 50,
        'available_units'        => 50,
        'min_investment_amount'  => 1000000.00,
        'location_address'       => 'Lagos',
        'location_city'          => 'Lagos',
        'location_state'         => 'Lagos',
        'location_country'       => 'Nigeria',
        'description'            => 'Test.',
        'created_by_id'          => $investor->id,
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 1,
        'unit_price'       => 1000000.00,
        'total_amount'     => 1000000.00,
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);

    $payment = Payment::create([
        'uuid'               => (string) Str::uuid(),
        'investment_id'      => $investment->id,
        'user_id'            => $investor->id,
        'method'             => PaymentMethod::PAYSTACK,
        'currency'           => 'NGN',
        'amount'             => 1000000.00,
        'status'             => PaymentStatus::INITIATED,
        'idempotency_key'    => 'idemp-ps-clearance',
        'paystack_reference' => 'PPRO-CLR-REF-1',
    ]);

    $payload = [
        'event' => 'charge.success',
        'data'  => [
            'reference' => 'PPRO-CLR-REF-1',
            'status'    => 'success',
            'amount'    => 100000000, // 1,000,000 NGN in kobo
            'currency'  => 'NGN',
        ],
    ];

    expect(fn () => app(PaystackGatewayService::class)->handleWebhook($payload))
        ->toThrow(InvalidPaymentWebhookException::class);

    expect($payment->fresh()->status)->toBe(PaymentStatus::FAILED);

    // Direct CompleteInvestmentPaymentAction check
    expect(fn () => app(CompleteInvestmentPaymentAction::class)->execute($payment))
        ->toThrow(PropertyLegalClearanceException::class);
});

test('database unique constraint prevents duplicate active bookings while allowing rebooking after cancellation', function () {
    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Rebooking Integrity Property',
        'slug'                  => 'rebooking-prop',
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
        'created_by_id'         => $investor->id,
    ]);

    $targetDate = now()->addDays(7)->toDateString();

    // 1. Initial booking succeeds
    $booking1 = app(\App\Domains\Property\Actions\SchedulePropertyInspectionAction::class)->execute(
        $property,
        $investor,
        ['inspection_date' => $targetDate, 'time_slot' => '10:00 AM - 12:00 PM']
    );

    expect($booking1)->not->toBeNull()
        ->and($booking1->status)->toBe(InspectionStatus::PENDING);

    // 2. Attempting a concurrent / duplicate active booking for the same date must fail
    expect(fn () => app(\App\Domains\Property\Actions\SchedulePropertyInspectionAction::class)->execute(
        $property,
        $investor,
        ['inspection_date' => $targetDate, 'time_slot' => '02:00 PM - 04:00 PM']
    ))->toThrow(\App\Domains\Property\Exceptions\InvalidInspectionBookingException::class);

    // 3. Cancel the active booking
    $this->actingAs($investor)->patch(route('investor.inspections.cancel', $booking1->uuid));
    expect($booking1->fresh()->status)->toBe(InspectionStatus::CANCELLED);

    // 4. Rebooking for the SAME property and date must now SUCCEED!
    $booking2 = app(\App\Domains\Property\Actions\SchedulePropertyInspectionAction::class)->execute(
        $property,
        $investor,
        ['inspection_date' => $targetDate, 'time_slot' => '02:00 PM - 04:00 PM']
    );

    expect($booking2)->not->toBeNull()
        ->and($booking2->id)->not->toBe($booking1->id)
        ->and($booking2->status)->toBe(InspectionStatus::PENDING);

    // Historical records are preserved
    expect(PropertyInspection::where('property_id', $property->id)->where('user_id', $investor->id)->count())->toBe(2);
});

test('inspection state machine rejects transitions from terminal states and invalid reversals', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = User::factory()->create();

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'State Machine Property',
        'slug'                  => 'state-machine-prop',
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
        'inspection_date' => now()->addDays(5)->toDateString(),
        'time_slot'       => '10:00 AM - 12:00 PM',
        'status'          => InspectionStatus::PENDING,
    ]);

    $updateAction = app(\App\Domains\Property\Actions\UpdateInspectionStatusAction::class);

    // 1. PENDING -> CONFIRMED (valid)
    $inspection = $updateAction->execute($inspection, InspectionStatus::CONFIRMED, $admin);
    expect($inspection->status)->toBe(InspectionStatus::CONFIRMED);

    // 2. CONFIRMED -> PENDING (invalid rollback)
    expect(fn () => $updateAction->execute($inspection, InspectionStatus::PENDING, $admin))
        ->toThrow(InvalidInspectionStatusTransitionException::class);

    // 3. CONFIRMED -> ATTENDED (valid transition to terminal)
    $inspection = $updateAction->execute($inspection, InspectionStatus::ATTENDED, $admin);
    expect($inspection->status)->toBe(InspectionStatus::ATTENDED);

    // 4. ATTENDED -> any other status (terminal state reversal must fail!)
    expect(fn () => $updateAction->execute($inspection, InspectionStatus::PENDING, $admin))
        ->toThrow(InvalidInspectionStatusTransitionException::class);

    expect(fn () => $updateAction->execute($inspection, InspectionStatus::CONFIRMED, $admin))
        ->toThrow(InvalidInspectionStatusTransitionException::class);

    expect(fn () => $updateAction->execute($inspection, InspectionStatus::CANCELLED, $admin))
        ->toThrow(InvalidInspectionStatusTransitionException::class);

    // 5. CANCELLED -> any other status (terminal state reversal must fail!)
    $cancelledInspection = PropertyInspection::create([
        'uuid'            => (string) Str::uuid(),
        'property_id'     => $property->id,
        'user_id'         => $investor->id,
        'inspection_date' => now()->addDays(6)->toDateString(),
        'time_slot'       => '10:00 AM - 12:00 PM',
        'status'          => InspectionStatus::CANCELLED,
    ]);

    expect(fn () => $updateAction->execute($cancelledInspection, InspectionStatus::PENDING, $admin))
        ->toThrow(InvalidInspectionStatusTransitionException::class);

    expect(fn () => $updateAction->execute($cancelledInspection, InspectionStatus::CONFIRMED, $admin))
        ->toThrow(InvalidInspectionStatusTransitionException::class);
});

test('all inspection mutations are logged in audit_logs with actor, action, and state snapshots', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $guide = User::factory()->create(['name' => 'Site Guide Daniel']);
    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Audit Inspection Property',
        'slug'                  => 'audit-insp-prop',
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

    // 1. Schedule Inspection
    $inspection = app(\App\Domains\Property\Actions\SchedulePropertyInspectionAction::class)->execute(
        $property,
        $investor,
        ['inspection_date' => now()->addDays(10)->toDateString(), 'time_slot' => '11:00 AM - 01:00 PM']
    );

    $createLog = AuditLog::where('entity_type', PropertyInspection::class)
        ->where('entity_id', $inspection->id)
        ->where('action', 'inspection.created')
        ->first();

    expect($createLog)->not->toBeNull()
        ->and($createLog->actor_id)->toBe($investor->id)
        ->and($createLog->new_values['status'])->toBe('pending');

    // 2. Admin Confirms & Assigns Guide
    $updateAction = app(\App\Domains\Property\Actions\UpdateInspectionStatusAction::class);
    $inspection = $updateAction->execute(
        $inspection,
        InspectionStatus::CONFIRMED,
        $admin,
        'Meeting Engr Daniel at main gate',
        $guide->id
    );

    $confirmLog = AuditLog::where('entity_type', PropertyInspection::class)
        ->where('entity_id', $inspection->id)
        ->where('action', 'inspection.confirmed')
        ->first();

    expect($confirmLog)->not->toBeNull()
        ->and($confirmLog->actor_id)->toBe($admin->id)
        ->and($confirmLog->old_values['status'])->toBe('pending')
        ->and($confirmLog->new_values['status'])->toBe('confirmed')
        ->and($confirmLog->new_values['assigned_guide_id'])->toBe($guide->id)
        ->and($confirmLog->new_values['admin_notes'])->toContain('Engr Daniel');

    // 3. Cancellation Audit Log
    $anotherInspection = PropertyInspection::create([
        'uuid'            => (string) Str::uuid(),
        'property_id'     => $property->id,
        'user_id'         => $investor->id,
        'inspection_date' => now()->addDays(12)->toDateString(),
        'time_slot'       => '02:00 PM - 04:00 PM',
        'status'          => InspectionStatus::PENDING,
    ]);

    $this->actingAs($investor)->patch(route('investor.inspections.cancel', $anotherInspection->uuid));

    $cancelLog = AuditLog::where('entity_type', PropertyInspection::class)
        ->where('entity_id', $anotherInspection->id)
        ->where('action', 'inspection.cancelled')
        ->first();

    expect($cancelLog)->not->toBeNull()
        ->and($cancelLog->actor_id)->toBe($investor->id)
        ->and($cancelLog->new_values['status'])->toBe('cancelled');
});

test('paystack webhook enforces strict exact subunit equality and rejects overpayments and underpayments', function () {
    $admin = User::factory()->create();
    $investor = User::factory()->create();

    $property = Property::create([
        'uuid'                   => (string) Str::uuid(),
        'title'                  => 'Cleared Paystack Subunit Property',
        'slug'                   => 'cleared-paystack-subunits',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'            => 100000000.00,
        'price_per_unit'         => 1000000.00,
        'total_units'            => 100,
        'available_units'        => 100,
        'min_investment_amount'  => 1000000.00,
        'location_address'       => 'Lagos',
        'location_city'          => 'Lagos',
        'location_state'         => 'Lagos',
        'location_country'       => 'Nigeria',
        'description'            => 'Test.',
        'created_by_id'          => $admin->id,
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 1,
        'unit_price'       => 1000000.00,
        'total_amount'     => 1000000.00, // 1,000,000 NGN = 100,000,000 kobo
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);

    $payment = Payment::create([
        'uuid'               => (string) Str::uuid(),
        'investment_id'      => $investment->id,
        'user_id'            => $investor->id,
        'method'             => PaymentMethod::PAYSTACK,
        'currency'           => 'NGN',
        'amount'             => 1000000.00,
        'status'             => PaymentStatus::INITIATED,
        'idempotency_key'    => 'idemp-subunit-test',
        'paystack_reference' => 'PPRO-SUB-100',
    ]);

    $gateway = app(PaystackGatewayService::class);

    // 1. Underpayment (e.g. 99,999,900 kobo instead of 100,000,000)
    expect(fn () => $gateway->handleWebhook([
        'event' => 'charge.success',
        'data'  => [
            'reference' => 'PPRO-SUB-100',
            'status'    => 'success',
            'amount'    => 99999900,
            'currency'  => 'NGN',
        ],
    ]))->toThrow(InvalidPaymentWebhookException::class, 'Underpaid transaction');

    expect($payment->fresh()->status)->toBe(PaymentStatus::FAILED);

    // Reset status to INITIATED for overpayment test
    $payment->update(['status' => PaymentStatus::INITIATED]);

    // 2. Overpayment (e.g. 100,000,100 kobo instead of 100,000,000)
    expect(fn () => $gateway->handleWebhook([
        'event' => 'charge.success',
        'data'  => [
            'reference' => 'PPRO-SUB-100',
            'status'    => 'success',
            'amount'    => 100000100,
            'currency'  => 'NGN',
        ],
    ]))->toThrow(InvalidPaymentWebhookException::class, 'Overpaid transaction');

    expect($payment->fresh()->status)->toBe(PaymentStatus::FAILED);

    // Reset status to INITIATED for currency mismatch test
    $payment->update(['status' => PaymentStatus::INITIATED]);

    // 3. Currency mismatch
    expect(fn () => $gateway->handleWebhook([
        'event' => 'charge.success',
        'data'  => [
            'reference' => 'PPRO-SUB-100',
            'status'    => 'success',
            'amount'    => 100000000,
            'currency'  => 'USD',
        ],
    ]))->toThrow(InvalidPaymentWebhookException::class, 'Currency mismatch');

    // Reset status to INITIATED for exact match test
    $payment->update(['status' => PaymentStatus::INITIATED]);

    // 4. Exact subunit match (100,000,000 subunits)
    $processed = $gateway->handleWebhook([
        'event' => 'charge.success',
        'data'  => [
            'reference' => 'PPRO-SUB-100',
            'status'    => 'success',
            'amount'    => 100000000,
            'currency'  => 'NGN',
        ],
    ]);

    expect($processed->status)->toBe(PaymentStatus::VERIFIED)
        ->and($investment->fresh()->status)->toBe(InvestmentStatus::ALLOTTED)
        ->and($investment->fresh()->ownership_record_id)->not->toBeNull();
});

test('external virtual tour URL requires https protocol and property media prioritizes featured hero', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Media Security Property',
        'slug'                  => 'media-sec-prop',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::DRAFT,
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

    // 1. Insecure http:// tour link must be rejected by validation
    $responseInsecure = $this->actingAs($admin)->post(route('admin.properties.media.store', $property->uuid), [
        'media_type'   => MediaType::VIRTUAL_TOUR->value,
        'title'        => 'Insecure Virtual Tour',
        'external_url' => 'http://insecure-tours.com/3d/view',
    ]);
    $responseInsecure->assertSessionHasErrors(['external_url']);

    // 2. Secure https:// tour link succeeds
    $responseSecure = $this->actingAs($admin)->post(route('admin.properties.media.store', $property->uuid), [
        'media_type'   => MediaType::VIRTUAL_TOUR->value,
        'title'        => 'Secure Virtual Tour',
        'external_url' => 'https://secure-tours.com/3d/view',
    ]);
    $responseSecure->assertSessionHasNoErrors();

    // 3. Featured media sorting priority
    $media1 = PropertyMedia::create([
        'uuid'        => (string) Str::uuid(),
        'property_id' => $property->id,
        'media_type'  => MediaType::IMAGE,
        'title'       => 'Image 1 (Not Featured)',
        'sort_order'  => 1,
        'is_featured' => false,
    ]);

    $media2 = PropertyMedia::create([
        'uuid'        => (string) Str::uuid(),
        'property_id' => $property->id,
        'media_type'  => MediaType::IMAGE,
        'title'       => 'Image 2 (Featured Hero)',
        'sort_order'  => 2,
        'is_featured' => true,
    ]);

    $firstMedia = $property->fresh()->media->first();
    expect($firstMedia->id)->toBe($media2->id)
        ->and($firstMedia->is_featured)->toBeTrue();
});
