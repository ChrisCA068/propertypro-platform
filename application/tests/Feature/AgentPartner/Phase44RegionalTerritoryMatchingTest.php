<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Enums\TerritoryStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Agent\Models\AgentTerritory;
use App\Domains\Agent\Services\AgentTerritoryService;
use App\Domains\Agent\Services\RegionalAgentMatcherService;
use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\District;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use App\Domains\Property\Actions\CreatePropertyAction;
use App\Domains\Property\Actions\SchedulePropertyInspectionAction;
use App\Domains\Property\Actions\SubmitPropertyEnquiryAction;
use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyEnquiry;
use App\Domains\Property\Models\PropertyInspection;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
    $this->seed(GeographySeeder::class);
});

function createEligibleAgent(
    AgentStatus $agentStatus = AgentStatus::APPROVED,
    AccountStatus $accountStatus = AccountStatus::ACTIVE,
    bool $withAgentRole = true,
): array {
    $user = User::factory()->create([
        'account_status'    => $accountStatus,
        'email_verified_at' => now(),
    ]);

    if ($withAgentRole) {
        $user->assignRole('agent');
    }

    $profile = AgentProfile::create([
        'user_id'          => $user->id,
        'agency_name'      => 'Regional Agency ' . $user->id,
        'business_address' => '10 Victoria Island',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'agent_status'     => $agentStatus,
    ]);

    return [$user, $profile];
}

function createGeoProperty(array $geo = []): Property
{
    $admin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $admin->assignRole('admin');

    return app(CreatePropertyAction::class)->execute(array_merge([
        'title'            => 'Regional Test Property ' . uniqid(),
        'property_type'    => PropertyType::RESIDENTIAL->value,
        'investment_model' => InvestmentModel::WHOLE->value,
        'currency'         => 'NGN',
        'price_total'      => 75000000,
        'location_address' => '15 Admiralty Way',
        'location_city'    => 'Lekki',
        'location_state'   => 'Lagos',
        'description'      => 'Property for regional matching tests.',
        'status'           => PropertyStatus::ACTIVE->value,
    ], $geo), $admin);
}

it('preserves referral code and sponsor precedence over regional territory matching', function () {
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();

    [$regionalAgent, $regionalProfile] = createEligibleAgent();
    app(AgentTerritoryService::class)->assign($regionalProfile, [
        'country_id' => $ng->id,
        'state_id'   => $lagos->id,
        'lga_id'     => $etiOsa->id,
    ], null, true);

    [$referralAgent] = createEligibleAgent();
    $referralAgent->update(['referral_code' => 'REFAGENT1']);

    [$sponsorAgent] = createEligibleAgent();
    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
        'referred_by_id'    => $sponsorAgent->id,
    ]);

    $property = createGeoProperty([
        'country_id' => $ng->id,
        'state_id'   => $lagos->id,
        'lga_id'     => $etiOsa->id,
    ]);

    $action = app(SubmitPropertyEnquiryAction::class);

    // 1. Referral code beats regional match
    $refEnquiry = $action->execute($property, [
        'first_name'    => 'Ada',
        'last_name'     => 'Obi',
        'email'         => 'ada@example.com',
        'message'       => 'Interested via referral.',
        'referral_code' => 'REFAGENT1',
    ], $investor);

    expect($refEnquiry->assigned_agent_id)->toBe($referralAgent->id)
        ->and(AuditLog::where('entity_id', $refEnquiry->id)->where('action', 'enquiry.created')->first()->new_values['assignment_source'])->toBe('referral');

    // 2. Authenticated sponsor beats regional match when no referral code
    $sponsorEnquiry = $action->execute($property, [
        'first_name' => 'Bola',
        'last_name'  => 'Ade',
        'email'      => 'bola@example.com',
        'message'    => 'Interested via sponsor.',
    ], $investor);

    expect($sponsorEnquiry->assigned_agent_id)->toBe($sponsorAgent->id)
        ->and(AuditLog::where('entity_id', $sponsorEnquiry->id)->where('action', 'enquiry.created')->first()->new_values['assignment_source'])->toBe('sponsor');
});

it('ranks by geographic specificity, primary territory, and deterministic tie-breaker with parent fields populated', function () {
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $lekki = Locality::where('state_id', $lagos->id)->whereHas('districts')->whereHas('lgas')->with('lgas')->firstOrFail();
    $etiOsa = $lekki->lgas->first();
    $district = District::where('locality_id', $lekki->id)->firstOrFail();

    [$stateAgent, $stateProfile] = createEligibleAgent();
    [$lgaAgent, $lgaProfile] = createEligibleAgent();
    [$districtAgent1, $districtProfile1] = createEligibleAgent();
    [$districtAgent2, $districtProfile2] = createEligibleAgent();

    $territoryService = app(AgentTerritoryService::class);
    $territoryService->assign($stateProfile, ['country_id' => $ng->id, 'state_id' => $lagos->id], null, true);
    $territoryService->assign($lgaProfile, ['country_id' => $ng->id, 'state_id' => $lagos->id, 'lga_id' => $etiOsa->id], null, true);

    // Parent-populated district territories: Agent 2 is primary, Agent 1 is non-primary
    $territoryService->assign($districtProfile1, [
        'country_id'  => $ng->id,
        'state_id'    => $lagos->id,
        'lga_id'      => $etiOsa->id,
        'locality_id' => $lekki->id,
        'district_id' => $district->id,
    ], null, false);

    $territoryService->assign($districtProfile2, [
        'country_id'  => $ng->id,
        'state_id'    => $lagos->id,
        'lga_id'      => $etiOsa->id,
        'locality_id' => $lekki->id,
        'district_id' => $district->id,
    ], null, true);

    $property = createGeoProperty([
        'country_id'  => $ng->id,
        'state_id'    => $lagos->id,
        'lga_id'      => $etiOsa->id,
        'locality_id' => $lekki->id,
        'district_id' => $district->id,
    ]);

    // District beats LGA/State, and primary districtAgent2 beats non-primary districtAgent1
    $match = app(RegionalAgentMatcherService::class)->matchForProperty($property);
    expect($match)->not->toBeNull()
        ->and($match['user']->id)->toBe($districtAgent2->id)
        ->and($match['specificity'])->toBe(5);

    // If both are primary at equal specificity, deterministic lowest agent_profile_id wins
    $territoryService->setPrimary($districtProfile1->territories()->firstOrFail());
    $match2 = app(RegionalAgentMatcherService::class)->matchForProperty($property);
    expect($match2['user']->id)->toBe($districtAgent1->id);

    // Narrow district/LGA territories must NOT match a different LGA property in Lagos State
    $otherLga = Lga::where('state_id', $lagos->id)->where('id', '!=', $etiOsa->id)->firstOrFail();
    $ikejaProperty = createGeoProperty([
        'country_id' => $ng->id,
        'state_id'   => $lagos->id,
        'lga_id'     => $otherLga->id,
    ]);
    $ikejaMatch = app(RegionalAgentMatcherService::class)->matchForProperty($ikejaProperty);
    expect($ikejaMatch['user']->id)->toBe($stateAgent->id)
        ->and($ikejaMatch['specificity'])->toBe(2);
});

it('enforces all four agent eligibility conditions and excludes ineligible candidates', function () {
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $territoryService = app(AgentTerritoryService::class);

    [, $suspendedProfile] = createEligibleAgent(AgentStatus::SUSPENDED, AccountStatus::ACTIVE, true);
    [, $inactiveAccountProfile] = createEligibleAgent(AgentStatus::APPROVED, AccountStatus::SUSPENDED, true);
    [, $noRoleProfile] = createEligibleAgent(AgentStatus::APPROVED, AccountStatus::ACTIVE, false);
    [, $suspendedTerritoryProfile] = createEligibleAgent(AgentStatus::APPROVED, AccountStatus::ACTIVE, true);

    $territoryService->assign($suspendedProfile, ['country_id' => $ng->id, 'state_id' => $lagos->id]);
    $territoryService->assign($inactiveAccountProfile, ['country_id' => $ng->id, 'state_id' => $lagos->id]);
    $territoryService->assign($noRoleProfile, ['country_id' => $ng->id, 'state_id' => $lagos->id]);
    $territoryService->assign($suspendedTerritoryProfile, ['country_id' => $ng->id, 'state_id' => $lagos->id], null, false, TerritoryStatus::SUSPENDED);

    $property = createGeoProperty(['country_id' => $ng->id, 'state_id' => $lagos->id]);

    expect(app(RegionalAgentMatcherService::class)->matchForProperty($property))->toBeNull();
});

it('handles automatic inspection matching in PENDING status and no-match fallback', function () {
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $fct = State::where('name', 'FCT')->firstOrFail();

    [$lagosAgent, $lagosProfile] = createEligibleAgent();
    app(AgentTerritoryService::class)->assign($lagosProfile, ['country_id' => $ng->id, 'state_id' => $lagos->id], null, true);

    $investor = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $investor->assignRole('investor');

    $lagosProperty = createGeoProperty(['country_id' => $ng->id, 'state_id' => $lagos->id]);
    $fctProperty = createGeoProperty(['country_id' => $ng->id, 'state_id' => $fct->id]);

    // Matched inspection gets assigned_guide_id while staying PENDING
    $matchedInspection = app(SchedulePropertyInspectionAction::class)->execute($lagosProperty, $investor, [
        'inspection_date' => now()->addDays(2)->toDateString(),
        'time_slot'       => '10:00 AM',
    ]);

    expect($matchedInspection->assigned_guide_id)->toBe($lagosAgent->id)
        ->and($matchedInspection->status)->toBe(InspectionStatus::PENDING);

    // Unmatched inspection remains unassigned in PENDING status
    $unmatchedInspection = app(SchedulePropertyInspectionAction::class)->execute($fctProperty, $investor, [
        'inspection_date' => now()->addDays(3)->toDateString(),
        'time_slot'       => '02:00 PM',
    ]);

    expect($unmatchedInspection->assigned_guide_id)->toBeNull()
        ->and($unmatchedInspection->status)->toBe(InspectionStatus::PENDING);

    // Unmatched enquiry remains unassigned and logs pending_regional_assignment
    $unmatchedEnquiry = app(SubmitPropertyEnquiryAction::class)->execute($fctProperty, [
        'first_name' => 'Chidi',
        'last_name'  => 'Okafor',
        'email'      => 'chidi@example.com',
        'message'    => 'FCT enquiry.',
    ], $investor);

    expect($unmatchedEnquiry->assigned_agent_id)->toBeNull()
        ->and(AuditLog::where('entity_id', $unmatchedEnquiry->id)->where('action', 'enquiry.pending_regional_assignment')->exists())->toBeTrue();
});

it('supports transactional manual enquiry assignment with duplicate protection and admin/agent isolation', function () {
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $fct = State::where('name', 'FCT')->firstOrFail();

    $admin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $admin->assignRole('admin');

    [$agent, $agentProfile] = createEligibleAgent();
    [$otherAgent] = createEligibleAgent();
    [, $unapprovedProfile] = createEligibleAgent(AgentStatus::SUSPENDED);

    $fctProperty = createGeoProperty(['country_id' => $ng->id, 'state_id' => $fct->id]);
    $enquiry = app(SubmitPropertyEnquiryAction::class)->execute($fctProperty, [
        'first_name' => 'Kemi',
        'last_name'  => 'Balogun',
        'email'      => 'kemi@example.com',
        'message'    => 'Looking for details.',
    ]);

    // Admin unassigned filter shows the pending enquiry
    $this->actingAs($admin)
        ->get(route('admin.enquiries.index', ['assignment' => 'unassigned']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Enquiries/Index')
            ->has('enquiries.data', 1)
            ->where('enquiries.data.0.id', $enquiry->id)
        );

    // Reject assigning an unapproved agent
    $this->actingAs($admin)
        ->patch(route('admin.enquiries.assign', $enquiry->uuid), [
            'assigned_agent_id' => $unapprovedProfile->user_id,
        ])
        ->assertSessionHasErrors('assigned_agent_id');

    // Valid manual assignment succeeds and records AuditLog
    $this->actingAs($admin)
        ->patch(route('admin.enquiries.assign', $enquiry->uuid), [
            'assigned_agent_id' => $agent->id,
            'admin_notes'       => 'Assigned to Abuja desk.',
        ])
        ->assertRedirect();

    expect($enquiry->fresh()->assigned_agent_id)->toBe($agent->id)
        ->and(AuditLog::where('entity_id', $enquiry->id)->where('action', 'enquiry.agent_assigned')->count())->toBe(1);

    // Repeated identical assignment does not create a duplicate AuditLog entry
    $this->actingAs($admin)
        ->patch(route('admin.enquiries.assign', $enquiry->uuid), [
            'assigned_agent_id' => $agent->id,
            'admin_notes'       => 'Assigned to Abuja desk.',
        ])
        ->assertRedirect();

    expect(AuditLog::where('entity_id', $enquiry->id)->where('action', 'enquiry.agent_assigned')->count())->toBe(1);

    // Agent dashboard isolates leads & inspections per agent
    $investor = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    app(AgentTerritoryService::class)->assign($agentProfile, ['country_id' => $ng->id, 'state_id' => $fct->id], null, true);
    app(SchedulePropertyInspectionAction::class)->execute($fctProperty, $investor, [
        'inspection_date' => now()->addDays(2)->toDateString(),
        'time_slot'       => '11:00 AM',
    ]);

    $this->actingAs($agent)
        ->get(route('agent.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Agent/Dashboard')
            ->where('assignedLeadsCount', 1)
            ->where('assignedInspectionsCount', 1)
        );

    $this->actingAs($otherAgent)
        ->get(route('agent.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Agent/Dashboard')
            ->where('assignedLeadsCount', 0)
            ->where('assignedInspectionsCount', 0)
        );
});

it('matches Locality, LGA, and Country specificity levels and rejects multi-LGA locality conflicts without inference', function () {
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $fct = State::where('name', 'FCT')->firstOrFail();

    $locality = Locality::where('state_id', $lagos->id)->whereHas('lgas')->with('lgas')->firstOrFail();
    $primaryLga = $locality->lgas->first();
    $otherLga = Lga::where('state_id', $lagos->id)->where('id', '!=', $primaryLga->id)->firstOrFail();

    $territoryService = app(AgentTerritoryService::class);

    // 1. Country-level match (specificity 1)
    [$countryAgent, $countryProfile] = createEligibleAgent();
    $territoryService->assign($countryProfile, ['country_id' => $ng->id], null, true);

    $fctProperty = createGeoProperty(['country_id' => $ng->id, 'state_id' => $fct->id]);
    $countryMatch = app(RegionalAgentMatcherService::class)->matchForProperty($fctProperty);
    expect($countryMatch)->not->toBeNull()
        ->and($countryMatch['user']->id)->toBe($countryAgent->id)
        ->and($countryMatch['specificity'])->toBe(1);

    // 2. LGA-level match (specificity 3) beats Country (1)
    [$lgaAgent, $lgaProfile] = createEligibleAgent();
    $territoryService->assign($lgaProfile, ['country_id' => $ng->id, 'state_id' => $lagos->id, 'lga_id' => $primaryLga->id], null, true);

    $lgaProperty = createGeoProperty(['country_id' => $ng->id, 'state_id' => $lagos->id, 'lga_id' => $primaryLga->id]);
    $lgaMatch = app(RegionalAgentMatcherService::class)->matchForProperty($lgaProperty);
    expect($lgaMatch)->not->toBeNull()
        ->and($lgaMatch['user']->id)->toBe($lgaAgent->id)
        ->and($lgaMatch['specificity'])->toBe(3);

    // 3. Locality-level match (specificity 4) beats LGA (3)
    [$localityAgent, $localityProfile] = createEligibleAgent();
    $territoryService->assign($localityProfile, [
        'country_id'  => $ng->id,
        'state_id'    => $lagos->id,
        'lga_id'      => $primaryLga->id,
        'locality_id' => $locality->id,
    ], null, true);

    $localityProperty = createGeoProperty([
        'country_id'  => $ng->id,
        'state_id'    => $lagos->id,
        'lga_id'      => $primaryLga->id,
        'locality_id' => $locality->id,
    ]);
    $localityMatch = app(RegionalAgentMatcherService::class)->matchForProperty($localityProperty);
    expect($localityMatch)->not->toBeNull()
        ->and($localityMatch['user']->id)->toBe($localityAgent->id)
        ->and($localityMatch['specificity'])->toBe(4);

    // 4. Multi-LGA conflict: link locality to a second LGA so it is a genuine multi-LGA locality;
    //    property in same locality but different LGA must NOT match localityAgent (or infer LGA)
    \Illuminate\Support\Facades\DB::table('locality_lga')->insertOrIgnore([
        'locality_id' => $locality->id,
        'lga_id'      => $otherLga->id,
    ]);
    $conflictProperty = createGeoProperty([
        'country_id'  => $ng->id,
        'state_id'    => $lagos->id,
        'lga_id'      => $otherLga->id,
        'locality_id' => $locality->id,
    ]);
    $conflictMatch = app(RegionalAgentMatcherService::class)->matchForProperty($conflictProperty);
    expect($conflictMatch['user']->id)->toBe($countryAgent->id)
        ->and($conflictMatch['specificity'])->toBe(1);
});

it('breaks ties across multiple territories for the same agent by lowest territory id', function () {
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();
    $locality = Locality::where('state_id', $lagos->id)->whereHas('lgas', fn ($q) => $q->where('lgas.id', $etiOsa->id))->firstOrFail();

    [$agent, $profile] = createEligibleAgent();
    $territoryService = app(AgentTerritoryService::class);

    // Two non-primary Locality-level territories for the same agent matching the same locality (one without lga_id, one with lga_id)
    $firstTerritory = $territoryService->assign($profile, [
        'country_id'  => $ng->id,
        'state_id'    => $lagos->id,
        'locality_id' => $locality->id,
    ], null, false);

    $secondTerritory = $territoryService->assign($profile, [
        'country_id'  => $ng->id,
        'state_id'    => $lagos->id,
        'lga_id'      => $etiOsa->id,
        'locality_id' => $locality->id,
    ], null, false);

    $property = createGeoProperty([
        'country_id'  => $ng->id,
        'state_id'    => $lagos->id,
        'lga_id'      => $etiOsa->id,
        'locality_id' => $locality->id,
    ]);

    $match = app(RegionalAgentMatcherService::class)->matchForProperty($property);
    expect($match)->not->toBeNull()
        ->and($match['territory']->id)->toBe(min($firstTerritory->id, $secondTerritory->id));
});

it('enforces admin-only authorization on enquiries and inspections and filters unassigned inspections', function () {
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $fct = State::where('name', 'FCT')->firstOrFail();

    $admin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $admin->assignRole('admin');

    $investor = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $investor->assignRole('investor');

    [$agent, $agentProfile] = createEligibleAgent();
    app(AgentTerritoryService::class)->assign($agentProfile, ['country_id' => $ng->id, 'state_id' => $lagos->id], null, true);

    $lagosProperty = createGeoProperty(['country_id' => $ng->id, 'state_id' => $lagos->id]);
    $fctProperty = createGeoProperty(['country_id' => $ng->id, 'state_id' => $fct->id]);

    $enquiry = app(SubmitPropertyEnquiryAction::class)->execute($fctProperty, [
        'first_name' => 'Tunde',
        'last_name'  => 'Bakare',
        'email'      => 'tunde@example.com',
        'message'    => 'Authorization test.',
    ]);

    // Both investor and agent receive 403 on all three admin routes
    foreach ([$investor, $agent] as $nonAdmin) {
        $this->actingAs($nonAdmin)->get(route('admin.enquiries.index'))->assertForbidden();
        $this->actingAs($nonAdmin)->patch(route('admin.enquiries.assign', $enquiry->uuid), ['assigned_agent_id' => $agent->id])->assertForbidden();
        $this->actingAs($nonAdmin)->get(route('admin.inspections.index'))->assertForbidden();
    }

    // Create 1 matched inspection (Lagos) and 1 unmatched inspection (FCT)
    app(SchedulePropertyInspectionAction::class)->execute($lagosProperty, $investor, [
        'inspection_date' => now()->addDays(2)->toDateString(),
        'time_slot'       => '10:00 AM',
    ]);
    $unassignedInspection = app(SchedulePropertyInspectionAction::class)->execute($fctProperty, $investor, [
        'inspection_date' => now()->addDays(3)->toDateString(),
        'time_slot'       => '02:00 PM',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.inspections.index', ['assignment' => 'unassigned']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Inspections/Index')
            ->has('inspections.data', 1)
            ->where('inspections.data.0.id', $unassignedInspection->id)
            ->where('inspections.data.0.assigned_guide_id', null)
        );
});
