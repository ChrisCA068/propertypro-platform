<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Enums\TerritoryStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Agent\Models\AgentTerritory;
use App\Domains\Audit\Models\AuditLog;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use App\Domains\Partner\Enums\PartnerMemberRole;
use App\Domains\Partner\Enums\PartnerMemberStatus;
use App\Domains\Partner\Enums\PartnerType;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Models\Partner;
use App\Domains\Partner\Models\PartnerUser;
use App\Models\User;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(GeographySeeder::class);
});

it('validates and persists optional geographic FKs on agent onboarding resubmission', function () {
    $agentUser = User::factory()->create();
    $agentUser->assignRole('agent');

    $profile = AgentProfile::create([
        'user_id'          => $agentUser->id,
        'agency_name'      => 'Coastal Realty',
        'business_address' => '10 Admiralty Way',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'agent_status'     => AgentStatus::CORRECTION_REQUIRED,
    ]);

    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $ikeja = Lga::where('state_id', $lagos->id)->where('name', 'Ikeja')->firstOrFail();
    $lekki = Locality::where('state_id', $lagos->id)->where('name', 'Lekki')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();

    // Invalid hierarchy rejected cleanly
    $this->actingAs($agentUser)
        ->post(route('agent.onboarding.resubmit'), [
            'agency_name'      => 'Coastal Realty',
            'business_address' => '10 Admiralty Way',
            'city'             => 'Lagos',
            'state'            => 'Lagos',
            'country'          => 'Nigeria',
            'country_id'       => $ng->id,
            'state_id'         => $lagos->id,
            'lga_id'           => $ikeja->id,
            'locality_id'      => $lekki->id,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['geography']);

    // Valid hierarchy persisted and status moved to PENDING_REVIEW
    $this->actingAs($agentUser)
        ->post(route('agent.onboarding.resubmit'), [
            'agency_name'      => 'Coastal Realty',
            'business_address' => '10 Admiralty Way',
            'city'             => 'Lagos',
            'state'            => 'Lagos',
            'country'          => 'Nigeria',
            'country_id'       => $ng->id,
            'state_id'         => $lagos->id,
            'lga_id'           => $etiOsa->id,
            'locality_id'      => $lekki->id,
        ])
        ->assertRedirect(route('agent.onboarding'))
        ->assertSessionHasNoErrors();

    $profile->refresh();
    expect($profile->agent_status)->toBe(AgentStatus::PENDING_REVIEW)
        ->and($profile->locality_id)->toBe($lekki->id);
});

it('enforces assign_agent_territories permission and manages agent territories via HTTP', function () {
    $compliance = User::factory()->create();
    $compliance->assignRole('compliance_officer');

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $agentUser = User::factory()->create();
    $profile = AgentProfile::create(['user_id' => $agentUser->id, 'agent_status' => AgentStatus::APPROVED]);

    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $fct = State::where('name', 'FCT')->firstOrFail();

    // Compliance officer lacks assign_agent_territories
    $this->actingAs($compliance)
        ->post(route('admin.agents.territories.store', $profile->id), [
            'country_id' => $ng->id,
            'state_id'   => $lagos->id,
        ])
        ->assertForbidden();

    // Admin assigns primary Lagos territory and secondary FCT territory
    $this->actingAs($admin)
        ->post(route('admin.agents.territories.store', $profile->id), [
            'country_id' => $ng->id,
            'state_id'   => $lagos->id,
            'is_primary' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    // Duplicate assignment rejected cleanly
    $this->actingAs($admin)
        ->post(route('admin.agents.territories.store', $profile->id), [
            'country_id' => $ng->id,
            'state_id'   => $lagos->id,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['geography']);

    $this->actingAs($admin)
        ->post(route('admin.agents.territories.store', $profile->id), [
            'country_id' => $ng->id,
            'state_id'   => $fct->id,
            'is_primary' => false,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $lagosTerritory = AgentTerritory::where('agent_profile_id', $profile->id)->where('state_id', $lagos->id)->firstOrFail();
    $fctTerritory = AgentTerritory::where('agent_profile_id', $profile->id)->where('state_id', $fct->id)->firstOrFail();

    // Switch primary to FCT and suspend Lagos
    $this->actingAs($admin)
        ->patch(route('admin.agents.territories.primary', [$profile->id, $fctTerritory->id]))
        ->assertRedirect();
    $this->actingAs($admin)
        ->patch(route('admin.agents.territories.suspend', [$profile->id, $lagosTerritory->id]))
        ->assertRedirect();

    expect($fctTerritory->fresh()->is_primary)->toBeTrue()
        ->and($lagosTerritory->fresh()->is_primary)->toBeFalse()
        ->and($lagosTerritory->fresh()->status)->toBe(TerritoryStatus::SUSPENDED)
        ->and(AuditLog::where('action', 'agent.territory.assigned')->exists())->toBeTrue();
});

it('enforces manage_partners permission, partner verification, and membership CRUD', function () {
    $investor = User::factory()->create();
    $investor->assignRole('investor');

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $member = User::factory()->create();
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();

    $this->actingAs($investor)->get(route('admin.partners.index'))->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.partners.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Admin/Partners/Index'));

    // Create partner
    $this->actingAs($admin)
        ->post(route('admin.partners.store'), [
            'name'         => 'Lekki Capital Developers',
            'partner_type' => PartnerType::DEVELOPER->value,
            'country_id'   => $ng->id,
            'state_id'     => $lagos->id,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $partner = Partner::where('name', 'Lekki Capital Developers')->firstOrFail();

    // Verify partner
    $this->actingAs($admin)
        ->patch(route('admin.partners.verify', $partner->id), [
            'verification_status' => PartnerVerificationStatus::VERIFIED->value,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($partner->fresh()->verification_status)->toBe(PartnerVerificationStatus::VERIFIED)
        ->and($partner->fresh()->verified_by_id)->toBe($admin->id);

    // Add & update & remove membership
    $this->actingAs($admin)
        ->post(route('admin.partners.members.store', $partner->id), [
            'user_id' => $member->id,
            'role'    => PartnerMemberRole::OWNER->value,
            'status'  => PartnerMemberStatus::ACTIVE->value,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    // Duplicate membership rejected cleanly
    $this->actingAs($admin)
        ->post(route('admin.partners.members.store', $partner->id), [
            'user_id' => $member->id,
            'role'    => PartnerMemberRole::MEMBER->value,
            'status'  => PartnerMemberStatus::ACTIVE->value,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['membership']);

    $membership = PartnerUser::where('partner_id', $partner->id)->where('user_id', $member->id)->firstOrFail();

    $this->actingAs($admin)
        ->patch(route('admin.partners.members.update', [$partner->id, $membership->id]), [
            'role'   => PartnerMemberRole::ADMIN->value,
            'status' => PartnerMemberStatus::SUSPENDED->value,
        ])
        ->assertRedirect();

    expect($membership->fresh()->role)->toBe(PartnerMemberRole::ADMIN)
        ->and($membership->fresh()->status)->toBe(PartnerMemberStatus::SUSPENDED);

    $this->actingAs($admin)
        ->delete(route('admin.partners.members.destroy', [$partner->id, $membership->id]))
        ->assertRedirect();

    expect(PartnerUser::find($membership->id))->toBeNull();
});
