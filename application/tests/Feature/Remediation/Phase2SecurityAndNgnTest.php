<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Commission\Enums\CommissionStatus;
use App\Domains\Commission\Models\Commission;
use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Services\ConfigurationService;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Investment\Actions\CreateInvestmentOrderAction;
use App\Domains\Investment\Actions\ProcessCapitalGainsExitAction;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\LegalOwnership\Models\OwnershipDocument;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\Payment\Actions\SubmitOfflinePaymentAction;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Exceptions\InvalidPaymentStateException;
use App\Domains\Payment\Models\Payment;
use App\Domains\Payment\Services\PaystackGatewayService;
use App\Domains\Property\Actions\UpdatePropertyAction;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\RentalYield\Actions\ApproveAndExecuteRentalDistributionAction;
use App\Domains\RentalYield\Actions\CalculateRentalDistributionAction;
use App\Domains\Withdrawal\Actions\RequestWithdrawalAction;
use App\Domains\Withdrawal\Enums\PayoutMethod;
use App\Domains\Withdrawal\Enums\WithdrawalStatus;
use App\Domains\Withdrawal\Models\WithdrawalRequest;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\FinancialConfigurationSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

function createApprovedNgnInvestor(): User
{
    $user = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $user->assignRole('investor');

    KycProfile::create([
        'user_id'    => $user->id,
        'kyc_status' => KycStatus::APPROVED,
        'first_name' => $user->first_name ?? 'Ngozi',
        'last_name'  => $user->last_name ?? 'Adeyemi',
        'bvn'        => '22233344455',
    ]);

    return $user;
}

function createClearedNgnProperty(User $creator, array $overrides = []): Property
{
    return Property::create(array_merge([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Ikoyi Waterfront Tower',
        'slug'                              => 'ikoyi-waterfront-' . Str::random(6),
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'total_legal_ownership_percent'     => 100.000000,
        'allocated_legal_ownership_percent' => 0.000000,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 100000000.00,
        'price_per_unit'                    => 1000000.00,
        'total_units'                       => 100,
        'available_units'                   => 100,
        'min_investment_amount'             => 1000000.00,
        'location_address'                  => 'Bourdillon Rd',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Cleared residential tower.',
        'created_by_id'                     => $creator->id,
        'published_at'                      => now(),
    ], $overrides));
}

test('private kyc and ownership filesystem disks are configured as non-public private storage', function () {
    expect(config('filesystems.disks.private_kyc.visibility'))->toBe('private')
        ->and(config('filesystems.disks.private_kyc.serve'))->toBeFalse()
        ->and(config('filesystems.disks.private.visibility'))->toBe('private')
        ->and(config('filesystems.disks.private.serve'))->toBeFalse()
        ->and(config('services.paystack'))->toBeArray();
});

test('http endpoints enforce ngn-only currency across withdrawals, configurations, and properties', function () {
    $superAdmin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $superAdmin->assignRole('super_admin');
    $investor = createApprovedNgnInvestor();

    // Withdrawal HTTP endpoint rejects USD
    $this->actingAs($investor)->post(route('withdrawals.store'), [
        'currency'       => 'USD',
        'amount'         => 10000,
        'payout_method'  => 'bank_wire',
        'payout_details' => ['bank_name' => 'GTBank', 'account_number' => '0123456789'],
    ])->assertSessionHasErrors(['currency']);

    // Configuration HTTP endpoint rejects USD
    $this->actingAs($superAdmin)->post(route('admin.configurations.withdrawal'), [
        'currency'                 => 'USD',
        'min_withdrawal_amount'    => 100,
        'monthly_withdrawal_limit' => 5000,
        'change_reason'            => 'Attempt USD config',
    ])->assertSessionHasErrors(['currency']);

    // Property creation HTTP endpoint rejects USD
    $this->actingAs($superAdmin)->post(route('admin.properties.store'), [
        'title'            => 'Foreign Currency Asset',
        'property_type'    => PropertyType::RESIDENTIAL->value,
        'investment_model' => InvestmentModel::FRACTIONAL->value,
        'currency'         => 'USD',
        'price_total'      => 1000000,
        'location_address' => 'Test St',
        'location_city'    => 'Lagos',
        'location_state'   => 'Lagos',
        'location_country' => 'Nigeria',
        'description'      => 'Test.',
    ])->assertSessionHasErrors(['currency']);

    expect(Currency::count())->toBe(1)
        ->and(Currency::first()->code)->toBe('NGN');
});

test('rental yield dividend payouts credit canonical user wallet WALLET-U* and can be withdrawn', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super_admin');
    $this->seed(FinancialConfigurationSeeder::class);

    $investor = createApprovedNgnInvestor();
    $property = createClearedNgnProperty($superAdmin);

    PropertyOwnershipRecord::create([
        'uuid'                  => (string) Str::uuid(),
        'certificate_number'    => 'OWN-DIV-001',
        'property_id'           => $property->id,
        'user_id'               => $investor->id,
        'ownership_percentage'  => 100.000000,
        'units_count'           => 100,
        'acquisition_value'     => 100000000.00,
        'acquisition_date'      => now()->subMonths(2),
        'legal_instrument_type' => 'Deed of Assignment',
        'status'                => OwnershipStatus::LEGALLY_CONFIRMED,
        'confirmed_at'          => now()->subMonths(2),
    ]);

    $dist = app(CalculateRentalDistributionAction::class)->execute($property, [
        'period_start_date'    => '2026-07-01',
        'period_end_date'      => '2026-09-30',
        'gross_rental_revenue' => 2000000.00,
        'operating_expenses'   => 200000.00,
        'management_fees'      => 100000.00,
        'withholding_tax_rate' => 10.00,
    ], $superAdmin);

    app(ApproveAndExecuteRentalDistributionAction::class)->execute($dist, $superAdmin);

    // NOI = 1,700,000; 10% WHT = 170,000; Net = 1,530,000 credited to canonical WALLET-U{id}-NGN
    $wallet = app(LedgerService::class)->getOrCreateUserWallet($investor, 'NGN');
    expect($wallet->account_number)->toBe("WALLET-U{$investor->id}-NGN")
        ->and($wallet->getBalance())->toBe(1530000.00);

    // Investor can immediately withdraw dividend proceeds via RequestWithdrawalAction
    $withdrawal = app(RequestWithdrawalAction::class)->execute(
        $investor,
        'NGN',
        500000.00,
        PayoutMethod::BANK_WIRE,
        ['bank_name' => 'Zenith Bank', 'account_number' => '1002003004']
    );

    expect($withdrawal->status)->toBe(WithdrawalStatus::PENDING_REVIEW)
        ->and($wallet->getBalance())->toBe(1030000.00);
});

test('offline and paystack payments reject already allotted or expired investments', function () {
    Storage::fake('local');
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = createApprovedNgnInvestor();
    $property = createClearedNgnProperty($admin);

    $allotted = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 2,
        'unit_price'       => 1000000.00,
        'total_amount'     => 2000000.00,
        'status'           => InvestmentStatus::ALLOTTED,
    ]);

    $expired = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 1,
        'unit_price'       => 1000000.00,
        'total_amount'     => 1000000.00,
        'status'           => InvestmentStatus::PENDING_PAYMENT,
        'reserved_until'   => now()->subMinutes(5),
    ]);

    $file = UploadedFile::fake()->create('receipt.pdf', 50, 'application/pdf');
    $data = [
        'bank_name'            => 'GTBank',
        'account_number_last4' => '9988',
        'bank_reference'       => 'REF-STATE-CHECK',
        'transfer_date'        => now()->toDateString(),
    ];

    expect(fn () => app(SubmitOfflinePaymentAction::class)->execute($allotted, $investor, $data, $file))
        ->toThrow(InvalidPaymentStateException::class);

    expect(fn () => app(SubmitOfflinePaymentAction::class)->execute($expired, $investor, $data, $file))
        ->toThrow(InvalidPaymentStateException::class);

    expect(fn () => app(PaystackGatewayService::class)->initializePayment($allotted, $investor, 'https://example.com'))
        ->toThrow(InvalidPaymentStateException::class);

    expect(fn () => app(PaystackGatewayService::class)->initializePayment($expired, $investor, 'https://example.com'))
        ->toThrow(InvalidPaymentStateException::class);

    expect($allotted->fresh()->status)->toBe(InvestmentStatus::ALLOTTED);
});

test('ownership document policy uses valid seeded permissions for admin and compliance officer', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super_admin');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $compliance = User::factory()->create();
    $compliance->assignRole('compliance_officer');
    $owner = createApprovedNgnInvestor();
    $otherInvestor = createApprovedNgnInvestor();
    $property = createClearedNgnProperty($superAdmin);

    $record = PropertyOwnershipRecord::create([
        'uuid'                  => (string) Str::uuid(),
        'certificate_number'    => 'OWN-POL-001',
        'property_id'           => $property->id,
        'user_id'               => $owner->id,
        'ownership_percentage'  => 10.000000,
        'units_count'           => 10,
        'acquisition_value'     => 10000000.00,
        'acquisition_date'      => now(),
        'legal_instrument_type' => 'Deed',
        'status'                => OwnershipStatus::LEGALLY_CONFIRMED,
    ]);

    $doc = OwnershipDocument::create([
        'uuid'                => (string) Str::uuid(),
        'ownership_record_id' => $record->id,
        'document_type'       => 'deed_of_assignment',
        'title'               => 'Executed Deed',
        'file_disk'           => 'private',
        'file_path'           => 'ownership/deed.pdf',
        'file_hash_sha256'    => hash('sha256', 'deed-content'),
        'mime_type'           => 'application/pdf',
        'file_size_bytes'     => 1024,
        'uploaded_by_id'      => $superAdmin->id,
    ]);

    expect(Gate::forUser($compliance)->allows('view', $doc))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $doc))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('view', $doc))->toBeTrue()
        ->and(Gate::forUser($otherInvestor)->allows('view', $doc))->toBeFalse();
});

test('admin dashboard action queue counts pending_verification payments and pending_review withdrawals, and configurations require super_admin', function () {
    $superAdmin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $superAdmin->assignRole('super_admin');
    $admin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $investor = createApprovedNgnInvestor();
    $property = createClearedNgnProperty($superAdmin);

    $inv = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 1,
        'unit_price'       => 1000000.00,
        'total_amount'     => 1000000.00,
        'status'           => InvestmentStatus::ESCROW_HELD,
    ]);

    Payment::create([
        'uuid'            => (string) Str::uuid(),
        'investment_id'   => $inv->id,
        'user_id'         => $investor->id,
        'method'          => PaymentMethod::OFFLINE_BANK_TRANSFER,
        'currency'        => 'NGN',
        'amount'          => 1000000.00,
        'status'          => PaymentStatus::PENDING_VERIFICATION,
        'idempotency_key' => 'idemp-q-1',
    ]);

    $this->seed(FinancialConfigurationSeeder::class);
    $cash = app(LedgerService::class)->getOrCreateSystemAccount('SYS-CASH-NGN', 'Cash', AccountType::ASSET, 'NGN');
    $wallet = app(LedgerService::class)->getOrCreateUserWallet($investor, 'NGN');
    app(LedgerService::class)->post('NGN', 'Deposit', [
        ['account' => $cash, 'direction' => PostingDirection::DEBIT, 'amount' => 50000.00],
        ['account' => $wallet, 'direction' => PostingDirection::CREDIT, 'amount' => 50000.00],
    ]);
    app(RequestWithdrawalAction::class)->execute($investor, 'NGN', 20000.00, PayoutMethod::BANK_WIRE, ['bank_name' => 'UBA', 'account_number' => '1112223334']);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Dashboard')
            ->where('actionQueue.pending_payments', 1)
            ->where('actionQueue.pending_withdrawals', 1)
        );

    // Regular admin cannot access super_admin configuration routes
    $this->actingAs($admin)->get(route('admin.configurations.index'))->assertForbidden();
    $this->actingAs($superAdmin)->get(route('admin.configurations.index'))->assertOk();
});

test('public property details hides draft properties and admin inspections scopes guides without user email leak', function () {
    $superAdmin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $superAdmin->assignRole('super_admin');
    $investor = createApprovedNgnInvestor();

    $draft = createClearedNgnProperty($superAdmin, [
        'status'                 => PropertyStatus::DRAFT,
        'legal_clearance_status' => LegalClearanceStatus::PENDING_DUE_DILIGENCE,
        'published_at'           => null,
    ]);

    // Guests and investors get 404 on draft property
    $this->get(route('properties.show', $draft->slug))->assertNotFound();
    $this->actingAs($investor)->get(route('properties.show', $draft->slug))->assertNotFound();

    // Super admin can inspect admin.inspections.index without investor emails in guides prop
    $this->actingAs($superAdmin)->get(route('admin.inspections.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Inspections/Index')
            ->missing('guides.0.email')
            ->where('guides', fn ($guides) => collect($guides)->pluck('id')->doesntContain($investor->id))
        );
});

test('admin can stream offline payment receipt privately and investor is forbidden', function () {
    Storage::fake('local');
    $superAdmin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $superAdmin->assignRole('super_admin');
    $investor = createApprovedNgnInvestor();
    $property = createClearedNgnProperty($superAdmin);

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

    $file = UploadedFile::fake()->create('receipt.pdf', 50, 'application/pdf');
    $payment = app(SubmitOfflinePaymentAction::class)->execute($investment, $investor, [
        'bank_name'            => 'GTBank',
        'account_number_last4' => '4321',
        'bank_reference'       => 'GTB-888',
        'transfer_date'        => now()->toDateString(),
    ], $file);

    $this->actingAs($investor)->get(route('admin.payments.receipt', $payment->id))->assertForbidden();
    $this->actingAs($superAdmin)->get(route('admin.payments.receipt', $payment->id))->assertOk();
});

test('scheduled commands release expired investment reservations and mature eligible pending commissions', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super_admin');
    $investor = createApprovedNgnInvestor();
    $property = createClearedNgnProperty($superAdmin, ['total_units' => 5, 'available_units' => 5]);

    $order = app(CreateInvestmentOrderAction::class)->execute($investor, $property, 5);
    expect($property->fresh()->available_units)->toBe(0)
        ->and($property->fresh()->status)->toBe(PropertyStatus::FULLY_FUNDED);

    // Expire reservation window
    $order->update(['reserved_until' => now()->subMinute()]);

    $this->artisan('investments:release-expired')->assertExitCode(0);

    expect($order->fresh()->status)->toBe(InvestmentStatus::CANCELLED)
        ->and($property->fresh()->available_units)->toBe(5)
        ->and($property->fresh()->status)->toBe(PropertyStatus::ACTIVE);

    // Mature pending commissions command
    $agent = User::factory()->create();
    $agent->assignRole('agent');
    AgentProfile::create(['user_id' => $agent->id, 'agency_name' => 'Lagos Realty', 'agent_status' => AgentStatus::APPROVED]);

    $this->seed(FinancialConfigurationSeeder::class);
    $config = CommissionConfiguration::getActive();

    $allotted = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 1,
        'unit_price'       => 1000000.00,
        'total_amount'     => 1000000.00,
        'status'           => InvestmentStatus::ALLOTTED,
    ]);

    $comm = Commission::create([
        'uuid'                        => (string) Str::uuid(),
        'commission_configuration_id' => $config->id,
        'investment_id'               => $allotted->id,
        'beneficiary_id'              => $agent->id,
        'investor_id'                 => $investor->id,
        'generation_depth'            => 1,
        'currency'                    => 'NGN',
        'commission_rate_percent'     => 0.0500,
        'base_amount'                 => 1000000.00,
        'commission_amount'           => 50000.00,
        'holding_period_days'         => 30,
        'hold_until'                  => now()->subMinute(),
        'status'                      => CommissionStatus::PENDING_HOLD,
    ]);

    $this->artisan('commissions:mature-pending')->assertExitCode(0);

    expect($comm->fresh()->status)->toBe(CommissionStatus::CREDITED_TO_LEDGER)
        ->and(app(LedgerService::class)->getOrCreateUserWallet($agent, 'NGN')->getBalance())->toBe(50000.00);
});

test('committed property pricing and units are immutable and zero-proceeds exit does not crash ledger', function () {
    $superAdmin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $superAdmin->assignRole('super_admin');
    $investor = createApprovedNgnInvestor();
    $property = createClearedNgnProperty($superAdmin);

    Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 10,
        'unit_price'       => 1000000.00,
        'total_amount'     => 10000000.00,
        'status'           => InvestmentStatus::ALLOTTED,
    ]);

    // UpdatePropertyAction preserves original pricing & unit totals once committed positions exist
    $updated = app(UpdatePropertyAction::class)->execute($property, [
        'title'           => 'Ikoyi Waterfront Renamed',
        'price_total'     => 1.00,
        'price_per_unit'  => 1.00,
        'total_units'     => 1,
        'available_units' => 1,
    ]);

    expect($updated->title)->toBe('Ikoyi Waterfront Renamed')
        ->and((float) $updated->price_total)->toBe(100000000.00)
        ->and($updated->total_units)->toBe(100);

    // Delete via HTTP is blocked while active/allotted investments exist
    $this->actingAs($superAdmin)->delete(route('admin.properties.destroy', $property->uuid))
        ->assertSessionHasErrors(['property']);
    expect($property->fresh()->deleted_at)->toBeNull();

    // Distressed exit where expenses consume entire valuation completes without throwing UnbalancedJournalEntryException
    $exit = app(ProcessCapitalGainsExitAction::class)->execute($property, [
        'exit_date'                 => now()->toDateString(),
        'gross_exit_valuation'      => 5000000.00,
        'total_deductions_expenses' => 5000000.00,
        'notes'                     => 'Zero net recovery distress liquidation.',
    ], $superAdmin);

    expect((float) $exit->net_distributable_proceeds)->toBe(0.00)
        ->and($property->fresh()->status)->toBe(PropertyStatus::EXITED);
});

test('active property under legal due diligence hold cannot accept investments', function () {
    $superAdmin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $superAdmin->assignRole('super_admin');
    $investor = createApprovedNgnInvestor();

    $this->actingAs($superAdmin)->post(route('admin.properties.store'), [
        'title'                 => 'Active Awaiting Clearance',
        'property_type'         => PropertyType::RESIDENTIAL->value,
        'investment_model'      => InvestmentModel::FRACTIONAL->value,
        'status'                => PropertyStatus::ACTIVE->value,
        'currency'              => 'NGN',
        'price_total'           => 10000000,
        'price_per_unit'        => 1000000,
        'total_units'           => 10,
        'min_investment_amount' => 1000000,
        'location_address'      => '1 Test Way',
        'location_city'         => 'Lagos',
        'location_state'        => 'Lagos',
        'location_country'      => 'Nigeria',
        'description'           => 'Active listing awaiting legal signoff.',
    ])->assertRedirect();

    $property = Property::where('title', 'Active Awaiting Clearance')->firstOrFail();

    expect(fn () => app(CreateInvestmentOrderAction::class)->execute($investor, $property, 1))
        ->toThrow(PropertyLegalClearanceException::class);
});
