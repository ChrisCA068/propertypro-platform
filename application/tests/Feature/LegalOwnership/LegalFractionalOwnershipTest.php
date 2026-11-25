<?php

use App\Domains\Financial\Services\LedgerService;
use App\Domains\Investment\Actions\ProcessCapitalGainsExitAction;
use App\Domains\LegalOwnership\Enums\DocumentAccessAction;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipDocumentType;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\LegalOwnership\Enums\OwnershipTransactionType;
use App\Domains\LegalOwnership\Exceptions\OwnershipAllocationExceededException;
use App\Domains\LegalOwnership\Exceptions\OwnershipNotTransferableException;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\LegalOwnership\Exceptions\UnauthorizedDocumentAccessException;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\LegalOwnership\Models\PropertyOwnershipTransaction;
use App\Domains\LegalOwnership\Services\LegalOwnershipService;
use App\Domains\LegalOwnership\Services\PropertyLegalClearanceService;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
});

test('property legal clearance gate prevents fractional sales until counsel sign-off', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = User::factory()->create();

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Lekki Coastal Horizon',
        'slug'                              => 'lekki-coastal-horizon',
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'legal_clearance_status'            => LegalClearanceStatus::PENDING_DUE_DILIGENCE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 100000000.00,
        'price_per_unit'                    => 1000000.00,
        'total_units'                       => 100,
        'available_units'                   => 100,
        'min_investment_amount'             => 1000000.00,
        'location_address'                  => 'Plot 10 Admiralty Way',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Luxury waterfront apartments.',
        'created_by_id'                     => $admin->id,
    ]);

    $ownershipService = app(LegalOwnershipService::class);
    $clearanceService = app(PropertyLegalClearanceService::class);

    // 1. Attempting to allocate on property in pending_due_diligence throws PropertyLegalClearanceException
    expect(fn () => $ownershipService->allocateOwnershipInterest(
        $property,
        $investor,
        10.000000,
        10,
        10000000.00,
        $investor
    ))->toThrow(PropertyLegalClearanceException::class);

    // 2. Legal Counsel Signs Off Due Diligence
    $clearanceService->clearForFractionalSale($property, $admin, [
        'title_document_type'        => 'Certificate of Occupancy (C of O)',
        'title_registration_number'  => '42/42/2024A',
        'issuing_land_registry'      => 'Lagos State Lands Bureau, Alausa',
        'regulatory_framework_notes' => 'Subdivision verified under Lagos State Land Registration Law. Executed Deed of Sublease template approved.',
    ]);

    expect($property->fresh()->legal_clearance_status)->toBe(LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE)
        ->and($property->fresh()->title_registration_number)->toBe('42/42/2024A');

    // 3. Now allocation succeeds
    $record = $ownershipService->allocateOwnershipInterest(
        $property,
        $investor,
        10.000000,
        10,
        10000000.00,
        $investor
    );

    expect($record)->toBeInstanceOf(PropertyOwnershipRecord::class)
        ->and((float) $record->ownership_percentage)->toBe(10.000000)
        ->and($record->status)->toBe(OwnershipStatus::PROPOSED)
        ->and((float) $property->fresh()->allocated_legal_ownership_percent)->toBe(10.000000);
});

test('100 percent allocation ceiling invariant is strictly enforced against cumulative active allocations', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investorA = User::factory()->create();
    $investorB = User::factory()->create();
    $investorC = User::factory()->create();

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Victoria Island Commercial Hub',
        'slug'                              => 'vi-commercial-hub',
        'property_type'                     => PropertyType::COMMERCIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::SPV_SHAREHOLDING,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 200000000.00,
        'price_per_unit'                    => 2000000.00,
        'total_units'                       => 100,
        'available_units'                   => 100,
        'min_investment_amount'             => 2000000.00,
        'location_address'                  => 'Adeola Odeku St',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Prime commercial offices.',
        'created_by_id'                     => $admin->id,
    ]);

    $ownershipService = app(LegalOwnershipService::class);

    // Allocate 60% to Investor A
    $recA = $ownershipService->allocateOwnershipInterest(
        $property,
        $investorA,
        60.000000,
        60,
        120000000.00,
        $investorA
    );
    expect((float) $property->fresh()->allocated_legal_ownership_percent)->toBe(60.000000);

    // Allocate remaining 40% to Investor B -> Reaches 100.000000%
    $recB = $ownershipService->allocateOwnershipInterest(
        $property,
        $investorB,
        40.000000,
        40,
        80000000.00,
        $investorB
    );
    expect((float) $property->fresh()->allocated_legal_ownership_percent)->toBe(100.000000);

    // Attempting to allocate even 0.000001% beyond 100% throws OwnershipAllocationExceededException
    expect(fn () => $ownershipService->allocateOwnershipInterest(
        $property,
        $investorC,
        0.000100,
        1,
        200000.00,
        $investorC
    ))->toThrow(OwnershipAllocationExceededException::class);
});

test('ownership lifecycle transitions from proposed to legally confirmed with document vault and access logging', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = User::factory()->create();
    $stranger = User::factory()->create();

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Eko Atlantic Pearl',
        'slug'                              => 'eko-atlantic-pearl',
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 50000000.00,
        'price_per_unit'                    => 500000.00,
        'total_units'                       => 100,
        'available_units'                   => 100,
        'min_investment_amount'             => 500000.00,
        'location_address'                  => 'Tower 1, Eko Atlantic',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Oceanview fractional apartments.',
        'created_by_id'                     => $admin->id,
    ]);

    $ownershipService = app(LegalOwnershipService::class);

    // 1. Initial State: PROPOSED
    $record = $ownershipService->allocateOwnershipInterest(
        $property,
        $investor,
        25.000000,
        25,
        12500000.00,
        $investor
    );
    expect($record->status)->toBe(OwnershipStatus::PROPOSED);

    // 2. Transition to PENDING_DOCUMENTATION
    $record = $ownershipService->transitionToPendingDocumentation($record, $admin, 'Deed dispatched for execution.');
    expect($record->status)->toBe(OwnershipStatus::PENDING_DOCUMENTATION);

    // 3. Attach Executed Deed to Ownership Document Vault
    $dummyHash = hash('sha256', 'mock-deed-content');
    $document = $ownershipService->attachDocument(
        $record,
        OwnershipDocumentType::DEED_OF_ASSIGNMENT,
        'Deed of Sublease - ' . $record->certificate_number,
        'legal_vault/' . $record->certificate_number . '.pdf',
        $dummyHash,
        'application/pdf',
        1048576,
        $admin,
        true
    );

    expect($document->file_hash_sha256)->toBe($dummyHash)
        ->and($document->is_executed)->toBeTrue();

    // 4. Confirm Legal Ownership
    $record = $ownershipService->confirmLegalOwnership($record, $admin, 'REG-SUBLEASE-2026-991', 'Stamped and perfected.');
    expect($record->status)->toBe(OwnershipStatus::LEGALLY_CONFIRMED)
        ->and($record->legal_registration_reference)->toBe('REG-SUBLEASE-2026-991')
        ->and($record->confirmed_at)->not->toBeNull();

    // 5. Test Access Security: Stranger is denied access
    expect(fn () => $ownershipService->recordDocumentAccess(
        $document,
        $stranger,
        DocumentAccessAction::FILE_DOWNLOAD,
        '192.168.1.1',
        'TestBrowser'
    ))->toThrow(UnauthorizedDocumentAccessException::class);

    // 6. Test Authorized Access: Investor access succeeds and logs immutable audit entry
    $log = $ownershipService->recordDocumentAccess(
        $document,
        $investor,
        DocumentAccessAction::FILE_DOWNLOAD,
        '10.0.0.5',
        'InvestorApp/1.0',
        'Certificate Download'
    );

    expect($log->user_id)->toBe($investor->id)
        ->and($log->access_action)->toBe(DocumentAccessAction::FILE_DOWNLOAD)
        ->and($document->accessLogs()->count())->toBe(1);
});

test('secondary transfer transitions original record to transferred and creates new record with auditable transaction log', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $seller = User::factory()->create(['name' => 'Seller Investor']);
    $buyer = User::factory()->create(['name' => 'Buyer Investor']);

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Maitama Heights Abuja',
        'slug'                              => 'maitama-heights',
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::TRUST_BENEFICIARY,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 80000000.00,
        'price_per_unit'                    => 800000.00,
        'total_units'                       => 100,
        'available_units'                   => 80,
        'min_investment_amount'             => 800000.00,
        'location_address'                  => 'Gana Street',
        'location_city'                     => 'Abuja',
        'location_state'                    => 'FCT',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Abuja prime residential units.',
        'created_by_id'                     => $admin->id,
    ]);

    $ownershipService = app(LegalOwnershipService::class);

    // Initial allocation to Seller: 20%
    $sellerRecord = $ownershipService->allocateOwnershipInterest(
        $property,
        $seller,
        20.000000,
        20,
        16000000.00,
        $seller
    );

    // Unconfirmed records cannot be transferred
    expect(fn () => $ownershipService->transferOwnership(
        $sellerRecord,
        $buyer,
        20.000000,
        18000000.00,
        'NGN',
        $admin,
        'Secondary market sale'
    ))->toThrow(OwnershipNotTransferableException::class);

    // Legally confirm Seller's ownership
    $sellerRecord = $ownershipService->confirmLegalOwnership($sellerRecord, $admin, 'TRUST-BEN-0044');

    // Transfer 20% from Seller to Buyer
    $buyerRecord = $ownershipService->transferOwnership(
        $sellerRecord,
        $buyer,
        20.000000,
        18000000.00,
        'NGN',
        $admin,
        'Private assignment of beneficial interest to Buyer.'
    );

    expect($buyerRecord->status)->toBe(OwnershipStatus::LEGALLY_CONFIRMED)
        ->and((float) $buyerRecord->ownership_percentage)->toBe(20.000000)
        ->and($buyerRecord->user_id)->toBe($buyer->id);

    // Verify Seller record is transferred (not deleted!)
    $sellerRecord = $sellerRecord->fresh();
    expect($sellerRecord->status)->toBe(OwnershipStatus::TRANSFERRED)
        ->and($sellerRecord->transferred_to_record_id)->toBe($buyerRecord->id)
        ->and($sellerRecord->terminated_at)->not->toBeNull();

    // Verify Auditable Transaction record
    $tx = PropertyOwnershipTransaction::where('to_ownership_record_id', $buyerRecord->id)->first();
    expect($tx)->not->toBeNull()
        ->and($tx->transaction_type)->toBe(OwnershipTransactionType::SECONDARY_TRANSFER)
        ->and($tx->from_user_id)->toBe($seller->id)
        ->and($tx->to_user_id)->toBe($buyer->id)
        ->and((float) $tx->consideration_amount)->toBe(18000000.00);
});

test('property exit liquidation distributes net proceeds using legal ownership register with separated percentage expenses and taxes', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investorA = User::factory()->create(['name' => 'Investor Ada']);
    $investorB = User::factory()->create(['name' => 'Investor Babatunde']);

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Ikoyi Executive Suites',
        'slug'                              => 'ikoyi-executive-suites',
        'property_type'                     => PropertyType::COMMERCIAL,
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
        'location_address'                  => 'Bourdillon Road',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Commercial suites.',
        'created_by_id'                     => $admin->id,
    ]);

    $ownershipService = app(LegalOwnershipService::class);

    // Investor A holds 70% legally confirmed interest (Acquisition: 70,000,000 NGN)
    $recA = $ownershipService->allocateOwnershipInterest($property, $investorA, 70.000000, 70, 70000000.00, $admin);
    $recA = $ownershipService->confirmLegalOwnership($recA, $admin, 'REG-IKOYI-070');

    // Investor B holds 30% legally confirmed interest (Acquisition: 30,000,000 NGN)
    $recB = $ownershipService->allocateOwnershipInterest($property, $investorB, 30.000000, 30, 30000000.00, $admin);
    $recB = $ownershipService->confirmLegalOwnership($recB, $admin, 'REG-IKOYI-030');

    // Exit Event:
    // Current Valuation V_exit: 150,000,000 NGN
    // Acquisition Cost C_acq:   100,000,000 NGN
    // Gross Gain G:              50,000,000 NGN
    // Percentage Expenses E:     5% Brokerage (7,500,000) + 2% Legal (3,000,000) = 10,500,000 NGN
    // Statutory Taxes T:         10% Capital Gains Tax on Gain = 5,000,000 NGN
    // Net Distributable P_net:  150,000,000 - 10,500,000 - 5,000,000 = 134,500,000 NGN
    //
    // Investor A (70%):
    // Share of Gross Valuation: 105,000,000 NGN
    // Share of Expenses:          7,350,000 NGN
    // Share of Taxes:             3,500,000 NGN
    // Net Proceeds Payable:      94,150,000 NGN
    //
    // Investor B (30%):
    // Share of Gross Valuation:  45,000,000 NGN
    // Share of Expenses:          3,150,000 NGN
    // Share of Taxes:             1,500,000 NGN
    // Net Proceeds Payable:      40,350,000 NGN
    $exitAction = app(ProcessCapitalGainsExitAction::class);
    $exit = $exitAction->execute($property, [
        'exit_date'         => '2026-11-25',
        'current_valuation' => 150000000.00,
        'expense_lines'     => [
            ['category_name' => 'Brokerage & Commission', 'percentage_rate' => 0.0500],
            ['category_name' => 'Legal Conveyancing & Perfecting Fees', 'percentage_rate' => 0.0200],
        ],
        'tax_lines'         => [
            ['tax_name' => 'Capital Gains Tax (10%)', 'tax_rate_percent' => 0.1000, 'taxable_base_amount' => 50000000.00, 'tax_amount' => 5000000.00],
        ],
        'tax_rule_reference'=> 'Nigerian Capital Gains Tax Act (CGTA) Section 2',
        'notes'             => 'Institutional portfolio sale.',
    ], $admin);

    expect((float) $exit->current_valuation)->toBe(150000000.00)
        ->and((float) $exit->gross_gain_or_loss)->toBe(50000000.00)
        ->and((float) $exit->total_exit_expenses)->toBe(10500000.00)
        ->and((float) $exit->total_taxes)->toBe(5000000.00)
        ->and((float) $exit->net_distributable_proceeds)->toBe(134500000.00);

    // Verify Expense Lines and Tax Lines created
    expect($exit->expenseLines()->count())->toBe(2)
        ->and($exit->taxLines()->count())->toBe(1);

    // Verify Settlement A
    $settlementA = $exit->settlements()->where('user_id', $investorA->id)->first();
    expect($settlementA)->not->toBeNull()
        ->and((float) $settlementA->ownership_percentage)->toBe(70.000000)
        ->and((float) $settlementA->allocated_gross_valuation)->toBe(105000000.00)
        ->and((float) $settlementA->allocated_expenses)->toBe(7350000.00)
        ->and((float) $settlementA->allocated_taxes)->toBe(3500000.00)
        ->and((float) $settlementA->net_proceeds_payable)->toBe(94150000.00);

    // Verify Settlement B
    $settlementB = $exit->settlements()->where('user_id', $investorB->id)->first();
    expect($settlementB)->not->toBeNull()
        ->and((float) $settlementB->ownership_percentage)->toBe(30.000000)
        ->and((float) $settlementB->allocated_gross_valuation)->toBe(45000000.00)
        ->and((float) $settlementB->allocated_expenses)->toBe(3150000.00)
        ->and((float) $settlementB->allocated_taxes)->toBe(1500000.00)
        ->and((float) $settlementB->net_proceeds_payable)->toBe(40350000.00);

    // Verify sum of net proceeds equals total net proceeds exactly (no double-counting)
    expect((float) $settlementA->net_proceeds_payable + (float) $settlementB->net_proceeds_payable)
        ->toBe((float) $exit->net_distributable_proceeds);

    // Verify Ownership Records transitioned to TERMINATED (preserving historical title records)
    expect($recA->fresh()->status)->toBe(OwnershipStatus::TERMINATED)
        ->and($recB->fresh()->status)->toBe(OwnershipStatus::TERMINATED);

    // Verify User Wallets Credited in Double-Entry Ledger
    $ledgerService = app(LedgerService::class);
    $walletA = $ledgerService->getOrCreateUserWallet($investorA, 'NGN');
    $walletB = $ledgerService->getOrCreateUserWallet($investorB, 'NGN');

    expect($walletA->getBalance())->toBe(94150000.00)
        ->and($walletB->getBalance())->toBe(40350000.00);
});
