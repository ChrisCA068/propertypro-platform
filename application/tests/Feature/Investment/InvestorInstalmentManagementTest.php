<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Financial\Models\LedgerJournalEntry;
use App\Domains\Investment\Actions\SettleInstalmentPaymentAction;
use App\Domains\Investment\Enums\InstalmentStatus;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Events\InvestmentAllottedEvent;
use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Models\Investment;
use App\Domains\Investment\Services\InstalmentScheduleService;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\Payment\Actions\ReviewOfflinePaymentAction;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Exceptions\InvalidPaymentStateException;
use App\Domains\Payment\Exceptions\InvalidPaymentWebhookException;
use App\Domains\Payment\Models\Payment;
use App\Domains\Payment\Services\PaystackGatewayService;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

function createApprovedInvestor(string $suffix = ''): User {
    $user = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $user->assignRole('investor');

    KycProfile::create([
        'user_id'    => $user->id,
        'kyc_status' => KycStatus::APPROVED,
        'first_name' => 'Investor' . $suffix,
        'last_name'  => 'Tester',
        'bvn'        => '12345678901',
    ]);

    return $user;
}

function createInstalmentProperty(User $creator, bool $supportsInstalments = true): Property {
    return Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Ikoyi Instalment Towers ' . Str::random(4),
        'slug'                              => 'ikoyi-instalment-' . Str::random(6),
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'total_legal_ownership_percent'     => 100.000000,
        'allocated_legal_ownership_percent' => 0.000000,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 30000000.00,
        'price_per_unit'                    => 1000000.00,
        'total_units'                       => 30,
        'available_units'                   => 30,
        'min_investment_amount'             => 1000000.00,
        'supports_outright'                 => true,
        'supports_instalments'              => $supportsInstalments,
        'location_address'                  => 'Bourdillon Road, Ikoyi',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Instalment-enabled property.',
        'created_by_id'                     => $creator->id,
        'published_at'                      => now(),
    ]);
}

test('investor can create an instalment investment plan and exact schedule totals match commitment', function () {
    $investor = createApprovedInvestor();
    $property = createInstalmentProperty($investor, true);

    $response = $this->actingAs($investor)->post(route('investor.invest', $property->slug), [
        'units_count'      => 1,
        'investment_model' => InvestmentModel::FRACTIONAL->value,
        'payment_plan'     => 'instalments',
        'instalment_count' => 3,
    ]);

    $response->assertRedirect(route('investor.instalments'));

    $investment = Investment::where('user_id', $investor->id)->firstOrFail();
    $instalments = $investment->instalments()->orderBy('instalment_number')->get();

    expect($instalments)->toHaveCount(3)
        ->and((float) $instalments->sum('amount_due'))->toBe(1000000.00)
        ->and($investment->reserved_until)->toBeNull();
});

test('investor cannot create an instalment plan on a property that does not support instalments', function () {
    $investor = createApprovedInvestor();
    $property = createInstalmentProperty($investor, false);

    $response = $this->actingAs($investor)->post(route('investor.invest', $property->slug), [
        'units_count'      => 1,
        'investment_model' => InvestmentModel::FRACTIONAL->value,
        'payment_plan'     => 'instalments',
        'instalment_count' => 3,
    ]);

    $response->assertSessionHasErrors('investment');
    expect(Investment::where('user_id', $investor->id)->count())->toBe(0);
});

test('investor can view own instalments with accurate overdue and outstanding balances and cannot access another investors instalments', function () {
    $owner = createApprovedInvestor('Owner');
    $other = createApprovedInvestor('Other');
    $property = createInstalmentProperty($owner, true);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $owner->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 3,
        'unit_price'       => 1000000.00,
        'total_amount'     => 3000000.00,
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);

    $paidInst = Instalment::create([
        'uuid'              => (string) Str::uuid(),
        'investment_id'     => $investment->id,
        'instalment_number' => 1,
        'currency'          => 'NGN',
        'amount_due'        => 1000000.00,
        'amount_paid'       => 1000000.00,
        'status'            => InstalmentStatus::PAID,
        'due_date'          => now()->subDays(40)->toDateString(),
        'paid_at'           => now()->subDays(40),
    ]);

    $overdueInst = Instalment::create([
        'uuid'              => (string) Str::uuid(),
        'investment_id'     => $investment->id,
        'instalment_number' => 2,
        'currency'          => 'NGN',
        'amount_due'        => 1000000.00,
        'amount_paid'       => 0.00,
        'status'            => InstalmentStatus::PENDING,
        'due_date'          => now()->subDays(5)->toDateString(),
    ]);

    $upcomingInst = Instalment::create([
        'uuid'              => (string) Str::uuid(),
        'investment_id'     => $investment->id,
        'instalment_number' => 3,
        'currency'          => 'NGN',
        'amount_due'        => 1000000.00,
        'amount_paid'       => 0.00,
        'status'            => InstalmentStatus::PENDING,
        'due_date'          => now()->addDays(25)->toDateString(),
    ]);

    expect($overdueInst->effectiveStatus())->toBe('overdue')
        ->and($overdueInst->isOverdue())->toBeTrue()
        ->and($upcomingInst->effectiveStatus())->toBe('pending')
        ->and($paidInst->remainingBalance())->toBe(0.0);

    $response = $this->actingAs($owner)->get(route('investor.instalments'));
    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Investor/Instalments')
        ->has('instalments', 3)
        ->where('summary.total_amount', 3000000)
        ->where('summary.total_paid', 1000000)
        ->where('summary.outstanding_balance', 2000000)
        ->where('summary.overdue_amount', 1000000)
        ->where('summary.overdue_count', 1)
        ->where('summary.next_payment_due.instalment_number', 2)
    );

    // Cross-investor isolation
    $this->actingAs($other)
        ->get(route('investor.instalments.show', $overdueInst->uuid))
        ->assertStatus(403);

    $this->actingAs($other)
        ->postJson(route('investor.instalments.paystack.init', $overdueInst->uuid))
        ->assertStatus(403);
});

test('paystack initiation does not mark instalment paid and verified webhook settles idempotently and allots on final instalment', function () {
    Event::fake([InvestmentAllottedEvent::class]);

    $investor = createApprovedInvestor();
    $property = createInstalmentProperty($investor, true);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 2,
        'unit_price'       => 1000000.00,
        'total_amount'     => 2000000.00,
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);

    $schedule = app(InstalmentScheduleService::class)->generateSchedule($investment, 2);
    [$inst1, $inst2] = [$schedule[0], $schedule[1]];

    // 1. Initialize Paystack for Instalment #1
    $initResponse = $this->actingAs($investor)->postJson(route('investor.instalments.paystack.init', $inst1->uuid));
    $initResponse->assertStatus(200)
        ->assertJsonPath('status', 'success');

    $reference1 = $initResponse->json('paystack_reference');
    expect($inst1->fresh()->status)->toBe(InstalmentStatus::PENDING);

    // 2. Failed webhook must NOT mark instalment paid
    $paystack = app(PaystackGatewayService::class);
    expect(fn () => $paystack->handleWebhook([
        'event' => 'charge.success',
        'data'  => [
            'reference' => $reference1,
            'amount'    => 50000, // Underpaid
            'currency'  => 'NGN',
        ],
    ]))->toThrow(InvalidPaymentWebhookException::class);

    expect($inst1->fresh()->status)->toBe(InstalmentStatus::PENDING);

    // 3. Valid Paystack re-init and verified webhook settles Instalment #1 only
    $initResponse2 = $this->actingAs($investor)->postJson(route('investor.instalments.paystack.init', $inst1->uuid));
    $initResponse2->assertStatus(200);
    $validRef1 = $initResponse2->json('paystack_reference');

    $webhookPayload1 = [
        'event' => 'charge.success',
        'data'  => [
            'reference' => $validRef1,
            'amount'    => 100000000, // 1,000,000 NGN in kobo
            'currency'  => 'NGN',
            'channel'   => 'card',
        ],
    ];
    $paystack->handleWebhook($webhookPayload1);

    expect($inst1->fresh()->status)->toBe(InstalmentStatus::PAID)
        ->and((float) $inst1->fresh()->amount_paid)->toBe(1000000.00)
        ->and($investment->fresh()->status)->toBe(InvestmentStatus::ESCROW_HELD);

    // Duplicate webhook + duplicate settle action call must be strictly idempotent (1 ledger journal entry)
    $paystack->handleWebhook($webhookPayload1);
    app(SettleInstalmentPaymentAction::class)->execute(Payment::where('paystack_reference', $validRef1)->firstOrFail());

    expect(LedgerJournalEntry::where('reference_type', Instalment::class)->where('reference_id', $inst1->id)->count())->toBe(1);
    Event::assertNotDispatched(InvestmentAllottedEvent::class);

    // Duplicate payment attempt on already-paid instalment must fail
    $this->actingAs($investor)
        ->postJson(route('investor.instalments.paystack.init', $inst1->uuid))
        ->assertStatus(403);

    // 4. Verify callback settlement on final Instalment #2 transitions investment to ALLOTTED
    $initFinal = $this->actingAs($investor)->postJson(route('investor.instalments.paystack.init', $inst2->uuid));
    $finalRef = $initFinal->json('paystack_reference');

    $this->actingAs($investor)
        ->get(route('investor.instalments.paystack.callback', ['instalment' => $inst2->uuid, 'reference' => $finalRef]))
        ->assertRedirect(route('investor.instalments'));

    expect($inst2->fresh()->status)->toBe(InstalmentStatus::PAID)
        ->and($investment->fresh()->status)->toBe(InvestmentStatus::ALLOTTED)
        ->and($investment->fresh()->ownership_record_id)->not->toBeNull();

    Event::assertDispatched(InvestmentAllottedEvent::class);
});

test('offline instalment payment stays unpaid while pending review prevents duplicate submissions and settles on admin approval', function () {
    Storage::fake('local');

    $admin = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $admin->assignRole('admin');

    $investor = createApprovedInvestor();
    $property = createInstalmentProperty($admin, true);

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

    $instalment = Instalment::create([
        'uuid'              => (string) Str::uuid(),
        'investment_id'     => $investment->id,
        'instalment_number' => 1,
        'currency'          => 'NGN',
        'amount_due'        => 500000.00,
        'amount_paid'       => 0.00,
        'status'            => InstalmentStatus::PENDING,
        'due_date'          => now()->addDays(5)->toDateString(),
    ]);

    $receipt = UploadedFile::fake()->create('transfer-proof.pdf', 100, 'application/pdf');

    $this->actingAs($investor)->post(route('investor.instalments.offline.store', $instalment->uuid), [
        'bank_name'            => 'GTBank',
        'account_number_last4' => '4321',
        'bank_reference'       => 'NIP-INST-001',
        'transfer_date'        => now()->toDateString(),
        'receipt_file'         => $receipt,
    ])->assertRedirect(route('investor.instalments'));

    expect($instalment->fresh()->status)->toBe(InstalmentStatus::PENDING);

    $payment = Payment::where('instalment_id', $instalment->id)->firstOrFail();
    expect($payment->status)->toBe(PaymentStatus::PENDING_VERIFICATION);

    // Concurrent / duplicate submission while pending verification must be blocked
    $this->actingAs($investor)
        ->postJson(route('investor.instalments.paystack.init', $instalment->uuid))
        ->assertStatus(422);

    // Admin rejects first proof -> instalment stays open, investment NOT cancelled
    app(ReviewOfflinePaymentAction::class)->execute($payment, false, $admin, 'Unreadable receipt');
    expect($payment->fresh()->status)->toBe(PaymentStatus::REJECTED)
        ->and($instalment->fresh()->status)->toBe(InstalmentStatus::PENDING)
        ->and($investment->fresh()->status)->toBe(InvestmentStatus::PENDING_PAYMENT);

    // Investor re-submits valid proof
    $this->actingAs($investor)->post(route('investor.instalments.offline.store', $instalment->uuid), [
        'bank_name'            => 'GTBank',
        'account_number_last4' => '4321',
        'bank_reference'       => 'NIP-INST-002',
        'transfer_date'        => now()->toDateString(),
        'receipt_file'         => UploadedFile::fake()->create('transfer-proof-2.pdf', 100, 'application/pdf'),
    ])->assertRedirect(route('investor.instalments'));

    $payment2 = Payment::where('bank_reference', 'NIP-INST-002')->firstOrFail();

    // Admin approves via controller route -> settles instalment and posts ledger
    $this->actingAs($admin)
        ->patch(route('admin.payments.update', $payment2->id), [
            'approved'       => true,
            'reviewer_notes' => 'Confirmed in bank statement',
        ])
        ->assertRedirect();

    expect($payment2->fresh()->status)->toBe(PaymentStatus::VERIFIED)
        ->and($instalment->fresh()->status)->toBe(InstalmentStatus::PAID)
        ->and((float) $instalment->fresh()->amount_paid)->toBe(500000.00)
        ->and(LedgerJournalEntry::where('reference_type', Instalment::class)->where('reference_id', $instalment->id)->count())->toBe(1);

    // Admin can monitor instalment schedules; investor cannot access admin monitor
    $this->actingAs($admin)
        ->get(route('admin.payments.index', ['tab' => 'instalments']))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Payments/Index')
            ->has('instalments.data', 1)
            ->where('instalmentSummary.total_paid', 500000)
        );

    $this->actingAs($investor)
        ->get(route('admin.payments.index', ['tab' => 'instalments']))
        ->assertStatus(403);
});
