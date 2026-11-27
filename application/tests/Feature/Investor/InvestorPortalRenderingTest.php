<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyInspection;
use App\Domains\RentalYield\Enums\RentalSettlementStatus;
use App\Domains\RentalYield\Models\PropertyRentalSettlement;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

function createVerifiedInvestor(array $attributes = []): User {
    $investor = User::factory()->create(array_merge([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ], $attributes));
    $investor->assignRole('investor');

    KycProfile::create([
        'user_id'    => $investor->id,
        'kyc_status' => KycStatus::APPROVED,
        'first_name' => $investor->first_name ?? 'Investor',
        'last_name'  => $investor->last_name ?? 'Test',
        'bvn'        => '12345678901',
    ]);

    return $investor;
}

function createClearedProperty(User $creator): Property {
    return Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Lekki Pearl Fractional Residences',
        'slug'                              => 'lekki-pearl-' . Str::random(6),
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'total_legal_ownership_percent'     => 100.000000,
        'allocated_legal_ownership_percent' => 0.000000,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 150000000.00,
        'price_per_unit'                    => 1500000.00,
        'total_units'                       => 100,
        'available_units'                   => 100,
        'min_investment_amount'             => 1500000.00,
        'location_address'                  => 'Admiralty Way, Lekki Phase 1',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Verified luxury residential fractional asset.',
        'created_by_id'                     => $creator->id,
    ]);
}

test('investor portfolio renders Investor/Portfolio with investments, wallets, and exitSettlements', function () {
    $investor = createVerifiedInvestor();
    $property = createClearedProperty($investor);

    Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 5,
        'unit_price'       => 1500000.00,
        'total_amount'     => 7500000.00,
        'status'           => InvestmentStatus::ALLOTTED,
        'allotted_at'      => now(),
    ]);

    $response = $this->actingAs($investor)->get(route('investor.portfolio'));

    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Investor/Portfolio')
        ->has('investments', 1)
        ->has('wallets')
        ->has('exitSettlements')
        ->where('investments.0.units_count', 5)
    );
});

test('investor portfolio supports clean empty state for new investors with zero investments', function () {
    $investor = createVerifiedInvestor();

    $response = $this->actingAs($investor)->get(route('investor.portfolio'));

    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Investor/Portfolio')
        ->has('investments', 0)
        ->has('wallets')
        ->has('exitSettlements', 0)
    );
});

test('investor ownership register renders Investor/OwnershipRegister with records', function () {
    $investor = createVerifiedInvestor();
    $property = createClearedProperty($investor);

    PropertyOwnershipRecord::create([
        'uuid'                  => (string) Str::uuid(),
        'certificate_number'    => 'OWN-TEST-0001',
        'property_id'           => $property->id,
        'user_id'               => $investor->id,
        'ownership_percentage'  => 5.000000,
        'units_count'           => 5,
        'acquisition_value'     => 7500000.00,
        'acquisition_date'      => now(),
        'legal_instrument_type' => 'Deed of Fractional Assignment',
        'status'                => OwnershipStatus::LEGALLY_CONFIRMED,
        'confirmed_at'          => now(),
    ]);

    $response = $this->actingAs($investor)->get(route('investor.ownership.index'));

    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Investor/OwnershipRegister')
        ->has('records', 1)
        ->where('records.0.certificate_number', 'OWN-TEST-0001')
        ->where('records.0.status', 'legally_confirmed')
    );
});

test('investor dividends renders Investor/Dividends with settlements and aggregated metric props', function () {
    $investor = createVerifiedInvestor();

    $response = $this->actingAs($investor)->get(route('investor.dividends.index'));

    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Investor/Dividends')
        ->has('settlements')
        ->has('totalGross')
        ->has('totalTaxWithheld')
        ->has('totalNetReceived')
        ->has('pendingPayout')
    );
});

test('investor checkout renders Investor/Checkout for the order owner and forbids access by another investor', function () {
    $investorA = createVerifiedInvestor(['email' => 'investor.a@propertypro.test']);
    $investorB = createVerifiedInvestor(['email' => 'investor.b@propertypro.test']);
    $property = createClearedProperty($investorA);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investorA->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 2,
        'unit_price'       => 1500000.00,
        'total_amount'     => 3000000.00,
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);

    // 1. Authorized Investor A can access their checkout
    $responseA = $this->actingAs($investorA)->get(route('investor.checkout', $investment->uuid));
    $responseA->assertStatus(200);
    $responseA->assertInertia(fn ($page) => $page
        ->component('Investor/Checkout')
        ->has('investment')
        ->where('investment.uuid', $investment->uuid)
        ->where('investment.units_count', 2)
    );

    // 2. Unauthorized Investor B is forbidden (HTTP 403) from accessing Investor A's checkout
    $responseB = $this->actingAs($investorB)->get(route('investor.checkout', $investment->uuid));
    $responseB->assertStatus(403);
});

test('withdrawals page renders Withdrawals/Index with withdrawals and active currencyPolicies', function () {
    $investor = createVerifiedInvestor();

    $response = $this->actingAs($investor)->get(route('withdrawals.index'));

    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Withdrawals/Index')
        ->has('withdrawals')
        ->has('currencyPolicies')
    );
});

test('investor inspections renders Investor/Inspections with inspections pagination', function () {
    $investor = createVerifiedInvestor();
    $property = createClearedProperty($investor);

    PropertyInspection::create([
        'uuid'            => (string) Str::uuid(),
        'property_id'     => $property->id,
        'user_id'         => $investor->id,
        'inspection_date' => now()->addDays(3)->toDateString(),
        'time_slot'       => '10:00 AM - 12:00 PM',
        'attendees_count' => 2,
        'status'          => 'pending',
    ]);

    $response = $this->actingAs($investor)->get(route('investor.inspections.index'));

    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Investor/Inspections')
        ->has('inspections.data', 1)
        ->where('inspections.data.0.attendees_count', 2)
    );
});

test('unauthenticated guest is redirected to login from investor routes', function () {
    $this->get(route('investor.portfolio'))->assertRedirect(route('login'));
    $this->get(route('investor.ownership.index'))->assertRedirect(route('login'));
    $this->get(route('investor.dividends.index'))->assertRedirect(route('login'));
    $this->get(route('withdrawals.index'))->assertRedirect(route('login'));
    $this->get(route('investor.inspections.index'))->assertRedirect(route('login'));
});
