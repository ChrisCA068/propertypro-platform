<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Commission\Actions\MaturePendingCommissionsAction;
use App\Domains\Commission\Enums\CommissionStatus;
use App\Domains\Commission\Models\Commission;
use App\Domains\Commission\Services\CommissionCalculationService;
use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Financial\Services\ConfigurationService;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\Referral\Models\ReferralRelationship;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
});

test('three generation commission engine calculates exact splits strictly for approved agents according to active versioned config', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    // 1. Publish Active Commission Plan: Gen 1 = 5%, Gen 2 = 3%, Gen 3 = 1%, Hold = 14 days
    $configService = app(ConfigurationService::class);
    $config = $configService->updateCommissionConfiguration([
        'name'                   => 'Affiliate Plan V1',
        'generation_1_percent'   => 0.0500,
        'generation_2_percent'   => 0.0300,
        'generation_3_percent'   => 0.0100,
        'max_total_pool_percent' => 0.1500,
        'holding_period_days'    => 14,
        'change_reason'          => 'Affiliate test plan',
    ], $admin);

    // 2. Build 4-Tier Genealogy:
    // Agent A (Gen 3) -> Agent B (Gen 2) -> Agent C (Gen 1) -> Investor D
    $agentA = User::factory()->create(['name' => 'Agent A']);
    $agentA->assignRole('agent');
    AgentProfile::create(['user_id' => $agentA->id, 'agency_name' => 'Agency A', 'agent_status' => AgentStatus::APPROVED]);

    $agentB = User::factory()->create(['name' => 'Agent B', 'referred_by_id' => $agentA->id]);
    $agentB->assignRole('agent');
    AgentProfile::create(['user_id' => $agentB->id, 'agency_name' => 'Agency B', 'agent_status' => AgentStatus::APPROVED]);

    $agentC = User::factory()->create(['name' => 'Agent C', 'referred_by_id' => $agentB->id]);
    $agentC->assignRole('agent');
    AgentProfile::create(['user_id' => $agentC->id, 'agency_name' => 'Agency C', 'agent_status' => AgentStatus::APPROVED]);

    $investorD = User::factory()->create(['name' => 'Investor D', 'referred_by_id' => $agentC->id]);
    $investorD->assignRole('investor');

    // Populate closure table for Investor D
    ReferralRelationship::create(['ancestor_id' => $agentC->id, 'descendant_id' => $investorD->id, 'depth' => 1]);
    ReferralRelationship::create(['ancestor_id' => $agentB->id, 'descendant_id' => $investorD->id, 'depth' => 2]);
    ReferralRelationship::create(['ancestor_id' => $agentA->id, 'descendant_id' => $investorD->id, 'depth' => 3]);

    // 3. Create Property and Allotted Investment of $10,000 USD
    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Horizon Vista',
        'slug'                  => 'horizon-vista',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'USD',
        'price_total'           => 100000.00,
        'price_per_unit'        => 1000.00,
        'min_investment_amount' => 1000.00,
        'location_address'      => '100 Ocean Dr',
        'location_city'         => 'Miami',
        'location_state'        => 'FL',
        'location_country'      => 'USA',
        'description'           => 'Condo.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investorD->id,
        'property_id'      => $property->id,
        'currency'         => 'USD',
        'units_count'      => 10,
        'unit_price'       => 1000.00,
        'total_amount'     => 10000.00,
        'status'           => InvestmentStatus::ALLOTTED,
    ]);

    // 4. Calculate Commissions
    $calcService = app(CommissionCalculationService::class);
    $commissions = $calcService->calculateForInvestment($investment);

    expect($commissions)->toHaveCount(3);

    // Gen 1: Agent C gets 5% of $10,000 = $500
    $commGen1 = $commissions->firstWhere('generation_depth', 1);
    expect($commGen1->beneficiary_id)->toBe($agentC->id)
        ->and((float) $commGen1->commission_amount)->toBe(500.00)
        ->and($commGen1->status)->toBe(CommissionStatus::PENDING_HOLD)
        ->and($commGen1->holding_period_days)->toBe(14)
        ->and($commGen1->commission_configuration_id)->toBe($config->id);

    // Gen 2: Agent B gets 3% of $10,000 = $300
    $commGen2 = $commissions->firstWhere('generation_depth', 2);
    expect($commGen2->beneficiary_id)->toBe($agentB->id)
        ->and((float) $commGen2->commission_amount)->toBe(300.00);

    // Gen 3: Agent A gets 1% of $10,000 = $100
    $commGen3 = $commissions->firstWhere('generation_depth', 3);
    expect($commGen3->beneficiary_id)->toBe($agentA->id)
        ->and((float) $commGen3->commission_amount)->toBe(100.00);
});

test('investor sponsors and unapproved agents do not earn commissions', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    app(ConfigurationService::class)->updateCommissionConfiguration([
        'name'                   => 'Plan',
        'generation_1_percent'   => 0.0500,
        'generation_2_percent'   => 0.0300,
        'generation_3_percent'   => 0.0100,
        'holding_period_days'    => 14,
        'change_reason'          => 'Test',
    ], $admin);

    // Gen 1 Sponsor is an INVESTOR (not an agent)
    $investorSponsor = User::factory()->create();
    $investorSponsor->assignRole('investor');

    // Gen 2 Sponsor is an UNAPPROVED agent (pending review)
    $unapprovedAgent = User::factory()->create();
    $unapprovedAgent->assignRole('agent');
    AgentProfile::create(['user_id' => $unapprovedAgent->id, 'agency_name' => 'Agency', 'agent_status' => AgentStatus::PENDING_REVIEW]);

    $investor = User::factory()->create();
    $investor->assignRole('investor');

    ReferralRelationship::create(['ancestor_id' => $investorSponsor->id, 'descendant_id' => $investor->id, 'depth' => 1]);
    ReferralRelationship::create(['ancestor_id' => $unapprovedAgent->id, 'descendant_id' => $investor->id, 'depth' => 2]);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Villas',
        'slug'                  => 'villas',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'USD',
        'price_total'           => 10000.00,
        'price_per_unit'        => 500.00,
        'min_investment_amount' => 500.00,
        'location_address'      => '1 St',
        'location_city'         => 'LA',
        'location_state'        => 'CA',
        'location_country'      => 'USA',
        'description'           => 'Villas.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'USD',
        'units_count'      => 2,
        'unit_price'       => 500.00,
        'total_amount'     => 1000.00,
        'status'           => InvestmentStatus::ALLOTTED,
    ]);

    $commissions = app(CommissionCalculationService::class)->calculateForInvestment($investment);

    // Zero commissions generated because neither sponsor is an approved agent!
    expect($commissions)->toHaveCount(0);
});

test('mature pending commissions action credits agent wallet in double-entry ledger after holding period expires', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $agent = User::factory()->create();
    $agent->assignRole('agent');
    AgentProfile::create(['user_id' => $agent->id, 'agency_name' => 'Apex Realty', 'agent_status' => AgentStatus::APPROVED]);

    $investor = User::factory()->create();

    $config = CommissionConfiguration::create([
        'uuid'                   => (string) Str::uuid(),
        'version'                => 1,
        'name'                   => 'Plan',
        'generation_1_percent'   => 0.0500,
        'generation_2_percent'   => 0.0300,
        'generation_3_percent'   => 0.0100,
        'max_total_pool_percent' => 0.1500,
        'holding_period_days'    => 14,
        'effective_from'         => now()->subDays(20),
        'is_active'              => true,
        'change_reason'          => 'Initial',
        'created_by_id'          => $admin->id,
    ]);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Flats',
        'slug'                  => 'flats',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'USD',
        'price_total'           => 10000.00,
        'price_per_unit'        => 500.00,
        'min_investment_amount' => 500.00,
        'location_address'      => '2 St',
        'location_city'         => 'NY',
        'location_state'        => 'NY',
        'location_country'      => 'USA',
        'description'           => 'Flats.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'USD',
        'units_count'      => 4,
        'unit_price'       => 500.00,
        'total_amount'     => 2000.00,
        'status'           => InvestmentStatus::ALLOTTED,
    ]);

    // Commission matured: hold_until was 1 hour ago
    $commission = Commission::create([
        'uuid'                        => (string) Str::uuid(),
        'commission_configuration_id' => $config->id,
        'investment_id'               => $investment->id,
        'beneficiary_id'              => $agent->id,
        'investor_id'                 => $investor->id,
        'generation_depth'            => 1,
        'currency'                    => 'USD',
        'commission_rate_percent'     => 0.0500,
        'base_amount'                 => 2000.00,
        'commission_amount'           => 100.00, // $100
        'holding_period_days'         => 14,
        'hold_until'                  => now()->subHour(),
        'status'                      => CommissionStatus::PENDING_HOLD,
    ]);

    $matureAction = app(MaturePendingCommissionsAction::class);
    $processed = $matureAction->execute();

    expect($processed)->toHaveCount(1)
        ->and($commission->fresh()->status)->toBe(CommissionStatus::CREDITED_TO_LEDGER)
        ->and($commission->fresh()->matured_at)->not->toBeNull();

    // Verify Agent USD wallet has $100 available balance in double-entry ledger!
    $ledgerService = app(LedgerService::class);
    $agentWallet = $ledgerService->getOrCreateUserWallet($agent, 'USD');
    expect($agentWallet->getBalance())->toBe(100.00);
});
