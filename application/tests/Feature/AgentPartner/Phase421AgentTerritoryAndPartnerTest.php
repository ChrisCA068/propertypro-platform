<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Enums\TerritoryStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Agent\Models\AgentTerritory;
use App\Domains\Agent\Services\AgentTerritoryService;
use App\Domains\Geography\Exceptions\InvalidGeographyHierarchyException;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\District;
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
use Illuminate\Database\QueryException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(GeographySeeder::class);
});

it('supports nullable and validated geographic fields on AgentProfile with restrictive deletes', function () {
    $user = User::factory()->create();
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $fct = State::where('name', 'FCT')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();
    $amac = Lga::where('state_id', $fct->id)->where('name', 'AMAC')->firstOrFail();

    // Legacy null-geography profile remains valid
    $legacyProfile = AgentProfile::create([
        'user_id'          => $user->id,
        'agency_name'      => 'Legacy Realty',
        'business_address' => '1 Broad Street',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'agent_status'     => AgentStatus::APPROVED,
    ]);

    expect($legacyProfile->country_id)->toBeNull()
        ->and($legacyProfile->city)->toBe('Lagos');

    // Invalid hierarchy rejected
    expect(fn () => $legacyProfile->update([
        'country_id' => $ng->id,
        'state_id'   => $lagos->id,
        'lga_id'     => $amac->id,
    ]))->toThrow(InvalidGeographyHierarchyException::class);

    // Valid update & restrictive delete
    $legacyProfile->update([
        'country_id' => $ng->id,
        'state_id'   => $lagos->id,
        'lga_id'     => $etiOsa->id,
    ]);

    expect($legacyProfile->fresh()->lga->is($etiOsa))->toBeTrue()
        ->and(fn () => $etiOsa->delete())->toThrow(QueryException::class);
});

it('enforces territory rules, recomputes scope_hash, allows coexistence, and enforces single primary territory', function () {
    $admin = User::factory()->create();
    $agentUserOne = User::factory()->create();
    $agentUserTwo = User::factory()->create();

    $profileOne = AgentProfile::create(['user_id' => $agentUserOne->id, 'agent_status' => AgentStatus::APPROVED]);
    $profileTwo = AgentProfile::create(['user_id' => $agentUserTwo->id, 'agent_status' => AgentStatus::APPROVED]);

    $service = app(AgentTerritoryService::class);
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $fct = State::where('name', 'FCT')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();
    $ikeja = Lga::where('state_id', $lagos->id)->where('name', 'Ikeja')->firstOrFail();
    $lekki = Locality::where('state_id', $lagos->id)->where('name', 'Lekki')->firstOrFail();

    // State-wide partial assignment + more specific locality assignment coexist for same agent
    $stateWide = $service->assign($profileOne, ['country_id' => $ng->id, 'state_id' => $lagos->id], $admin, true);
    $lekkiSpecific = $service->assign($profileOne, ['country_id' => $ng->id, 'state_id' => $lagos->id, 'lga_id' => $etiOsa->id, 'locality_id' => $lekki->id], $admin, false);

    // Overlapping territory across different agents allowed
    $agentTwoOverlap = $service->assign($profileTwo, ['country_id' => $ng->id, 'state_id' => $lagos->id], $admin, false);

    expect($profileOne->territories()->count())->toBe(2)
        ->and($profileOne->primaryTerritory->is($stateWide))->toBeTrue()
        ->and($agentTwoOverlap->stateRecord->is($lagos))->toBeTrue();

    // Duplicate identical partial territory rejected even if caller passes a fake scope_hash
    expect(fn () => AgentTerritory::create([
        'agent_profile_id' => $profileOne->id,
        'country_id'       => $ng->id,
        'state_id'         => $lagos->id,
        'scope_hash'       => str_repeat('a', 64),
    ]))->toThrow(QueryException::class);

    // Invalid hierarchy rejected
    expect(fn () => $service->assign($profileOne, [
        'country_id'  => $ng->id,
        'state_id'    => $lagos->id,
        'lga_id'      => $ikeja->id,
        'locality_id' => $lekki->id,
    ], $admin))->toThrow(InvalidGeographyHierarchyException::class);

    // Direct DB insert of a second primary territory for same agent blocked by uq_agent_territories_primary_agent
    expect(fn () => AgentTerritory::create([
        'agent_profile_id' => $profileOne->id,
        'country_id'       => $ng->id,
        'state_id'         => $fct->id,
        'is_primary'       => true,
    ]))->toThrow(QueryException::class);

    // Service primary switch demotes old primary and promotes new one atomically
    $service->setPrimary($lekkiSpecific);
    expect($stateWide->fresh()->is_primary)->toBeFalse()
        ->and($lekkiSpecific->fresh()->is_primary)->toBeTrue()
        ->and($profileOne->fresh()->primaryTerritory->is($lekkiSpecific))->toBeTrue();

    // Suspended territory preserved and excluded from active scope
    $service->suspend($stateWide);
    expect($stateWide->fresh()->status)->toBe(TerritoryStatus::SUSPENDED)
        ->and($profileOne->territories()->active()->count())->toBe(1);

    // Restrictive delete blocks deleting referenced state
    expect(fn () => $fct->delete())->toThrow(QueryException::class)
        ->and(fn () => $lagos->delete())->toThrow(QueryException::class);
});

it('creates partners with binary UUIDs, geographic validation, and multi-user/multi-partner memberships', function () {
    $creator = User::factory()->create();
    $memberOne = User::factory()->create();
    $memberTwo = User::factory()->create();

    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $fct = State::where('name', 'FCT')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();
    $lekki = Locality::where('state_id', $lagos->id)->where('name', 'Lekki')->firstOrFail();
    $phase1 = District::where('locality_id', $lekki->id)->where('name', 'Lekki Phase 1')->firstOrFail();

    // Invalid partner geography rejected
    expect(fn () => Partner::create([
        'name'         => 'Bad Geo Partner',
        'slug'         => 'bad-geo-partner',
        'partner_type' => PartnerType::DEVELOPER,
        'country_id'   => $ng->id,
        'state_id'     => $lagos->id,
        'locality_id'  => $lekki->id,
        'district_id'  => $phase1->id,
        'lga_id'       => Lga::where('state_id', $fct->id)->firstOrFail()->id,
    ]))->toThrow(InvalidGeographyHierarchyException::class);

    $partnerOne = Partner::create([
        'name'         => 'Admiralty Homes Ltd',
        'slug'         => 'admiralty-homes-ltd',
        'partner_type' => PartnerType::DEVELOPER,
        'country_id'   => $ng->id,
        'state_id'     => $lagos->id,
        'lga_id'       => $etiOsa->id,
        'locality_id'  => $lekki->id,
        'district_id'  => $phase1->id,
        'created_by_id'=> $creator->id,
    ]);

    $partnerTwo = Partner::create([
        'name'         => 'Abuja Capital Partners',
        'slug'         => 'abuja-capital-partners',
        'partner_type' => PartnerType::INSTITUTIONAL,
    ]);

    $freshPartnerOne = $partnerOne->fresh();
    expect(strlen($freshPartnerOne->uuid))->toBe(16)
        ->and($freshPartnerOne->toArray())->not->toHaveKey('uuid')
        ->and($freshPartnerOne->verification_status)->toBe(PartnerVerificationStatus::PENDING)
        ->and($freshPartnerOne->memberships()->count())->toBe(0);

    // Memberships: multiple users per partner, multiple partners per user, no global permissions granted
    PartnerUser::create([
        'partner_id'    => $partnerOne->id,
        'user_id'       => $memberOne->id,
        'role'          => PartnerMemberRole::OWNER,
        'status'        => PartnerMemberStatus::ACTIVE,
        'invited_by_id' => $creator->id,
        'joined_at'     => now(),
    ]);
    PartnerUser::create([
        'partner_id'    => $partnerOne->id,
        'user_id'       => $memberTwo->id,
        'role'          => PartnerMemberRole::MEMBER,
        'status'        => PartnerMemberStatus::INVITED,
        'invited_by_id' => $memberOne->id,
    ]);
    PartnerUser::create([
        'partner_id'    => $partnerTwo->id,
        'user_id'       => $memberOne->id,
        'role'          => PartnerMemberRole::ADMIN,
        'status'        => PartnerMemberStatus::ACTIVE,
    ]);

    // Duplicate (partner_id, user_id) rejected
    expect(fn () => PartnerUser::create([
        'partner_id' => $partnerOne->id,
        'user_id'    => $memberOne->id,
        'role'       => PartnerMemberRole::MEMBER,
        'status'     => PartnerMemberStatus::ACTIVE,
    ]))->toThrow(QueryException::class);

    expect($partnerOne->users()->count())->toBe(2)
        ->and($memberOne->partners()->count())->toBe(2)
        ->and($memberOne->can('manage_partners'))->toBeFalse()
        ->and($memberOne->can('access_admin_dashboard'))->toBeFalse()
        ->and(fn () => $phase1->delete())->toThrow(QueryException::class);
});

it('registers assign_agent_territories and manage_partners permissions for admin and super_admin', function () {
    expect(Permission::where('name', 'assign_agent_territories')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage_partners')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage_geography')->exists())->toBeTrue()
        ->and(Permission::where('name', 'manage_properties')->exists())->toBeTrue();

    $admin = Role::findByName('admin', 'web');
    $superAdmin = Role::findByName('super_admin', 'web');

    expect($admin->hasPermissionTo('assign_agent_territories'))->toBeTrue()
        ->and($admin->hasPermissionTo('manage_partners'))->toBeTrue()
        ->and($superAdmin->hasPermissionTo('assign_agent_territories'))->toBeTrue()
        ->and($superAdmin->hasPermissionTo('manage_partners'))->toBeTrue();
});
