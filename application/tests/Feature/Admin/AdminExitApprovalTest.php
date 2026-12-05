<?php

use App\Domains\Auth\Enums\AccountStatus;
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

test('admin can view exit approvals and transition allotted investment to exited while non-admins are forbidden', function () {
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
        'title'                             => 'Eko Atlantic Tower',
        'slug'                              => 'eko-atlantic-tower',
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
        'location_address'                  => 'Eko Atlantic',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Oceanfront tower.',
        'created_by_id'                     => $admin->id,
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

    // Non-admin is forbidden
    $this->actingAs($investor)->get(route('admin.exits.index'))->assertStatus(403);
    $this->actingAs($investor)->post(route('admin.exits.approve', $investment->uuid))->assertStatus(403);

    // Admin views exit approvals
    $this->actingAs($admin)
        ->get(route('admin.exits.index'))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Exits/Index')
            ->has('investments', 1)
            ->where('investments.0.can_approve', true)
        );

    // Admin approves exit
    $this->actingAs($admin)
        ->post(route('admin.exits.approve', $investment->uuid))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($investment->fresh()->status)->toBe(InvestmentStatus::EXITED);
});
