<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Models\LedgerJournalEntry;
use App\Domains\Financial\Models\LedgerPosting;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\RentalYield\Actions\ApproveAndExecuteRentalDistributionAction;
use App\Domains\RentalYield\Actions\CalculateRentalDistributionAction;
use App\Domains\RentalYield\Enums\RentalDistributionStatus;
use App\Domains\RentalYield\Enums\RentalSettlementStatus;
use App\Domains\RentalYield\Exceptions\InvalidRentalDistributionException;
use App\Domains\RentalYield\Models\PropertyRentalDistribution;
use App\Domains\RentalYield\Models\PropertyRentalSettlement;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

function createKycVerifiedInvestor(string $name, string $email): User {
    $parts = explode(' ', $name, 2);
    $firstName = $parts[0];
    $lastName = $parts[1] ?? 'Investor';

    $user = User::factory()->create([
        'name'              => $name,
        'first_name'        => $firstName,
        'last_name'         => $lastName,
        'email'             => $email,
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    KycProfile::create([
        'user_id'    => $user->id,
        'kyc_status' => KycStatus::APPROVED,
        'first_name' => $firstName,
        'last_name'  => $lastName,
        'bvn'        => '12345678901',
    ]);
    return $user;
}

test('super admin can stage and calculate periodic rental dividend distributions with exact NOI and 10% WHT', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $investorA = createKycVerifiedInvestor('Aliko Dangote', 'aliko@example.com');
    $investorB = createKycVerifiedInvestor('Femi Otedola', 'femi@example.com');

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Commercial Plaza Victoria Island',
        'slug'                              => 'comm-plaza-vi',
        'property_type'                     => PropertyType::COMMERCIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'status'                            => PropertyStatus::ACTIVE,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'                          => 'NGN',
        'price_total'                       => 200000000.00,
        'total_units'                       => 100,
        'available_units'                   => 0,
        'min_investment_amount'             => 2000000.00,
        'total_legal_ownership_percent'     => 100.000000,
        'allocated_legal_ownership_percent' => 100.000000,
        'location_address'                  => 'Adeola Odeku St',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Tenanted commercial office tower.',
        'created_by_id'                     => $admin->id,
    ]);

    // Investor A owns 60% confirmed
    PropertyOwnershipRecord::create([
        'uuid'                 => (string) Str::uuid(),
        'certificate_number'   => 'CERT-VI-001',
        'property_id'          => $property->id,
        'user_id'              => $investorA->id,
        'ownership_percentage' => 60.000000,
        'units_count'          => 60,
        'acquisition_value'    => 120000000.00,
        'acquisition_date'     => now()->subMonths(6),
        'status'               => OwnershipStatus::LEGALLY_CONFIRMED,
        'legal_instrument_type'=> 'Deed of Sublease',
        'confirmed_at'         => now()->subMonths(6),
    ]);

    // Investor B owns 40% confirmed
    PropertyOwnershipRecord::create([
        'uuid'                 => (string) Str::uuid(),
        'certificate_number'   => 'CERT-VI-002',
        'property_id'          => $property->id,
        'user_id'              => $investorB->id,
        'ownership_percentage' => 40.000000,
        'units_count'          => 40,
        'acquisition_value'    => 80000000.00,
        'acquisition_date'     => now()->subMonths(6),
        'status'               => OwnershipStatus::LEGALLY_CONFIRMED,
        'legal_instrument_type'=> 'Deed of Sublease',
        'confirmed_at'         => now()->subMonths(6),
    ]);

    $calculateAction = app(CalculateRentalDistributionAction::class);

    // Distribution metrics: Gross 10M, Expenses 1.5M, Management 500k -> NOI = 8,000,000 NGN
    $distribution = $calculateAction->execute($property, [
        'period_start_date'    => '2026-07-01',
        'period_end_date'      => '2026-09-30',
        'distribution_date'    => '2026-10-05',
        'gross_rental_revenue' => 10000000.00,
        'operating_expenses'   => 1500000.00,
        'management_fees'      => 500000.00,
        'statutory_tax_rate'   => 0.1000, // 10%
        'notes'                => 'Q3 2026 tenanted rental yield.',
    ], $admin);

    expect($distribution)->not->toBeNull()
        ->and($distribution->status)->toBe(RentalDistributionStatus::CALCULATED)
        ->and((float) $distribution->gross_rental_revenue)->toBe(10000000.00)
        ->and((float) $distribution->net_operating_income)->toBe(8000000.00)
        ->and((float) $distribution->total_tax_withheld)->toBe(800000.00) // 10% of 8M
        ->and((float) $distribution->net_distributable_dividends)->toBe(7200000.00); // 8M - 800k

    $settlements = PropertyRentalSettlement::where('rental_distribution_id', $distribution->id)->get();
    expect($settlements)->toHaveCount(2);

    $settlementA = $settlements->firstWhere('user_id', $investorA->id);
    expect($settlementA)->not->toBeNull()
        ->and((float) $settlementA->ownership_percentage)->toBe(60.000000)
        ->and((float) $settlementA->gross_dividend)->toBe(4800000.00) // 60% of 8M
        ->and((float) $settlementA->withholding_tax)->toBe(480000.00) // 10% of 4.8M
        ->and((float) $settlementA->net_dividend_payable)->toBe(4320000.00)
        ->and($settlementA->status)->toBe(RentalSettlementStatus::PENDING);

    $settlementB = $settlements->firstWhere('user_id', $investorB->id);
    expect($settlementB)->not->toBeNull()
        ->and((float) $settlementB->ownership_percentage)->toBe(40.000000)
        ->and((float) $settlementB->gross_dividend)->toBe(3200000.00) // 40% of 8M
        ->and((float) $settlementB->withholding_tax)->toBe(320000.00) // 10% of 3.2M
        ->and((float) $settlementB->net_dividend_payable)->toBe(2880000.00)
        ->and($settlementB->status)->toBe(RentalSettlementStatus::PENDING);

    // Sum invariant check: Gross settlements equal exact Net Operating Income
    $sumGross = round((float) $settlements->sum('gross_dividend'), 2);
    expect($sumGross)->toBe((float) $distribution->net_operating_income);
});

test('unconfirmed or proposed ownership records receive zero dividends', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $investorConfirmed = createKycVerifiedInvestor('Confirmed Investor', 'confirmed@example.com');
    $investorProposed = createKycVerifiedInvestor('Proposed Investor', 'proposed@example.com');

    $property = Property::create([
        'uuid'                   => (string) Str::uuid(),
        'title'                  => 'Unconfirmed Title Test Property',
        'slug'                   => 'unconfirmed-test-prop',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'            => 100000000.00,
        'min_investment_amount'  => 1000000.00,
        'location_address'       => 'Lagos',
        'location_city'          => 'Lagos',
        'location_state'         => 'Lagos',
        'location_country'       => 'Nigeria',
        'description'            => 'Test.',
        'created_by_id'          => $admin->id,
    ]);

    // Confirmed 50%
    PropertyOwnershipRecord::create([
        'uuid'                  => (string) Str::uuid(),
        'certificate_number'    => 'CERT-CONF-01',
        'property_id'           => $property->id,
        'user_id'               => $investorConfirmed->id,
        'ownership_percentage'  => 50.000000,
        'acquisition_value'     => 50000000.00,
        'acquisition_date'      => now(),
        'legal_instrument_type' => 'Deed of Fractional Assignment',
        'status'                => OwnershipStatus::LEGALLY_CONFIRMED,
        'confirmed_at'          => now(),
    ]);

    // Proposed 50% (not yet legally executed/confirmed)
    PropertyOwnershipRecord::create([
        'uuid'                  => (string) Str::uuid(),
        'certificate_number'    => 'CERT-PROP-01',
        'property_id'           => $property->id,
        'user_id'               => $investorProposed->id,
        'ownership_percentage'  => 50.000000,
        'acquisition_value'     => 50000000.00,
        'acquisition_date'      => now(),
        'legal_instrument_type' => 'Deed of Fractional Assignment',
        'status'                => OwnershipStatus::PROPOSED,
    ]);

    $distribution = app(CalculateRentalDistributionAction::class)->execute($property, [
        'period_start_date'    => '2026-01-01',
        'period_end_date'      => '2026-03-31',
        'gross_rental_revenue' => 4000000.00,
        'operating_expenses'   => 0.00,
        'management_fees'      => 0.00,
    ], $admin);

    $settlements = PropertyRentalSettlement::where('rental_distribution_id', $distribution->id)->get();

    // Only confirmed record participates
    expect($settlements)->toHaveCount(1)
        ->and($settlements->first()->user_id)->toBe($investorConfirmed->id)
        ->and((float) $settlements->first()->gross_dividend)->toBe(2000000.00); // 50% of 4M
});

test('approving and executing rental distribution credits investor wallets and posts balanced double-entry ledger entries', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $investorA = createKycVerifiedInvestor('Investor Alpha', 'alpha@example.com');
    $investorB = createKycVerifiedInvestor('Investor Beta', 'beta@example.com');

    $property = Property::create([
        'uuid'                   => (string) Str::uuid(),
        'title'                  => 'Ledger Payout Test Complex',
        'slug'                   => 'ledger-payout-complex',
        'property_type'          => PropertyType::COMMERCIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'            => 100000000.00,
        'min_investment_amount'  => 1000000.00,
        'location_address'       => 'Lagos',
        'location_city'          => 'Lagos',
        'location_state'         => 'Lagos',
        'location_country'       => 'Nigeria',
        'description'            => 'Test.',
        'created_by_id'          => $admin->id,
    ]);

    PropertyOwnershipRecord::create([
        'uuid'                  => (string) Str::uuid(),
        'certificate_number'    => 'CERT-ALPH-01',
        'property_id'           => $property->id,
        'user_id'               => $investorA->id,
        'ownership_percentage'  => 70.000000,
        'acquisition_value'     => 70000000.00,
        'acquisition_date'      => now(),
        'legal_instrument_type' => 'Deed of Fractional Assignment',
        'status'                => OwnershipStatus::LEGALLY_CONFIRMED,
        'confirmed_at'          => now(),
    ]);

    PropertyOwnershipRecord::create([
        'uuid'                  => (string) Str::uuid(),
        'certificate_number'    => 'CERT-BETA-01',
        'property_id'           => $property->id,
        'user_id'               => $investorB->id,
        'ownership_percentage'  => 30.000000,
        'acquisition_value'     => 30000000.00,
        'acquisition_date'      => now(),
        'legal_instrument_type' => 'Deed of Fractional Assignment',
        'status'                => OwnershipStatus::LEGALLY_CONFIRMED,
        'confirmed_at'          => now(),
    ]);

    // Stage distribution: NOI = 5,000,000 NGN
    $distribution = app(CalculateRentalDistributionAction::class)->execute($property, [
        'period_start_date'    => '2026-04-01',
        'period_end_date'      => '2026-06-30',
        'gross_rental_revenue' => 5000000.00,
        'operating_expenses'   => 0.00,
        'management_fees'      => 0.00,
        'statutory_tax_rate'   => 0.1000,
    ], $admin);

    expect($distribution->status)->toBe(RentalDistributionStatus::CALCULATED);

    // Execute Payout Action
    $executed = app(ApproveAndExecuteRentalDistributionAction::class)->execute($distribution, $admin);

    expect($executed->status)->toBe(RentalDistributionStatus::DISTRIBUTED)
        ->and($executed->approved_by_id)->toBe($admin->id)
        ->and($executed->approved_at)->not->toBeNull()
        ->and($executed->ledger_journal_entry_id)->not->toBeNull();

    // Verify all settlements transitioned to credited
    $settlements = PropertyRentalSettlement::where('rental_distribution_id', $distribution->id)->get();
    foreach ($settlements as $settlement) {
        expect($settlement->status)->toBe(RentalSettlementStatus::CREDITED)
            ->and($settlement->credited_at)->not->toBeNull();
    }

    // Verify Balanced Double-Entry Ledger Postings
    $journalEntry = LedgerJournalEntry::with('postings.account')->find($executed->ledger_journal_entry_id);
    expect($journalEntry)->not->toBeNull();

    $postings = $journalEntry->postings;
    expect($postings)->toHaveCount(4); // 1 Debit (Escrow) + 2 Credits (Wallets) + 1 Credit (WHT Tax)

    $totalDebits = (float) $postings->where('direction', PostingDirection::DEBIT)->sum('amount');
    $totalCredits = (float) $postings->where('direction', PostingDirection::CREDIT)->sum('amount');
    expect($totalDebits)->toBe(5000000.00)
        ->and($totalCredits)->toBe(5000000.00)
        ->and($totalDebits)->toBe($totalCredits);

    $escrowPosting = $postings->firstWhere('direction', PostingDirection::DEBIT);
    expect((float) $escrowPosting->amount)->toBe(5000000.00)
        ->and($escrowPosting->account->account_number)->toBe('SYS-RENTAL-ESCROW-NGN');

    $taxPosting = $postings->first(fn ($p) => $p->account->account_number === 'SYS-TAX-WHT-CLEARING-NGN');
    expect($taxPosting)->not->toBeNull()
        ->and((float) $taxPosting->amount)->toBe(500000.00); // 10% of 5M
});

test('executing rental distribution is idempotent and rejects duplicate executions', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = createKycVerifiedInvestor('Solo Investor', 'solo@example.com');

    $property = Property::create([
        'uuid'                   => (string) Str::uuid(),
        'title'                  => 'Idempotent Complex',
        'slug'                   => 'idempotent-complex',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'            => 10000000.00,
        'min_investment_amount'  => 100000.00,
        'location_address'       => 'Lagos',
        'location_city'          => 'Lagos',
        'location_state'         => 'Lagos',
        'location_country'       => 'Nigeria',
        'description'            => 'Test.',
        'created_by_id'          => $admin->id,
    ]);

    PropertyOwnershipRecord::create([
        'uuid'                  => (string) Str::uuid(),
        'certificate_number'    => 'CERT-SOLO-01',
        'property_id'           => $property->id,
        'user_id'               => $investor->id,
        'ownership_percentage'  => 100.000000,
        'acquisition_value'     => 10000000.00,
        'acquisition_date'      => now(),
        'legal_instrument_type' => 'Deed of Fractional Assignment',
        'status'                => OwnershipStatus::LEGALLY_CONFIRMED,
        'confirmed_at'          => now(),
    ]);

    $distribution = app(CalculateRentalDistributionAction::class)->execute($property, [
        'period_start_date'    => '2026-01-01',
        'period_end_date'      => '2026-03-31',
        'gross_rental_revenue' => 1000000.00,
    ], $admin);

    $action = app(ApproveAndExecuteRentalDistributionAction::class);

    // First execution
    $action->execute($distribution, $admin);
    expect(LedgerJournalEntry::count())->toBe(1);

    // Second execution (Idempotent: returns without re-posting)
    $secondCall = $action->execute($distribution, $admin);
    expect($secondCall->status)->toBe(RentalDistributionStatus::DISTRIBUTED)
        ->and(LedgerJournalEntry::count())->toBe(1);
});

test('rental distribution calculation rejects properties without legal clearance or non-positive NOI', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $propertyUncleared = Property::create([
        'uuid'                   => (string) Str::uuid(),
        'title'                  => 'Uncleared Rental Asset',
        'slug'                   => 'uncleared-rental-asset',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::PENDING_DUE_DILIGENCE,
        'currency'               => 'NGN',
        'price_total'            => 10000000.00,
        'min_investment_amount'  => 100000.00,
        'location_address'       => 'Lagos',
        'location_city'          => 'Lagos',
        'location_state'         => 'Lagos',
        'location_country'       => 'Nigeria',
        'description'            => 'Test.',
        'created_by_id'          => $admin->id,
    ]);

    $calculateAction = app(CalculateRentalDistributionAction::class);

    // 1. Rejects uncleared property
    expect(fn () => $calculateAction->execute($propertyUncleared, [
        'period_start_date'    => '2026-01-01',
        'period_end_date'      => '2026-03-31',
        'gross_rental_revenue' => 1000000.00,
    ], $admin))->toThrow(PropertyLegalClearanceException::class);

    $propertyCleared = Property::create([
        'uuid'                   => (string) Str::uuid(),
        'title'                  => 'Loss Making Complex',
        'slug'                   => 'loss-making-complex',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'            => 10000000.00,
        'min_investment_amount'  => 100000.00,
        'location_address'       => 'Lagos',
        'location_city'          => 'Lagos',
        'location_state'         => 'Lagos',
        'location_country'       => 'Nigeria',
        'description'            => 'Test.',
        'created_by_id'          => $admin->id,
    ]);

    // 2. Rejects non-positive NOI (expenses > gross)
    expect(fn () => $calculateAction->execute($propertyCleared, [
        'period_start_date'    => '2026-01-01',
        'period_end_date'      => '2026-03-31',
        'gross_rental_revenue' => 500000.00,
        'operating_expenses'   => 400000.00,
        'management_fees'      => 200000.00, // Total expenses = 600k > 500k
    ], $admin))->toThrow(InvalidRentalDistributionException::class, 'Net Operating Income (NOI) is non-positive');
});

test('duplicate active distribution run for the exact same property and period is prevented', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = createKycVerifiedInvestor('Period Investor', 'period@example.com');

    $property = Property::create([
        'uuid'                   => (string) Str::uuid(),
        'title'                  => 'Duplicate Period Complex',
        'slug'                   => 'duplicate-period-complex',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'            => 10000000.00,
        'min_investment_amount'  => 100000.00,
        'location_address'       => 'Lagos',
        'location_city'          => 'Lagos',
        'location_state'         => 'Lagos',
        'location_country'       => 'Nigeria',
        'description'            => 'Test.',
        'created_by_id'          => $admin->id,
    ]);

    PropertyOwnershipRecord::create([
        'uuid'                  => (string) Str::uuid(),
        'certificate_number'    => 'CERT-PERIOD-01',
        'property_id'           => $property->id,
        'user_id'               => $investor->id,
        'ownership_percentage'  => 100.000000,
        'acquisition_value'     => 10000000.00,
        'acquisition_date'      => now(),
        'legal_instrument_type' => 'Deed of Fractional Assignment',
        'status'                => OwnershipStatus::LEGALLY_CONFIRMED,
        'confirmed_at'          => now(),
    ]);

    $calculateAction = app(CalculateRentalDistributionAction::class);

    // 1. Initial calculation succeeds
    $calculateAction->execute($property, [
        'period_start_date'    => '2026-01-01',
        'period_end_date'      => '2026-03-31',
        'gross_rental_revenue' => 1000000.00,
    ], $admin);

    // 2. Duplicate calculation for same property and period throws
    expect(fn () => $calculateAction->execute($property, [
        'period_start_date'    => '2026-01-01',
        'period_end_date'      => '2026-03-31',
        'gross_rental_revenue' => 1200000.00,
    ], $admin))->toThrow(InvalidRentalDistributionException::class, 'A rental distribution has already been staged or executed');
});

test('investor can view their dividend history and itemized tax voucher while other investors are forbidden', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $investorA = createKycVerifiedInvestor('Investor Voucher A', 'vouchera@example.com');
    $investorB = createKycVerifiedInvestor('Investor Voucher B', 'voucherb@example.com');

    $property = Property::create([
        'uuid'                   => (string) Str::uuid(),
        'title'                  => 'Voucher Test Towers',
        'slug'                   => 'voucher-test-towers',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'            => 10000000.00,
        'min_investment_amount'  => 100000.00,
        'location_address'       => 'Lagos',
        'location_city'          => 'Lagos',
        'location_state'         => 'Lagos',
        'location_country'       => 'Nigeria',
        'description'            => 'Test.',
        'created_by_id'          => $admin->id,
    ]);

    PropertyOwnershipRecord::create([
        'uuid'                 => (string) Str::uuid(),
        'certificate_number'   => 'CERT-VOUCH-A',
        'property_id'          => $property->id,
        'user_id'              => $investorA->id,
        'ownership_percentage' => 100.000000,
        'acquisition_value'    => 10000000.00,
        'acquisition_date'     => now(),
        'status'               => OwnershipStatus::LEGALLY_CONFIRMED,
        'legal_instrument_type'=> 'Deed of Fractional Assignment',
        'confirmed_at'         => now(),
    ]);

    $distribution = app(CalculateRentalDistributionAction::class)->execute($property, [
        'period_start_date'    => '2026-01-01',
        'period_end_date'      => '2026-03-31',
        'gross_rental_revenue' => 2000000.00,
        'statutory_tax_rate'   => 0.1000,
    ], $admin);

    $settlementA = PropertyRentalSettlement::where('rental_distribution_id', $distribution->id)->first();

    // 1. Investor A accesses dividend history page
    $responseHistory = $this->actingAs($investorA)->get(route('investor.dividends.index'));
    $responseHistory->assertStatus(200);

    // 2. Investor A accesses their itemized voucher
    $responseVoucher = $this->actingAs($investorA)->getJson(route('investor.dividends.voucher', $settlementA->uuid));
    $responseVoucher->assertStatus(200)
        ->assertJson([
            'settlement_uuid' => $settlementA->uuid,
            'investor'        => [
                'name'  => 'Investor Voucher A',
                'email' => 'vouchera@example.com',
            ],
            'financials'      => [
                'currency'             => 'NGN',
                'ownership_percentage' => 100,
                'gross_dividend'       => 2000000,
                'withholding_tax'      => 200000,
                'net_dividend_payable' => 1800000,
            ],
            'legal_reference' => [
                'certificate_number' => 'CERT-VOUCH-A',
            ],
        ]);

    // 3. Investor B attempts to access Investor A's voucher -> 403 Forbidden!
    $responseForbidden = $this->actingAs($investorB)->getJson(route('investor.dividends.voucher', $settlementA->uuid));
    $responseForbidden->assertStatus(403);
});
