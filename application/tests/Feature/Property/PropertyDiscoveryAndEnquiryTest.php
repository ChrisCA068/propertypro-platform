<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Property\Actions\SubmitPropertyEnquiryAction;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Services\PropertyDiscoveryService;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
});

test('property discovery service filters active properties by faceted criteria', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    // Property 1: Active Fractional in Austin
    $prop1 = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Downtown Austin Lofts',
        'slug'                  => 'downtown-austin-lofts',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'USD',
        'price_total'           => 1000000.00,
        'price_per_unit'        => 500.00,
        'total_units'           => 2000,
        'available_units'       => 1500,
        'min_investment_amount' => 500.00,
        'location_address'      => '100 Congress Ave',
        'location_city'         => 'Austin',
        'location_state'        => 'TX',
        'location_country'      => 'USA',
        'description'           => 'Luxury fractional residential apartments in central Austin.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    // Property 2: Draft property (should not be in public search)
    $prop2 = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Upcoming Dallas Office Park',
        'slug'                  => 'upcoming-dallas-office-park',
        'property_type'         => PropertyType::COMMERCIAL,
        'investment_model'      => InvestmentModel::WHOLE,
        'status'                => PropertyStatus::DRAFT,
        'currency'              => 'USD',
        'price_total'           => 5000000.00,
        'min_investment_amount' => 100000.00,
        'location_address'      => '200 Elm St',
        'location_city'         => 'Dallas',
        'location_state'        => 'TX',
        'location_country'      => 'USA',
        'description'           => 'Commercial office park syndication.',
        'created_by_id'         => $admin->id,
    ]);

    $discovery = app(PropertyDiscoveryService::class);

    // Public search excludes draft properties
    $results = $discovery->search();
    expect($results->total())->toBe(1)
        ->and($results->first()->id)->toBe($prop1->id);

    // Search by city
    $austinResults = $discovery->search(['city' => 'Austin']);
    expect($austinResults->total())->toBe(1);

    $dallasResults = $discovery->search(['city' => 'Dallas']);
    expect($dallasResults->total())->toBe(0); // Dallas is draft
});

test('prospect enquiry auto-attributes to referring approved agent', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $agentUser = User::factory()->create(['referral_code' => 'AGENT123']);
    $agentUser->assignRole('agent');
    AgentProfile::create([
        'user_id'      => $agentUser->id,
        'agency_name'  => 'Texas Elite Realty',
        'agent_status' => AgentStatus::APPROVED,
    ]);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Highland Park Villas',
        'slug'                  => 'highland-park-villas',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'USD',
        'price_total'           => 800000.00,
        'price_per_unit'        => 400.00,
        'min_investment_amount' => 400.00,
        'location_address'      => '500 Oak St',
        'location_city'         => 'Dallas',
        'location_state'        => 'TX',
        'location_country'      => 'USA',
        'description'           => 'Residential villas.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    $action = app(SubmitPropertyEnquiryAction::class);

    // Prospect submits with referral code
    $enquiry = $action->execute($property, [
        'first_name'    => 'Sarah',
        'last_name'     => 'Connor',
        'email'         => 'sarah@example.com',
        'phone'         => '+15559876543',
        'message'       => 'I want to invest in 10 units.',
        'referral_code' => 'AGENT123',
    ]);

    expect($enquiry->assigned_agent_id)->toBe($agentUser->id)
        ->and($enquiry->first_name)->toBe('Sarah')
        ->and($enquiry->property_id)->toBe($property->id);
});

test('prospect enquiry does not attribute to investor referral code', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    // Regular investor with referral code
    $investor = User::factory()->create(['referral_code' => 'INVEST99']);
    $investor->assignRole('investor');

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Harbor Heights',
        'slug'                  => 'harbor-heights',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'USD',
        'price_total'           => 500000.00,
        'price_per_unit'        => 250.00,
        'min_investment_amount' => 250.00,
        'location_address'      => '1 Ocean Way',
        'location_city'         => 'Miami',
        'location_state'        => 'FL',
        'location_country'      => 'USA',
        'description'           => 'Coastal apartments.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    $action = app(SubmitPropertyEnquiryAction::class);

    // Prospect submits with investor code
    $enquiry = $action->execute($property, [
        'first_name'    => 'Kyle',
        'last_name'     => 'Reese',
        'email'         => 'kyle@example.com',
        'message'       => 'Information request.',
        'referral_code' => 'INVEST99',
    ]);

    // Investors do NOT receive enquiry lead assignment
    expect($enquiry->assigned_agent_id)->toBeNull();
});
