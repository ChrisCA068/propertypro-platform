<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Investment\Enums\InstalmentStatus;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Models\User;
use App\Notifications\InstalmentReminderNotification;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

test('instalment reminder command notifies upcoming and overdue instalments idempotently and skips paid or pending verification', function () {
    Notification::fake();

    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investor->assignRole('investor');

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Victoria Reminder Suites',
        'slug'                              => 'victoria-reminder-suites',
        'property_type'                     => PropertyType::RESIDENTIAL,
        'investment_model'                  => InvestmentModel::FRACTIONAL,
        'ownership_structure'               => OwnershipStructure::DIRECT_DEED_OF_ASSIGNMENT,
        'total_legal_ownership_percent'     => 100.000000,
        'allocated_legal_ownership_percent' => 0.000000,
        'legal_clearance_status'            => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'status'                            => PropertyStatus::ACTIVE,
        'currency'                          => 'NGN',
        'price_total'                       => 10000000.00,
        'price_per_unit'                    => 1000000.00,
        'total_units'                       => 10,
        'available_units'                   => 10,
        'min_investment_amount'             => 1000000.00,
        'supports_instalments'              => true,
        'location_address'                  => 'Adeola Odeku, VI',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Reminder test asset.',
        'created_by_id'                     => $investor->id,
    ]);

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

    $overdueInst = Instalment::create([
        'uuid'              => (string) Str::uuid(),
        'investment_id'     => $investment->id,
        'instalment_number' => 1,
        'currency'          => 'NGN',
        'amount_due'        => 250000.00,
        'amount_paid'       => 0.00,
        'status'            => InstalmentStatus::PENDING,
        'due_date'          => now()->subDays(2)->toDateString(),
    ]);

    $upcomingInst = Instalment::create([
        'uuid'              => (string) Str::uuid(),
        'investment_id'     => $investment->id,
        'instalment_number' => 2,
        'currency'          => 'NGN',
        'amount_due'        => 250000.00,
        'amount_paid'       => 0.00,
        'status'            => InstalmentStatus::PENDING,
        'due_date'          => now()->addDays(2)->toDateString(),
    ]);

    // Paid instalment: must be skipped
    Instalment::create([
        'uuid'              => (string) Str::uuid(),
        'investment_id'     => $investment->id,
        'instalment_number' => 3,
        'currency'          => 'NGN',
        'amount_due'        => 250000.00,
        'amount_paid'       => 250000.00,
        'status'            => InstalmentStatus::PAID,
        'due_date'          => now()->subDays(10)->toDateString(),
        'paid_at'           => now()->subDays(10),
    ]);

    // Pending verification offline payment instalment: must be skipped
    $verifyingInst = Instalment::create([
        'uuid'              => (string) Str::uuid(),
        'investment_id'     => $investment->id,
        'instalment_number' => 4,
        'currency'          => 'NGN',
        'amount_due'        => 250000.00,
        'amount_paid'       => 0.00,
        'status'            => InstalmentStatus::PENDING,
        'due_date'          => now()->subDay()->toDateString(),
    ]);

    Payment::create([
        'uuid'                 => (string) Str::uuid(),
        'investment_id'        => $investment->id,
        'instalment_id'        => $verifyingInst->id,
        'user_id'              => $investor->id,
        'method'               => PaymentMethod::OFFLINE_BANK_TRANSFER,
        'currency'             => 'NGN',
        'amount'               => 250000.00,
        'status'               => PaymentStatus::PENDING_VERIFICATION,
        'idempotency_key'      => hash('sha256', 'reminder-test-pending'),
        'bank_name'            => 'GTBank',
        'account_number_last4' => '1111',
        'bank_reference'       => 'REF-VERIFY-1',
        'transfer_date'        => now()->toDateString(),
    ]);

    $this->artisan('instalments:send-reminders')->assertSuccessful();

    expect($overdueInst->fresh()->status)->toBe(InstalmentStatus::OVERDUE);

    Notification::assertSentToTimes($investor, InstalmentReminderNotification::class, 2);
});
