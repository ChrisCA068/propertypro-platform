<?php

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Investment\Enums\InstalmentStatus;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Instalment;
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

test('admin can bulk update unpaid instalment schedules with audit logging while paid instalments remain immutable', function () {
    $admin = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $admin->assignRole('admin');

    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investor->assignRole('investor');

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Bulk Schedule Estate',
        'slug'                              => 'bulk-schedule-estate',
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
        'location_address'                  => 'Ikoyi',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Test.',
        'created_by_id'                     => $admin->id,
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

    $paidInst = Instalment::create([
        'uuid'              => (string) Str::uuid(),
        'investment_id'     => $investment->id,
        'instalment_number' => 1,
        'currency'          => 'NGN',
        'amount_due'        => 500000.00,
        'amount_paid'       => 500000.00,
        'status'            => InstalmentStatus::PAID,
        'due_date'          => '2026-12-01',
        'paid_at'           => now(),
    ]);

    $pendingInst = Instalment::create([
        'uuid'              => (string) Str::uuid(),
        'investment_id'     => $investment->id,
        'instalment_number' => 2,
        'currency'          => 'NGN',
        'amount_due'        => 500000.00,
        'amount_paid'       => 0.00,
        'status'            => InstalmentStatus::PENDING,
        'due_date'          => '2026-12-15',
    ]);

    // Investor cannot bulk update
    $this->actingAs($investor)
        ->patch(route('admin.instalments.bulk_update'), [
            'instalment_uuids' => [$pendingInst->uuid],
            'due_date'         => '2027-01-15',
        ])
        ->assertStatus(403);

    // Admin bulk-updates both paid and pending: only pending should be modified
    $this->actingAs($admin)
        ->patch(route('admin.instalments.bulk_update'), [
            'instalment_uuids' => [$paidInst->uuid, $pendingInst->uuid],
            'due_date'         => '2027-01-20',
            'status'           => InstalmentStatus::OVERDUE->value,
            'notes'            => 'Extended grace period',
        ])
        ->assertRedirect();

    expect($paidInst->fresh()->status)->toBe(InstalmentStatus::PAID)
        ->and($paidInst->fresh()->due_date->toDateString())->toBe('2026-12-01')
        ->and($pendingInst->fresh()->status)->toBe(InstalmentStatus::OVERDUE)
        ->and($pendingInst->fresh()->due_date->toDateString())->toBe('2027-01-20')
        ->and($pendingInst->fresh()->notes)->toBe('Extended grace period')
        ->and(AuditLog::where('action', 'instalment.bulk_updated')->where('entity_id', $pendingInst->id)->count())->toBe(1)
        ->and(AuditLog::where('action', 'instalment.bulk_updated')->where('entity_id', $paidInst->id)->count())->toBe(0);
});
