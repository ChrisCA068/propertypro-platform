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

test('admin can view executive reports export formula-safe csvs and print report while non-admins are forbidden', function () {
    $admin = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $admin->assignRole('admin');

    $investor = User::factory()->create([
        'name'              => '=SUM(1,2) Investor',
        'first_name'        => '=SUM(1,2)',
        'last_name'         => 'Investor',
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investor->assignRole('investor');

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Ikoyi Analytics Tower',
        'slug'                              => 'ikoyi-analytics-tower',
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
        'location_address'                  => 'Ikoyi',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Analytics asset.',
        'created_by_id'                     => $admin->id,
    ]);

    Investment::create([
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

    // Non-admin cannot access executive reports
    $this->actingAs($investor)->get(route('admin.reports.index'))->assertStatus(403);
    $this->actingAs($investor)->get(route('admin.reports.export', ['dataset' => 'investments']))->assertStatus(403);

    // Admin views executive reports
    $this->actingAs($admin)
        ->get(route('admin.reports.index'))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Reports/Index')
            ->where('kpis.allotted_capital', 2000000)
            ->where('kpis.allotted_count', 1)
            ->has('propertyBreakdown', 1)
        );

    // CSV export with formula neutralization
    $csvResponse = $this->actingAs($admin)->get(route('admin.reports.export', ['dataset' => 'investments']));
    $csvResponse->assertStatus(200);
    $csvResponse->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($csvResponse->streamedContent())->toContain("'=SUM(1,2) Investor")
        ->and($csvResponse->streamedContent())->toContain('2000000.00');

    // Print view
    $this->actingAs($admin)
        ->get(route('admin.reports.print'))
        ->assertStatus(200)
        ->assertSee('PropertyPro Executive Financial Report')
        ->assertSee('Ikoyi Analytics Tower');
});
