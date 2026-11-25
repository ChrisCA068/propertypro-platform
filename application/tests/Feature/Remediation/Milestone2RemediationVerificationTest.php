<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Commission\Enums\CommissionStatus;
use App\Domains\Commission\Models\Commission;
use App\Domains\Commission\Services\CommissionCalculationService;
use App\Domains\Financial\Exceptions\CommissionPoolExceededException;
use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Financial\Models\WithdrawalConfiguration;
use App\Domains\Financial\Services\ConfigurationService;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Investment\Actions\ProcessCapitalGainsExitAction;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Exceptions\UnperfectedOwnershipExitException;
use App\Domains\Investment\Models\Investment;
use App\Domains\Investment\Models\InvestmentExitSettlement;
use App\Domains\KYC\Enums\KycDocumentType;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycDocument;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipDocumentType;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\LegalOwnership\Models\OwnershipDocument;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\LegalOwnership\Services\LegalOwnershipService;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Exceptions\InvalidPaymentWebhookException;
use App\Domains\Payment\Models\Payment;
use App\Domains\Payment\Services\PaystackGatewayService;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\Referral\Models\ReferralRelationship;
use App\Domains\Withdrawal\Enums\PayoutMethod;
use App\Domains\Withdrawal\Enums\WithdrawalStatus;
use App\Domains\Withdrawal\Models\WithdrawalRequest;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

test('paystack webhook rejects underpayment and amount mismatch throwing InvalidPaymentWebhookException', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = User::factory()->create();

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Victoria Garden Tower',
        'slug'                  => 'victoria-garden-tower',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'           => 10000000.00,
        'price_per_unit'        => 100000.00,
        'total_units'           => 100,
        'available_units'       => 90,
        'min_investment_amount' => 100000.00,
        'location_address'      => 'Victoria Island',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'High-yield residential.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 1,
        'unit_price'       => 100000.00,
        'total_amount'     => 100000.00, // Expected: 100,000 NGN = 10,000,000 kobo
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);

    $paystackService = app(PaystackGatewayService::class);
    $payment = $paystackService->initializePayment($investment, $investor, 'https://example.com/callback');

    // Simulate underpayment payload: 50,000 kobo (500 NGN) instead of 10,000,000 kobo
    $underpaidPayload = [
        'event' => 'charge.success',
        'data'  => [
            'reference' => $payment->paystack_reference,
            'amount'    => 50000, // Tampered underpayment
            'currency'  => 'NGN',
            'channel'   => 'card',
            'status'    => 'success',
        ],
    ];

    expect(fn () => $paystackService->handleWebhook($underpaidPayload))
        ->toThrow(InvalidPaymentWebhookException::class);

    // Verify payment was marked as FAILED and investment remains PENDING_PAYMENT
    expect($payment->fresh()->status)->toBe(PaymentStatus::FAILED)
        ->and($investment->fresh()->status)->toBe(InvestmentStatus::PENDING_PAYMENT);

    // Verify no ledger entries were created
    $this->assertDatabaseMissing('ledger_journal_entries', [
        'reference_type' => Investment::class,
        'reference_id'   => $investment->id,
    ]);
});

test('paystack webhook rejects currency mismatch', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = User::factory()->create();

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Ikoyi Heights',
        'slug'                  => 'ikoyi-heights',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'           => 5000000.00,
        'price_per_unit'        => 50000.00,
        'total_units'           => 100,
        'available_units'       => 90,
        'min_investment_amount' => 50000.00,
        'location_address'      => 'Ikoyi',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Ikoyi residences.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 1,
        'unit_price'       => 50000.00,
        'total_amount'     => 50000.00,
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);

    $paystackService = app(PaystackGatewayService::class);
    $payment = $paystackService->initializePayment($investment, $investor, 'https://example.com/callback');

    // Simulate currency mismatch payload (sent USD instead of NGN)
    $currencyMismatchPayload = [
        'event' => 'charge.success',
        'data'  => [
            'reference' => $payment->paystack_reference,
            'amount'    => 5000000,
            'currency'  => 'USD', // Mismatch!
            'channel'   => 'card',
            'status'    => 'success',
        ],
    ];

    expect(fn () => $paystackService->handleWebhook($currencyMismatchPayload))
        ->toThrow(InvalidPaymentWebhookException::class);

    expect($payment->fresh()->status)->toBe(PaymentStatus::FAILED);
});

test('paystack gateway server-to-server verification handles valid and invalid responses', function () {
    config(['services.paystack.secret_key' => 'sk_test_mock_secret_key_12345']);
    $paystackService = app(PaystackGatewayService::class);

    // Mock successful S2S response
    Http::fake([
        'https://api.paystack.co/transaction/verify/ref_valid' => Http::response([
            'status'  => true,
            'message' => 'Verification successful',
            'data'    => [
                'status'    => 'success',
                'reference' => 'ref_valid',
                'amount'    => 5000000,
                'currency'  => 'NGN',
            ],
        ], 200),
        'https://api.paystack.co/transaction/verify/ref_failed' => Http::response([
            'status'  => false,
            'message' => 'Transaction reference not found',
        ], 404),
    ]);

    $validData = $paystackService->verifyTransactionWithPaystack('ref_valid');
    expect($validData['status'])->toBeTrue()
        ->and($validData['data']['status'])->toBe('success')
        ->and($validData['data']['amount'])->toBe(5000000);

    expect(fn () => $paystackService->verifyTransactionWithPaystack('ref_failed'))
        ->toThrow(InvalidPaymentWebhookException::class);
});

test('commission calculation is strictly idempotent and prevents duplicates on replay', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $configService = app(ConfigurationService::class);
    $config = $configService->updateCommissionConfiguration([
        'name'                   => 'Remediation Plan V1',
        'generation_1_percent'   => 0.0500,
        'generation_2_percent'   => 0.0300,
        'generation_3_percent'   => 0.0100,
        'max_total_pool_percent' => 0.1500,
        'holding_period_days'    => 14,
        'change_reason'          => 'Test idempotency',
    ], $admin);

    // Build 3-tier approved agent genealogy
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

    ReferralRelationship::create(['ancestor_id' => $agentC->id, 'descendant_id' => $investorD->id, 'depth' => 1]);
    ReferralRelationship::create(['ancestor_id' => $agentB->id, 'descendant_id' => $investorD->id, 'depth' => 2]);
    ReferralRelationship::create(['ancestor_id' => $agentA->id, 'descendant_id' => $investorD->id, 'depth' => 3]);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Grand Palm Estates',
        'slug'                  => 'grand-palm-estates',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'           => 10000000.00,
        'price_per_unit'        => 100000.00,
        'total_units'           => 100,
        'available_units'       => 90,
        'min_investment_amount' => 100000.00,
        'location_address'      => 'Epe Expressway',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Grand palm living.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investorD->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 10,
        'unit_price'       => 100000.00,
        'total_amount'     => 1000000.00,
        'status'           => InvestmentStatus::ALLOTTED,
        'allotted_at'      => now(),
    ]);

    $commissionService = app(CommissionCalculationService::class);

    // First execution: creates 3 commission records
    $firstPass = $commissionService->calculateForInvestment($investment);
    expect($firstPass)->toHaveCount(3);
    expect(Commission::where('investment_id', $investment->id)->count())->toBe(3);

    // Second execution (replay / re-dispatch): must return existing records and create 0 new rows
    $secondPass = $commissionService->calculateForInvestment($investment);
    expect($secondPass)->toHaveCount(3);
    expect(Commission::where('investment_id', $investment->id)->count())->toBe(3);

    // Direct insertion violating unique constraint must throw QueryException
    expect(function () use ($investment, $agentC) {
        Commission::create([
            'uuid'                        => (string) Str::uuid(),
            'commission_configuration_id' => 1,
            'investment_id'               => $investment->id,
            'beneficiary_id'              => $agentC->id,
            'investor_id'                 => $investment->user_id,
            'generation_depth'            => 1,
            'commission_percentage'       => 0.05,
            'qualifying_amount'           => 1000000.00,
            'commission_amount'           => 50000.00,
            'currency'                    => 'NGN',
            'status'                      => CommissionStatus::PENDING_HOLD,
            'release_due_at'              => now()->addDays(14),
        ]);
    })->toThrow(QueryException::class);
});

test('commission calculation halts if pool ceiling is exceeded', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    // Create an invalid configuration directly where sum of generations exceeds pool
    CommissionConfiguration::where('is_active', true)->update(['is_active' => false]);
    CommissionConfiguration::create([
        'uuid'                   => (string) Str::uuid(),
        'version'                => 99,
        'name'                   => 'Exceeded Pool Plan',
        'generation_1_percent'   => 0.1000, // 10%
        'generation_2_percent'   => 0.0500, // 5%
        'generation_3_percent'   => 0.0500, // 5% => Total = 20%
        'max_total_pool_percent' => 0.1500, // Ceiling = 15% (Exceeded!)
        'holding_period_days'    => 14,
        'effective_from'         => now()->subDay(),
        'is_active'              => true,
        'change_reason'          => 'Test pool breach',
        'created_by_id'          => $admin->id,
    ]);

    $investor = User::factory()->create();
    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Ceiling Breach Property',
        'slug'                  => 'ceiling-breach-property',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'           => 10000000.00,
        'price_per_unit'        => 100000.00,
        'total_units'           => 100,
        'available_units'       => 90,
        'min_investment_amount' => 100000.00,
        'location_address'      => 'Lagos',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Test.',
        'created_by_id'         => $admin->id,
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 1,
        'unit_price'       => 100000.00,
        'total_amount'     => 100000.00,
        'status'           => InvestmentStatus::ALLOTTED,
        'allotted_at'      => now(),
    ]);

    $commissionService = app(CommissionCalculationService::class);
    expect(fn () => $commissionService->calculateForInvestment($investment))
        ->toThrow(CommissionPoolExceededException::class);
});

test('capital gains exit liquidation halts when unperfected ownership records exist', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investorA = User::factory()->create();
    $investorB = User::factory()->create();

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Unperfected Exit Property',
        'slug'                              => 'unperfected-exit-property',
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 100000000.00,
        'price_per_unit'                    => 1000000.00,
        'total_units'                       => 100,
        'available_units'                   => 0,
        'min_investment_amount'             => 1000000.00,
        'location_address'                  => 'Lekki Phase 1',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Unperfected exit test.',
        'created_by_id'                     => $admin->id,
    ]);

    $ownershipService = app(LegalOwnershipService::class);

    // Investor A: Legally Confirmed (50%)
    $recA = $ownershipService->allocateOwnershipInterest($property, $investorA, 50.000000, 50, 50000000.00, $admin);
    $recA = $ownershipService->confirmLegalOwnership($recA, $admin, 'CERT-PERFECTED-001');

    // Investor B: Proposed / Unconfirmed (50%)
    $recB = $ownershipService->allocateOwnershipInterest($property, $investorB, 50.000000, 50, 50000000.00, $admin);
    // Note: NOT confirmed! Remains PROPOSED

    $exitAction = app(ProcessCapitalGainsExitAction::class);

    // Liquidation must fail with UnperfectedOwnershipExitException
    expect(fn () => $exitAction->execute($property, [
        'exit_date'         => '2026-11-25',
        'current_valuation' => 120000000.00,
        'expense_lines'     => [],
        'tax_lines'         => [],
        'notes'             => 'Test unperfected halt',
    ], $admin))->toThrow(UnperfectedOwnershipExitException::class);

    // Verify no exit was created
    expect(InvestmentExitSettlement::count())->toBe(0);
});

test('capital gains exit computes exact return of capital and investor net gain or loss', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investorA = User::factory()->create();
    $investorB = User::factory()->create();

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Gain Loss Settlement Towers',
        'slug'                              => 'gain-loss-settlement-towers',
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 100000000.00,
        'price_per_unit'                    => 1000000.00,
        'total_units'                       => 100,
        'available_units'                   => 0,
        'min_investment_amount'             => 1000000.00,
        'location_address'                  => 'Banana Island',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Settlement test.',
        'created_by_id'                     => $admin->id,
    ]);

    $ownershipService = app(LegalOwnershipService::class);

    // Investor A: 60% confirmed (Acquisition cost: 60,000,000 NGN)
    $recA = $ownershipService->allocateOwnershipInterest($property, $investorA, 60.000000, 60, 60000000.00, $admin);
    $recA = $ownershipService->confirmLegalOwnership($recA, $admin, 'CERT-GL-060');

    // Investor B: 40% confirmed (Acquisition cost: 40,000,000 NGN)
    $recB = $ownershipService->allocateOwnershipInterest($property, $investorB, 40.000000, 40, 40000000.00, $admin);
    $recB = $ownershipService->confirmLegalOwnership($recB, $admin, 'CERT-GL-040');

    // Exit scenario with Gain:
    // Valuation: 120,000,000 NGN
    // Expenses: 5% (6,000,000 NGN)
    // Taxes: 5% (6,000,000 NGN)
    // Net Distributable: 108,000,000 NGN
    // Investor A (60%):
    // Net Payable: 108,000,000 * 60% = 64,800,000 NGN
    // Cost basis: 60,000,000 NGN
    // return_of_capital: min(64,800,000, 60,000,000) = 60,000,000 NGN
    // investor_net_gain_or_loss: 64,800,000 - 60,000,000 = +4,800,000 NGN
    //
    // Investor B (40%):
    // Net Payable: 108,000,000 * 40% = 43,200,000 NGN
    // Cost basis: 40,000,000 NGN
    // return_of_capital: min(43,200,000, 40,000,000) = 40,000,000 NGN
    // investor_net_gain_or_loss: 43,200,000 - 40,000,000 = +3,200,000 NGN
    $exitAction = app(ProcessCapitalGainsExitAction::class);
    $exit = $exitAction->execute($property, [
        'exit_date'         => '2026-11-25',
        'current_valuation' => 120000000.00,
        'expense_lines'     => [
            ['category_name' => 'Brokerage', 'percentage_rate' => 0.0500],
        ],
        'tax_lines'         => [
            ['tax_name' => 'Exit Tax', 'tax_rate_percent' => 0.0500, 'taxable_base_amount' => 120000000.00, 'tax_amount' => 6000000.00],
        ],
        'notes'             => 'Gain exit verification',
    ], $admin);

    $settlementA = $exit->settlements()->where('user_id', $investorA->id)->first();
    expect((float) $settlementA->net_proceeds_payable)->toBe(64800000.00)
        ->and((float) $settlementA->return_of_capital)->toBe(60000000.00)
        ->and((float) $settlementA->investor_net_gain_or_loss)->toBe(4800000.00);

    $settlementB = $exit->settlements()->where('user_id', $investorB->id)->first();
    expect((float) $settlementB->net_proceeds_payable)->toBe(43200000.00)
        ->and((float) $settlementB->return_of_capital)->toBe(40000000.00)
        ->and((float) $settlementB->investor_net_gain_or_loss)->toBe(3200000.00);
});

test('withdrawal request model hides payout_details_encrypted from array and json serialization', function () {
    $investor = User::factory()->create();

    $withdrawal = new WithdrawalRequest([
        'uuid'                     => (string) Str::uuid(),
        'user_id'                  => $investor->id,
        'currency'                 => 'NGN',
        'requested_amount'         => 50000.00,
        'flat_fee'                 => 500.00,
        'percentage_fee_rate'      => 0.0100,
        'fee_amount'               => 1000.00,
        'net_payout_amount'        => 49000.00,
        'payout_method'            => PayoutMethod::BANK_WIRE,
        'payout_details_encrypted' => json_encode([
            'bank_name'      => 'Guaranty Trust Bank',
            'account_number' => '0123456789',
            'account_name'   => 'John Doe Confidential',
        ]),
        'status'                   => WithdrawalStatus::PENDING_REVIEW,
    ]);

    $array = $withdrawal->toArray();
    $json = json_encode($withdrawal);

    // Assert key is NOT present in array or json serialization
    expect(array_key_exists('payout_details_encrypted', $array))->toBeFalse()
        ->and(str_contains($json, 'payout_details_encrypted'))->toBeFalse()
        ->and(str_contains($json, '0123456789'))->toBeFalse()
        ->and(str_contains($json, 'John Doe Confidential'))->toBeFalse();
});

test('unauthorized user cannot download ownership document and receives HTTP 403', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $investorA = User::factory()->create(['account_status' => \App\Domains\Auth\Enums\AccountStatus::ACTIVE]);
    $investorA->assignRole('investor');
    $investorA->markEmailAsVerified();

    $investorB = User::factory()->create(['account_status' => \App\Domains\Auth\Enums\AccountStatus::ACTIVE]);
    $investorB->assignRole('investor');
    $investorB->markEmailAsVerified();

    // Create approved KYC profile for both to satisfy financial.access gate
    KycProfile::create([
        'user_id'            => $investorA->id,
        'kyc_status'         => KycStatus::APPROVED,
        'verification_level' => 2,
    ]);
    KycProfile::create([
        'user_id'            => $investorB->id,
        'kyc_status'         => KycStatus::APPROVED,
        'verification_level' => 2,
    ]);

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Authorized Vault Property',
        'slug'                              => 'authorized-vault-property',
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 10000000.00,
        'price_per_unit'                    => 100000.00,
        'total_units'                       => 100,
        'available_units'                   => 90,
        'min_investment_amount'             => 100000.00,
        'location_address'                  => 'Ikoyi',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Test.',
        'created_by_id'                     => $admin->id,
    ]);

    $ownershipService = app(LegalOwnershipService::class);
    $recA = $ownershipService->allocateOwnershipInterest($property, $investorA, 10.000000, 10, 1000000.00, $admin);

    $document = OwnershipDocument::create([
        'uuid'                => (string) Str::uuid(),
        'ownership_record_id' => $recA->id,
        'document_type'       => OwnershipDocumentType::SPV_SHARE_CERTIFICATE,
        'title'               => 'Certificate of Fractional Ownership #A-10',
        'file_disk'           => 'local',
        'file_path'           => 'ownership_vault/certs/test_a.pdf',
        'mime_type'           => 'application/pdf',
        'file_size_bytes'     => 1024,
        'file_hash_sha256'    => hash('sha256', 'mock content'),
        'is_executed'         => true,
        'uploaded_by_id'      => $admin->id,
    ]);

    // Unauthorized investor B attempts to download Investor A's document
    $responseUnauthorized = $this->actingAs($investorB)
        ->get(route('investor.ownership.document.download', $document->uuid));

    // Must be HTTP 403 Forbidden
    $responseUnauthorized->assertStatus(403);

    // Authorized investor A can download
    $responseAuthorized = $this->actingAs($investorA)
        ->get(route('investor.ownership.document.download', $document->uuid));

    $responseAuthorized->assertStatus(200);
});

test('payment and kyc document models hide sensitive payloads and raw file paths from serialization', function () {
    $payment = new Payment([
        'uuid'                      => (string) Str::uuid(),
        'paystack_reference'        => 'ref_123',
        'paystack_response_payload' => ['auth_code' => 'AUTH_SECRET_XYZ', 'card_last4' => '4242'],
        'receipt_file_path'         => 'private_receipts/secret_path.pdf',
        'status'                    => PaymentStatus::VERIFIED,
    ]);

    $paymentArray = $payment->toArray();
    $paymentJson = json_encode($payment);

    expect(array_key_exists('paystack_response_payload', $paymentArray))->toBeFalse()
        ->and(array_key_exists('receipt_file_path', $paymentArray))->toBeFalse()
        ->and(str_contains($paymentJson, 'AUTH_SECRET_XYZ'))->toBeFalse()
        ->and(str_contains($paymentJson, 'secret_path.pdf'))->toBeFalse();

    $kycDoc = new KycDocument([
        'document_type'             => KycDocumentType::PASSPORT,
        'document_number_encrypted' => 'A987654321',
        'file_path'                 => 'private_kyc/vault/passport.jpg',
    ]);

    $kycArray = $kycDoc->toArray();
    $kycJson = json_encode($kycDoc);

    expect(array_key_exists('document_number_encrypted', $kycArray))->toBeFalse()
        ->and(array_key_exists('file_path', $kycArray))->toBeFalse()
        ->and(str_contains($kycJson, 'A987654321'))->toBeFalse()
        ->and(str_contains($kycJson, 'vault/passport.jpg'))->toBeFalse();
});
