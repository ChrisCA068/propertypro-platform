<?php

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\State;
use App\Domains\Partner\Enums\FeedSourceType;
use App\Domains\Partner\Enums\FeedStatus;
use App\Domains\Partner\Enums\PartnerMemberRole;
use App\Domains\Partner\Enums\PartnerMemberStatus;
use App\Domains\Partner\Enums\PartnerType;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Models\Partner;
use App\Domains\Partner\Models\PartnerListingFeed;
use App\Domains\Partner\Models\PartnerUser;
use App\Models\User;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(GeographySeeder::class);
});

function phase48Partner(PartnerVerificationStatus $status = PartnerVerificationStatus::VERIFIED): Partner
{
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();

    return Partner::create([
        'name'                => 'Feed Mgmt Partner ' . uniqid(),
        'slug'                => 'feed-mgmt-' . uniqid(),
        'partner_type'        => PartnerType::AGENCY,
        'verification_status' => $status,
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
    ]);
}

function phase48Member(
    Partner $partner,
    PartnerMemberRole $role = PartnerMemberRole::OWNER,
    PartnerMemberStatus $status = PartnerMemberStatus::ACTIVE,
): User {
    $user = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $user->assignRole('investor');

    PartnerUser::create([
        'partner_id' => $partner->id,
        'user_id'    => $user->id,
        'role'       => $role,
        'status'     => $status,
        'joined_at'  => now(),
    ]);

    return $user;
}

it('enforces exact 403 and 404 distinctions across partner feed registration and status endpoints', function () {
    $partnerA = phase48Partner(PartnerVerificationStatus::VERIFIED);
    $partnerB = phase48Partner(PartnerVerificationStatus::VERIFIED);
    $unverified = phase48Partner(PartnerVerificationStatus::PENDING);

    $feedA = PartnerListingFeed::create([
        'partner_id'  => $partnerA->id,
        'name'        => 'Feed A',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);
    $feedB = PartnerListingFeed::create([
        'partner_id'  => $partnerB->id,
        'name'        => 'Feed B',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $ownerA = phase48Member($partnerA, PartnerMemberRole::OWNER, PartnerMemberStatus::ACTIVE);
    $memberA = phase48Member($partnerA, PartnerMemberRole::MEMBER, PartnerMemberStatus::ACTIVE);
    $invitedA = phase48Member($partnerA, PartnerMemberRole::ADMIN, PartnerMemberStatus::INVITED);
    $suspendedA = phase48Member($partnerA, PartnerMemberRole::ADMIN, PartnerMemberStatus::SUSPENDED);
    $outsider = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $unverifiedOwner = phase48Member($unverified, PartnerMemberRole::OWNER, PartnerMemberStatus::ACTIVE);

    // MEMBER, INVITED, SUSPENDED, outsider, and unverified partner owner get 403
    foreach ([$memberA, $invitedA, $suspendedA, $outsider] as $blocked) {
        $this->actingAs($blocked)
            ->post(route('partner.feeds.store', $partnerA->id), [
                'name'        => 'Blocked Feed',
                'source_type' => FeedSourceType::JSON_PUSH->value,
            ])
            ->assertForbidden();

        $this->actingAs($blocked)
            ->patch(route('partner.feeds.status', [$partnerA->id, $feedA->id]), [
                'status' => FeedStatus::PAUSED->value,
            ])
            ->assertForbidden();
    }

    $this->actingAs($unverifiedOwner)
        ->post(route('partner.feeds.store', $unverified->id), [
            'name'        => 'Unverified Feed',
            'source_type' => FeedSourceType::JSON_PUSH->value,
        ])
        ->assertForbidden();

    // Cross-partner URL returns 403
    $this->actingAs($ownerA)
        ->post(route('partner.feeds.store', $partnerB->id), [
            'name'        => 'Cross Partner',
            'source_type' => FeedSourceType::JSON_PUSH->value,
        ])
        ->assertForbidden();

    // Feed belongs to another partner while user is authorized for URL partner returns 404
    $this->actingAs($ownerA)
        ->patch(route('partner.feeds.status', [$partnerA->id, $feedB->id]), [
            'status' => FeedStatus::PAUSED->value,
        ])
        ->assertNotFound();
});

it('allows OWNER and ADMIN to register json_push/csv_upload feeds and toggle active/paused with atomic audit logs', function () {
    $partner = phase48Partner();
    $owner = phase48Member($partner, PartnerMemberRole::OWNER);
    $admin = phase48Member($partner, PartnerMemberRole::ADMIN);

    // api_pull excluded from self-service registration
    $this->actingAs($owner)
        ->post(route('partner.feeds.store', $partner->id), [
            'name'        => 'API Pull Attempt',
            'source_type' => FeedSourceType::API_PULL->value,
        ])
        ->assertSessionHasErrors('source_type');

    expect(PartnerListingFeed::count())->toBe(0)
        ->and(AuditLog::where('action', 'partner.portal.feed_created')->count())->toBe(0);

    // OWNER registers json_push; ADMIN registers csv_upload
    $this->actingAs($owner)
        ->post(route('partner.feeds.store', $partner->id), [
            'name'        => 'Partner JSON Feed',
            'source_type' => FeedSourceType::JSON_PUSH->value,
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('partner.feeds.store', $partner->id), [
            'name'        => 'Partner CSV Feed',
            'source_type' => FeedSourceType::CSV_UPLOAD->value,
        ])
        ->assertRedirect();

    $jsonFeed = PartnerListingFeed::where('name', 'Partner JSON Feed')->firstOrFail();
    $csvFeed = PartnerListingFeed::where('name', 'Partner CSV Feed')->firstOrFail();

    expect($jsonFeed->status)->toBe(FeedStatus::ACTIVE)
        ->and($csvFeed->status)->toBe(FeedStatus::ACTIVE)
        ->and(AuditLog::where('action', 'partner.portal.feed_created')->count())->toBe(2);

    // Toggle active -> paused
    $this->actingAs($owner)
        ->patch(route('partner.feeds.status', [$partner->id, $jsonFeed->id]), [
            'status' => FeedStatus::PAUSED->value,
        ])
        ->assertRedirect();

    expect($jsonFeed->fresh()->status)->toBe(FeedStatus::PAUSED)
        ->and(AuditLog::where('action', 'partner.portal.feed_status_updated')->count())->toBe(1);

    // Repeated identical status update creates no duplicate audit entry
    $this->actingAs($admin)
        ->patch(route('partner.feeds.status', [$partner->id, $jsonFeed->id]), [
            'status' => FeedStatus::PAUSED->value,
        ])
        ->assertRedirect();

    expect(AuditLog::where('action', 'partner.portal.feed_status_updated')->count())->toBe(1);

    // Toggle paused -> active
    $this->actingAs($admin)
        ->patch(route('partner.feeds.status', [$partner->id, $jsonFeed->id]), [
            'status' => FeedStatus::ACTIVE->value,
        ])
        ->assertRedirect();

    expect($jsonFeed->fresh()->status)->toBe(FeedStatus::ACTIVE)
        ->and(AuditLog::where('action', 'partner.portal.feed_status_updated')->count())->toBe(2);
});

it('locks admin-disabled feeds against partner reactivation while preserving admin restoration', function () {
    $partner = phase48Partner();
    $owner = phase48Member($partner, PartnerMemberRole::OWNER);

    $platformAdmin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $platformAdmin->assignRole('admin');
    $platformAdmin->givePermissionTo('manage_partners');

    $disabledFeed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Admin Disabled Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::DISABLED,
    ]);

    // Partner cannot reactivate or pause an admin-disabled feed
    $this->actingAs($owner)
        ->patch(route('partner.feeds.status', [$partner->id, $disabledFeed->id]), [
            'status' => FeedStatus::ACTIVE->value,
        ])
        ->assertSessionHasErrors('feed');

    expect($disabledFeed->fresh()->status)->toBe(FeedStatus::DISABLED)
        ->and(AuditLog::where('action', 'partner.portal.feed_status_updated')->count())->toBe(0);

    // Partner cannot submit status = disabled
    $activeFeed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Active Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $this->actingAs($owner)
        ->patch(route('partner.feeds.status', [$partner->id, $activeFeed->id]), [
            'status' => FeedStatus::DISABLED->value,
        ])
        ->assertSessionHasErrors('status');

    // Authorized Admin can restore the disabled feed
    $this->actingAs($platformAdmin)
        ->patch(route('admin.partners.feeds.status', [$partner->id, $disabledFeed->id]), [
            'status' => FeedStatus::ACTIVE->value,
        ])
        ->assertRedirect();

    expect($disabledFeed->fresh()->status)->toBe(FeedStatus::ACTIVE);
});

it('rolls back partner feed creation when audit log insertion fails', function () {
    $partner = phase48Partner();
    $owner = phase48Member($partner, PartnerMemberRole::OWNER);

    $existingFeed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Existing Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    AuditLog::creating(function (): void {
        throw new RuntimeException('Simulated audit failure.');
    });

    try {
        $this->withoutExceptionHandling()
            ->actingAs($owner)
            ->post(route('partner.feeds.store', $partner->id), [
                'name'        => 'Should Roll Back',
                'source_type' => FeedSourceType::JSON_PUSH->value,
            ]);
        $this->fail('Expected RuntimeException was not thrown.');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('Simulated audit failure.');
    } finally {
        AuditLog::flushEventListeners();
    }

    expect(PartnerListingFeed::count())->toBe(1)
        ->and(PartnerListingFeed::first()->id)->toBe($existingFeed->id)
        ->and(PartnerListingFeed::where('name', 'Should Roll Back')->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'partner.portal.feed_created')->count())->toBe(0);
});
