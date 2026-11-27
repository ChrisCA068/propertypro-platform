<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Commission\Enums\CommissionStatus;
use App\Domains\Commission\Models\Commission;
use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Models\LedgerAccount;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyEnquiry;
use App\Domains\Referral\Models\ReferralRelationship;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\FinancialConfigurationSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $this->seed(FinancialConfigurationSeeder::class);
});

function createApprovedAgent(array $attributes = []): User {
    $agent = User::factory()->create(array_merge([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
        'referral_code'     => 'AGT-' . strtoupper(Str::random(6)),
    ], $attributes));
    $agent->assignRole('agent');

    AgentProfile::create([
        'user_id'          => $agent->id,
        'agency_name'      => 'Apex Capital Partners',
        'license_number'   => 'BRK-99001',
        'business_address' => '10 Marina Boulevard, Lagos Island',
        'city'             => 'Lagos',
        'state'            => 'Lagos State',
        'country'          => 'Nigeria',
        'agent_status'     => AgentStatus::APPROVED,
        'submitted_at'     => now()->subDays(10),
        'reviewed_at'      => now()->subDays(5),
    ]);

    KycProfile::create([
        'user_id'    => $agent->id,
        'kyc_status' => KycStatus::APPROVED,
        'first_name' => 'Agent',
        'last_name'  => 'Partner',
        'bvn'        => '12345678901',
    ]);

    return $agent;
}

test('approved agent can access agent partner dashboard with dynamic commission config and metrics', function () {
    $agent = createApprovedAgent();

    $response = $this->actingAs($agent)->get(route('agent.dashboard'));

    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Agent/Dashboard')
        ->has('downlineCounts')
        ->has('earningsSummary')
        ->has('recentCommissions')
        ->has('agentProfile')
        ->has('referralCode')
        ->has('commissionConfig')
        ->where('commissionConfig.generation_1_percent', 0.05)
        ->where('commissionConfig.generation_2_percent', 0.03)
        ->where('commissionConfig.generation_3_percent', 0.01)
        ->where('commissionConfig.holding_period_days', 30)
        ->has('assignedLeadsCount')
        ->has('recentLeads')
    );
});

test('unapproved agent is redirected to onboarding status page by agent.approved middleware', function () {
    $unapprovedAgent = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $unapprovedAgent->assignRole('agent');

    AgentProfile::create([
        'user_id'          => $unapprovedAgent->id,
        'agency_name'      => 'Pending Agency Ltd',
        'business_address' => '12 Victoria Island',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'agent_status'     => AgentStatus::PENDING_REVIEW,
        'submitted_at'     => now(),
    ]);

    $response = $this->actingAs($unapprovedAgent)->get(route('agent.dashboard'));

    $response->assertRedirect(route('agent.onboarding'));
});

test('approved agent can access affiliate earnings and genealogy with tenant isolated downlines', function () {
    $agentA = createApprovedAgent(['email' => 'agent.a@propertypro.ng']);
    $agentB = createApprovedAgent(['email' => 'agent.b@propertypro.ng']);

    // Create downline for Agent A (depth 1 and depth 2)
    $downline1A = User::factory()->create(['email' => 'mark.downline@example.com']);
    $downline1A->assignRole('investor');
    ReferralRelationship::create([
        'ancestor_id'   => $agentA->id,
        'descendant_id' => $downline1A->id,
        'depth'         => 1,
        'created_at'    => now()->subDays(4),
    ]);

    $downline2A = User::factory()->create(['email' => 'sarah.subaffiliate@example.com']);
    $downline2A->assignRole('agent');
    ReferralRelationship::create([
        'ancestor_id'   => $agentA->id,
        'descendant_id' => $downline2A->id,
        'depth'         => 2,
        'created_at'    => now()->subDays(2),
    ]);

    // Create downline for Agent B (Agent A should never see this)
    $downlineB = User::factory()->create(['email' => 'secret.investor@agentb.com']);
    ReferralRelationship::create([
        'ancestor_id'   => $agentB->id,
        'descendant_id' => $downlineB->id,
        'depth'         => 1,
        'created_at'    => now()->subDay(),
    ]);

    $response = $this->actingAs($agentA)->get(route('agent.earnings'));

    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Agent/Earnings')
        ->has('downlineCounts')
        ->where('downlineCounts.gen1', 1)
        ->where('downlineCounts.gen2', 1)
        ->where('downlineCounts.gen3', 0)
        ->where('downlineCounts.total', 2)
        ->has('commissionConfig')
        ->has('earningsSummary')
        ->has('commissions')
        ->has('networkMembers.data', 2)
        // Verify email masking for privacy
        ->where('networkMembers.data.0.name', $downline1A->name)
        ->where('networkMembers.data.0.email_masked', fn ($masked) => str_contains($masked, '***') && str_ends_with($masked, '@example.com'))
        ->has('assignedLeads')
    );
});

test('assigned client leads are strictly isolated by assigned_agent_id', function () {
    $agentA = createApprovedAgent();
    $agentB = createApprovedAgent();

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Victoria Island Waterfront',
        'slug'                              => 'vi-waterfront-' . Str::random(4),
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'total_legal_ownership_percent'     => 100.000000,
        'allocated_legal_ownership_percent' => 0.000000,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 200000000.00,
        'price_per_unit'                    => 2000000.00,
        'total_units'                       => 100,
        'available_units'                   => 100,
        'min_investment_amount'             => 2000000.00,
        'location_address'                  => '10 Ozumba Mbadiwe Avenue',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Luxury fractional asset.',
        'created_by_id'                     => $agentA->id,
    ]);

    // Enquiry assigned to Agent A
    $leadA = PropertyEnquiry::create([
        'uuid'              => (string) Str::uuid(),
        'property_id'       => $property->id,
        'assigned_agent_id' => $agentA->id,
        'first_name'        => 'Chidi',
        'last_name'         => 'Okeke',
        'email'             => 'chidi.okeke@example.com',
        'phone'             => '+2348011223344',
        'message'           => 'Interested in acquiring 5 fractional units.',
        'status'            => 'new',
    ]);

    // Enquiry assigned to Agent B
    $leadB = PropertyEnquiry::create([
        'uuid'              => (string) Str::uuid(),
        'property_id'       => $property->id,
        'assigned_agent_id' => $agentB->id,
        'first_name'        => 'Fatima',
        'last_name'         => 'Bello',
        'email'             => 'fatima.bello@example.com',
        'phone'             => '+2348099887766',
        'message'           => 'Corporate syndicate inquiry for 20 units.',
        'status'            => 'contacted',
    ]);

    // Agent A inspects dashboard and earnings
    $dashResponse = $this->actingAs($agentA)->get(route('agent.dashboard'));
    $dashResponse->assertInertia(fn (Assert $page) => $page
        ->where('assignedLeadsCount', 1)
        ->has('recentLeads', 1)
        ->where('recentLeads.0.first_name', 'Chidi')
    );

    $earningsResponse = $this->actingAs($agentA)->get(route('agent.earnings'));
    $earningsResponse->assertInertia(fn (Assert $page) => $page
        ->has('assignedLeads.data', 1)
        ->where('assignedLeads.data.0.first_name', 'Chidi')
        ->where('assignedLeads.data.0.email', 'chidi.okeke@example.com')
    );
});

test('agent onboarding status view renders correction_required and allows resubmission', function () {
    $agent = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $agent->assignRole('agent');

    $profile = AgentProfile::create([
        'user_id'          => $agent->id,
        'agency_name'      => 'Needs Revision Realties',
        'business_address' => '14 Adeola Odeku',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'agent_status'     => AgentStatus::CORRECTION_REQUIRED,
        'admin_feedback'   => 'Please provide valid corporate CAC registration number.',
        'submitted_at'     => now()->subDays(3),
        'reviewed_at'      => now()->subDay(),
    ]);

    $response = $this->actingAs($agent)->get(route('agent.onboarding'));
    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Agent/OnboardingStatus')
        ->where('agentProfile.agent_status', 'correction_required')
        ->where('agentProfile.admin_feedback', 'Please provide valid corporate CAC registration number.')
    );

    // Resubmit correction
    $postResponse = $this->actingAs($agent)->post(route('agent.onboarding.resubmit'), [
        'agency_name'      => 'Needs Revision Realties Ltd',
        'license_number'   => 'RC-9988112',
        'business_address' => '14 Adeola Odeku St, Suite 2B',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
    ]);

    $postResponse->assertRedirect(route('agent.onboarding'));
    expect($profile->fresh()->agent_status)->toBe(AgentStatus::PENDING_REVIEW)
        ->and($profile->fresh()->license_number)->toBe('RC-9988112');
});

test('already approved agent visiting onboarding status is redirected to dashboard', function () {
    $approvedAgent = createApprovedAgent();

    $response = $this->actingAs($approvedAgent)->get(route('agent.onboarding'));

    $response->assertRedirect(route('dashboard'));
});

test('approved accredited agent can access the withdrawal desk', function () {
    $agent = createApprovedAgent();

    $response = $this->actingAs($agent)->get(route('withdrawals.index'));

    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Withdrawals/Index')
        ->has('withdrawals')
        ->has('currencyPolicies')
    );
});

test('unapproved agent is blocked from withdrawal desk by financial access gate', function () {
    $agent = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $agent->assignRole('agent');

    AgentProfile::create([
        'user_id'          => $agent->id,
        'agency_name'      => 'Pending Realties',
        'business_address' => '12 Marina',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'agent_status'     => AgentStatus::PENDING_REVIEW,
        'submitted_at'     => now(),
    ]);

    KycProfile::create([
        'user_id'    => $agent->id,
        'kyc_status' => KycStatus::APPROVED,
        'first_name' => 'Agent',
        'last_name'  => 'Pending',
        'bvn'        => '12345678901',
    ]);

    $response = $this->actingAs($agent)->get(route('withdrawals.index'));

    // Should be 403 Forbidden due to agent not being approved
    $response->assertStatus(403);
});

test('approved agent can access generic /dashboard route and is served Agent/Dashboard', function () {
    $agent = createApprovedAgent();

    $response = $this->actingAs($agent)->get(route('dashboard'));

    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Agent/Dashboard')
        ->has('commissionConfig')
        ->where('commissionConfig.holding_period_days', 30)
    );
});

test('pending-review agent visiting /dashboard cannot access Agent Partner Console and is redirected to onboarding', function () {
    $agent = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $agent->assignRole('agent');

    AgentProfile::create([
        'user_id'          => $agent->id,
        'agency_name'      => 'Pending Realties Ltd',
        'business_address' => '12 Marina',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'agent_status'     => AgentStatus::PENDING_REVIEW,
        'submitted_at'     => now(),
    ]);

    $response = $this->actingAs($agent)->get(route('dashboard'));

    $response->assertRedirect(route('agent.onboarding'));
});

test('correction-required agent visiting /dashboard is redirected to onboarding', function () {
    $agent = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $agent->assignRole('agent');

    AgentProfile::create([
        'user_id'          => $agent->id,
        'agency_name'      => 'Correction Agency',
        'business_address' => '14 Adeola Odeku',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'agent_status'     => AgentStatus::CORRECTION_REQUIRED,
        'admin_feedback'   => 'Please provide valid license details.',
        'submitted_at'     => now(),
    ]);

    $response = $this->actingAs($agent)->get(route('dashboard'));

    $response->assertRedirect(route('agent.onboarding'));
});

test('rejected agent visiting /dashboard is redirected to onboarding', function () {
    $agent = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $agent->assignRole('agent');

    AgentProfile::create([
        'user_id'          => $agent->id,
        'agency_name'      => 'Declined Agency',
        'business_address' => '18 Broad Street',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'agent_status'     => AgentStatus::REJECTED,
        'admin_feedback'   => 'Regulatory due diligence failure.',
        'submitted_at'     => now(),
    ]);

    $response = $this->actingAs($agent)->get(route('dashboard'));

    $response->assertRedirect(route('agent.onboarding'));
});

test('agent without an AgentProfile visiting /dashboard cannot bypass accreditation and is redirected to onboarding', function () {
    $agent = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $agent->assignRole('agent');
    // Deliberately no AgentProfile record

    $response = $this->actingAs($agent)->get(route('dashboard'));

    $response->assertRedirect(route('agent.onboarding'));
});

test('existing investor and administrator dashboard routing remains unaffected on /dashboard', function () {
    // 1. Investor routing
    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investor->assignRole('investor');

    $investorResponse = $this->actingAs($investor)->get(route('dashboard'));
    $investorResponse->assertStatus(200);
    $investorResponse->assertInertia(fn (Assert $page) => $page->component('Investor/Dashboard'));

    // 2. Super Admin routing
    $admin = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $admin->assignRole('super_admin');

    $adminResponse = $this->actingAs($admin)->get(route('dashboard'));
    $adminResponse->assertStatus(200);
    $adminResponse->assertInertia(fn (Assert $page) => $page->component('Admin/Dashboard'));
});

test('missing commission configuration produces null commissionConfig without fabricated holding days', function () {
    $agent = createApprovedAgent();

    // Deactivate all active commission configurations
    CommissionConfiguration::where('is_active', true)->update(['is_active' => false]);

    $response = $this->actingAs($agent)->get(route('agent.dashboard'));

    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Agent/Dashboard')
        ->where('commissionConfig', null)
    );
});


