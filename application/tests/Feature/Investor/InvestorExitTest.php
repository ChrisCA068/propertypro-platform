<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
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

test('investor can view exits console and submit exit request for own allotted investment', function () {
    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investor->assignRole('investor');

    KycProfile::create([
        'user_id'    => $investor->id,
        'kyc_status' => KycStatus::APPROVED,
    ]);

    $otherInvestor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $otherInvestor->assignRole('investor');

    KycProfile::create([
        'user_id'    => $otherInvestor->id,
        'kyc_status' => KycStatus::APPROVED,
    ]);

    $property = Property::create([
        'uuid'                              => (string) Str::uuid(),
        'title'                             => 'Banana Island Villa',
        'slug'                              => 'banana-island-villa',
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
        'location_address'                  => 'Banana Island',
        'location_city'                     => 'Lagos',
        'location_state'                    => 'Lagos',
        'location_country'                  => 'Nigeria',
        'description'                       => 'Prime villa.',
        'created_by_id'                     => $investor->id,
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

    // Investor can view exits console
    $this->actingAs($investor)
        ->get(route('investor.exits.index'))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Investor/Exits')
            ->has('investments', 1)
            ->where('investments.0.can_request_exit', true)
        );

    // Other investor cannot request exit on someone else's investment
    $this->actingAs($otherInvestor)
        ->post(route('investor.exits.request', $investment->uuid))
        ->assertStatus(403);

    // Owner can submit exit request
    $this->actingAs($investor)
        ->post(route('investor.exits.request', $investment->uuid), ['reason' => 'Portfolio rebalancing'])
        ->assertRedirect()
        ->assertSessionHas('success');
});
