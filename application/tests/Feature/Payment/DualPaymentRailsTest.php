<?php

use App\Domains\Investment\Actions\CompleteInvestmentPaymentAction;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Events\InvestmentAllottedEvent;
use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\Payment\Actions\ReviewOfflinePaymentAction;
use App\Domains\Payment\Actions\SubmitOfflinePaymentAction;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\Payment\Services\PaystackGatewayService;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
});

test('paystack webhook verified event allots investment and posts to double-entry ledger idempotently', function () {
    Event::fake([InvestmentAllottedEvent::class]);

    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = User::factory()->create();

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Silverstone Heights',
        'slug'                  => 'silverstone-heights',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'           => 100000.00,
        'price_per_unit'        => 1000.00,
        'total_units'           => 100,
        'available_units'       => 90,
        'min_investment_amount' => 1000.00,
        'location_address'      => '10 Silverstone Rd',
        'location_city'         => 'London',
        'location_state'        => 'Greater London',
        'location_country'      => 'UK',
        'description'           => 'Luxury residences.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    $investment = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 2,
        'unit_price'       => 1000.00,
        'total_amount'     => 2000.00,
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);

    $paystackService = app(PaystackGatewayService::class);
    $payment = $paystackService->initializePayment($investment, $investor, 'https://example.com/callback');

    expect($payment->status)->toBe(PaymentStatus::INITIATED)
        ->and($payment->paystack_reference)->not->toBeNull();

    // Simulate Paystack charge.success webhook payload
    $webhookPayload = [
        'event' => 'charge.success',
        'data'  => [
            'reference' => $payment->paystack_reference,
            'amount'    => 200000,
            'currency'  => 'NGN',
            'channel'   => 'card',
        ],
    ];

    // First webhook call: Processes successfully
    $processed = $paystackService->handleWebhook($webhookPayload);

    expect($processed->fresh()->status)->toBe(PaymentStatus::VERIFIED)
        ->and($investment->fresh()->status)->toBe(InvestmentStatus::ALLOTTED)
        ->and($investment->fresh()->allotted_at)->not->toBeNull();

    // Verify double-entry ledger created postings
    $this->assertDatabaseHas('ledger_journal_entries', [
        'reference_type' => Investment::class,
        'reference_id'   => $investment->id,
        'currency'       => 'NGN',
    ]);

    Event::assertDispatched(InvestmentAllottedEvent::class);

    // Second webhook call: Must be idempotent (no duplicate postings or exceptions)
    $secondCall = $paystackService->handleWebhook($webhookPayload);
    expect($secondCall->id)->toBe($processed->id);
});

test('offline bank transfer submission creates pending verification payment and holds receipt securely', function () {
    Storage::fake('local');

    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = User::factory()->create();

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Marina Palms',
        'slug'                  => 'marina-palms',
        'property_type'          => PropertyType::RESIDENTIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'           => 50000.00,
        'price_per_unit'        => 500.00,
        'total_units'           => 100,
        'available_units'       => 95,
        'min_investment_amount' => 500.00,
        'location_address'      => '25 Marina Blvd',
        'location_city'         => 'Miami',
        'location_state'        => 'FL',
        'location_country'      => 'USA',
        'description'           => 'Condo units.',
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
        'unit_price'       => 500.00,
        'total_amount'     => 500.00,
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);

    $receiptFile = UploadedFile::fake()->create('bank_receipt.pdf', 100, 'application/pdf');

    $submitAction = app(SubmitOfflinePaymentAction::class);
    $payment = $submitAction->execute($investment, $investor, [
        'bank_name'            => 'Chase Bank',
        'account_number_last4' => '9876',
        'bank_reference'       => 'WIRE-REF-998811',
        'transfer_date'        => '2026-11-25',
    ], $receiptFile);

    expect($payment->status)->toBe(PaymentStatus::PENDING_VERIFICATION)
        ->and($payment->method)->toBe(PaymentMethod::OFFLINE_BANK_TRANSFER)
        ->and($investment->fresh()->status)->toBe(InvestmentStatus::ESCROW_HELD);

    Storage::disk('local')->assertExists($payment->receipt_file_path);
});

test('admin offline payment review verifies payment or cancels investment restoring available units', function () {
    Event::fake([InvestmentAllottedEvent::class]);
    Storage::fake('local');

    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = User::factory()->create();

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Grand Tower',
        'slug'                  => 'grand-tower',
        'property_type'          => PropertyType::COMMERCIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'NGN',
        'price_total'           => 100000.00,
        'price_per_unit'        => 1000.00,
        'total_units'           => 100,
        'available_units'       => 10,
        'min_investment_amount' => 1000.00,
        'location_address'      => '55 Wall St',
        'location_city'         => 'New York',
        'location_state'        => 'NY',
        'location_country'      => 'USA',
        'description'           => 'Commercial tower.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    $investment1 = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 2,
        'unit_price'       => 1000.00,
        'total_amount'     => 2000.00,
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);

    $receipt1 = UploadedFile::fake()->create('wire1.pdf', 100, 'application/pdf');
    $payment1 = app(SubmitOfflinePaymentAction::class)->execute($investment1, $investor, [
        'bank_name'            => 'Citibank',
        'account_number_last4' => '1122',
        'bank_reference'       => 'WIRE-CITI-001',
        'transfer_date'        => '2026-11-25',
    ], $receipt1);

    // Case 1: Admin Approves Payment 1
    $reviewAction = app(ReviewOfflinePaymentAction::class);
    $approvedPayment = $reviewAction->execute($payment1, true, $admin, 'Funds confirmed in operating account');

    expect($approvedPayment->fresh()->status)->toBe(PaymentStatus::VERIFIED)
        ->and($investment1->fresh()->status)->toBe(InvestmentStatus::ALLOTTED)
        ->and($approvedPayment->reviewed_by_id)->toBe($admin->id);

    $this->assertDatabaseHas('audit_logs', [
        'actor_id'    => $admin->id,
        'action'      => 'offline_payment_approved',
        'entity_id'   => $payment1->id,
    ]);

    // Case 2: Admin Rejects Payment 2 (invalid receipt) -> cancels investment and restores units
    $investment2 = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'currency'         => 'NGN',
        'units_count'      => 3,
        'unit_price'       => 1000.00,
        'total_amount'     => 3000.00,
        'status'           => InvestmentStatus::PENDING_PAYMENT,
    ]);
    // Simulate property had 10 - 3 = 7 available units
    $property->update(['available_units' => 7]);

    $receipt2 = UploadedFile::fake()->create('fake_wire.pdf', 100, 'application/pdf');
    $payment2 = app(SubmitOfflinePaymentAction::class)->execute($investment2, $investor, [
        'bank_name'            => 'Unknown Bank',
        'account_number_last4' => '0000',
        'bank_reference'       => 'WIRE-FAKE-999',
        'transfer_date'        => '2026-11-25',
    ], $receipt2);

    $rejectedPayment = $reviewAction->execute($payment2, false, $admin, 'Proof of payment cannot be traced.');

    expect($rejectedPayment->fresh()->status)->toBe(PaymentStatus::REJECTED)
        ->and($investment2->fresh()->status)->toBe(InvestmentStatus::CANCELLED)
        ->and($property->fresh()->available_units)->toBe(10); // Restored from 7 + 3 = 10!
});
