<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Auth\Enums\AccountStatus;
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
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

test('public landing page loads successfully with featured properties and platform stats', function () {
    $response = $this->get(route('welcome'));
    $response->assertStatus(200);
});

test('investor accessing dashboard receives full portfolio metrics and holdings without 500 error', function () {
    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investor->assignRole('investor');

    KycProfile::create([
        'user_id'    => $investor->id,
        'kyc_status' => KycStatus::APPROVED,
        'first_name' => 'Investor',
        'last_name'  => 'Test',
        'bvn'        => '12345678901',
    ]);

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Dashboard Test Property',
        'slug'                              => 'dashboard-test-property',
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'total_legal_ownership_percent'     => 100.000000,
        'allocated_legal_ownership_percent' => 20.000000,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 100000000.00,
        'min_investment_amount'             => 1000000.00,
        'location_address'                  => 'Lagos',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Test.',
        'created_by_id'                     => $investor->id,
    ]);

    PropertyOwnershipRecord::create([
        'uuid'                  => (string) Str::uuid(),
        'certificate_number'    => 'CERT-TEST-DASH',
        'property_id'           => $property->id,
        'user_id'               => $investor->id,
        'ownership_percentage'  => 20.000000,
        'acquisition_value'     => 20000000.00,
        'acquisition_date'      => now(),
        'legal_instrument_type' => 'Deed of Fractional Assignment',
        'status'                => OwnershipStatus::LEGALLY_CONFIRMED,
        'confirmed_at'          => now(),
    ]);

    $response = $this->actingAs($investor)->get(route('dashboard'));
    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Investor/Dashboard')
        ->has('metrics')
        ->has('holdings')
        ->has('wallets')
    );
});

test('super admin accessing dashboard receives executive management console', function () {
    $superAdmin = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $superAdmin->assignRole('super_admin');

    $response = $this->actingAs($superAdmin)->get(route('dashboard'));
    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Admin/Dashboard')
        ->has('metrics')
        ->has('actionQueue')
        ->where('isSuperAdmin', true)
    );
});

test('agent accessing dashboard receives partner console with network genealogy metrics', function () {
    $agent = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $agent->assignRole('agent');

    AgentProfile::create([
        'user_id'          => $agent->id,
        'agency_name'      => 'Apex Capital',
        'business_address' => '10 Marina Blvd',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'agent_status'     => AgentStatus::APPROVED,
        'submitted_at'     => now(),
        'reviewed_at'      => now(),
    ]);

    $response = $this->actingAs($agent)->get(route('dashboard'));
    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Agent/Dashboard')
        ->has('downlineCounts')
        ->has('earningsSummary')
        ->has('referralCode')
    );
});
