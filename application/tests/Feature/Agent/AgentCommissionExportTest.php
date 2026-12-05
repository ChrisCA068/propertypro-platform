<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Commission\Enums\CommissionStatus;
use App\Domains\Commission\Models\Commission;
use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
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

test('approved agent can export own commissions as formula-safe csv and non-agents are forbidden', function () {
    $agent = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $agent->assignRole('agent');

    AgentProfile::create([
        'user_id'             => $agent->id,
        'agent_status'        => AgentStatus::APPROVED,
        'agency_name'         => 'Ikoyi Partners',
        'license_number'      => 'LIC-2026-001',
        'years_of_experience' => 5,
    ]);

    $investor = User::factory()->create([
        'name'              => '=CMD() Investor',
        'first_name'        => '=CMD()',
        'last_name'         => 'Investor',
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investor->assignRole('investor');

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Victoria Island Suites',
        'slug'                              => 'victoria-island-suites',
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'total_legal_ownership_percent'     => 100.000000,
        'allocated_legal_ownership_percent' => 0.000000,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 50000000.00,
        'price_per_unit'                    => 1000000.00,
        'total_units'                       => 50,
        'available_units'                   => 48,
        'min_investment_amount'             => 1000000.00,
        'location_address'                  => 'VI',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Prime suites.',
        'created_by_id'                     => $agent->id,
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 2,
        'unit_price'       => 1000000.00,
        'total_amount'     => 2000000.00,
        'status'           => InvestmentStatus::ALLOTTED,
        'allotted_at'      => now(),
    ]);

    $commConfig = CommissionConfiguration::create([
        'name'                   => 'Standard Commission',
        'version'                => 1,
        'generation_1_percent'   => 0.0500,
        'generation_2_percent'   => 0.0200,
        'generation_3_percent'   => 0.0100,
        'max_total_pool_percent' => 0.1000,
        'holding_period_days'    => 14,
        'effective_from'         => now(),
        'change_reason'          => 'Initial test config',
        'created_by_id'          => $agent->id,
        'is_active'              => true,
    ]);

    Commission::create([
        'uuid'                        => (string) Str::uuid(),
        'commission_configuration_id' => $commConfig->id,
        'beneficiary_id'              => $agent->id,
        'investor_id'                 => $investor->id,
        'investment_id'               => $investment->id,
        'generation_depth'            => 1,
        'commission_rate_percent'     => 5.0000,
        'base_amount'                 => 2000000.00,
        'commission_amount'           => 100000.00,
        'holding_period_days'         => 14,
        'hold_until'                  => now()->addDays(14),
        'currency'                    => 'NGN',
        'status'                      => CommissionStatus::CREDITED_TO_LEDGER,
        'credited_at'                 => now(),
    ]);

    // Non-agent cannot access agent commission export
    $this->actingAs($investor)->get(route('agent.earnings.export'))->assertStatus(403);

    // Approved agent receives formula-safe CSV
    $response = $this->actingAs($agent)->get(route('agent.earnings.export'));
    $response->assertStatus(200);
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->streamedContent())->toContain("'=CMD() Investor")
        ->and($response->streamedContent())->toContain('100000.00')
        ->and($response->streamedContent())->toContain('Victoria Island Suites');
});
