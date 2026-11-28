<?php

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\State;
use App\Domains\Partner\Enums\FeedSourceType;
use App\Domains\Partner\Enums\FeedStatus;
use App\Domains\Partner\Enums\ImportItemStatus;
use App\Domains\Partner\Enums\PartnerMemberRole;
use App\Domains\Partner\Enums\PartnerMemberStatus;
use App\Domains\Partner\Enums\PartnerType;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Models\Partner;
use App\Domains\Partner\Models\PartnerListingFeed;
use App\Domains\Partner\Models\PartnerListingImport;
use App\Domains\Partner\Models\PartnerUser;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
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

function phase45Partner(PartnerVerificationStatus $status = PartnerVerificationStatus::VERIFIED): Partner
{
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();

    return Partner::create([
        'name'                => 'Portal Partner ' . uniqid(),
        'slug'                => 'portal-partner-' . uniqid(),
        'partner_type'        => PartnerType::AGENCY,
        'verification_status' => $status,
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
    ]);
}

function phase45Member(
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

function phase45Item(string $externalId = 'EXT-45-1', array $overrides = []): array
{
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();

    return array_merge([
        'external_listing_id' => $externalId,
        'title'               => 'Victoria Island Penthouse',
        'property_type'       => PropertyType::RESIDENTIAL->value,
        'investment_model'    => InvestmentModel::WHOLE->value,
        'currency'            => 'NGN',
        'price_total'         => 150000000,
        'location_address'    => '5 Adeola Odeku Street',
        'location_city'       => 'Victoria Island',
        'location_state'      => 'Lagos',
        'description'         => 'Luxury penthouse listing from partner portal.',
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
        'lga_id'              => $etiOsa->id,
    ], $overrides);
}

it('enforces partner tenant isolation, membership status, verification, and 404 feed ownership', function () {
    $partnerA = phase45Partner(PartnerVerificationStatus::VERIFIED);
    $partnerB = phase45Partner(PartnerVerificationStatus::VERIFIED);
    $pendingPartner = phase45Partner(PartnerVerificationStatus::PENDING);

    $feedA = PartnerListingFeed::create([
        'partner_id'  => $partnerA->id,
        'name'        => 'Partner A Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);
    $feedB = PartnerListingFeed::create([
        'partner_id'  => $partnerB->id,
        'name'        => 'Partner B Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);
    $pendingFeed = PartnerListingFeed::create([
        'partner_id'  => $pendingPartner->id,
        'name'        => 'Pending Partner Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $outsider = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $invited = phase45Member($partnerA, PartnerMemberRole::OWNER, PartnerMemberStatus::INVITED);
    $suspended = phase45Member($partnerA, PartnerMemberRole::ADMIN, PartnerMemberStatus::SUSPENDED);
    $ownerA = phase45Member($partnerA, PartnerMemberRole::OWNER, PartnerMemberStatus::ACTIVE);
    $pendingOwner = phase45Member($pendingPartner, PartnerMemberRole::OWNER, PartnerMemberStatus::ACTIVE);

    // Non-members, invited, and suspended members get 403
    foreach ([$outsider, $invited, $suspended] as $blockedUser) {
        $this->actingAs($blockedUser)
            ->get(route('partner.feeds.imports', [$partnerA->id, $feedA->id]))
            ->assertForbidden();

        $this->actingAs($blockedUser)
            ->post(route('partner.feeds.ingest', [$partnerA->id, $feedA->id]), ['items' => [phase45Item()]])
            ->assertForbidden();
    }

    // Unverified partner owner gets 403
    $this->actingAs($pendingOwner)
        ->get(route('partner.feeds.imports', [$pendingPartner->id, $pendingFeed->id]))
        ->assertForbidden();

    // Cross-partner access gets 403; mismatched partner/feed gets 404
    $this->actingAs($ownerA)
        ->get(route('partner.feeds.imports', [$partnerB->id, $feedB->id]))
        ->assertForbidden();

    $this->actingAs($ownerA)
        ->get(route('partner.feeds.imports', [$partnerA->id, $feedB->id]))
        ->assertNotFound();

    $this->actingAs($ownerA)
        ->post(route('partner.feeds.ingest', [$partnerA->id, $feedB->id]), ['items' => [phase45Item()]])
        ->assertNotFound();
});

it('enforces role-based submission permissions without granting global admin permissions', function () {
    $partner = phase45Partner();
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Role Check Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $owner = phase45Member($partner, PartnerMemberRole::OWNER);
    $admin = phase45Member($partner, PartnerMemberRole::ADMIN);
    $member = phase45Member($partner, PartnerMemberRole::MEMBER);

    // OWNER and ADMIN can view portal and submit JSON batches
    $this->actingAs($owner)
        ->get(route('partner.portal.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Partner/Portal')
            ->where('partners.0.can_submit', true)
        );

    $this->actingAs($owner)
        ->post(route('partner.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => [phase45Item('EXT-OWNER-1')],
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('partner.feeds.ingest', [$partner->id, $feed->id]), [
            'payload_json' => json_encode([phase45Item('EXT-ADMIN-1')]),
        ])
        ->assertRedirect();

    // MEMBER has read-only access (can view portal/imports, 403 on ingest)
    $this->actingAs($member)
        ->get(route('partner.portal.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Partner/Portal')
            ->where('partners.0.can_submit', false)
        );

    $this->actingAs($member)
        ->get(route('partner.feeds.imports', [$partner->id, $feed->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Partner/FeedImports')
            ->has('imports.data', 2)
        );

    $this->actingAs($member)
        ->post(route('partner.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => [phase45Item('EXT-MEMBER-1')],
        ])
        ->assertForbidden();

    // Partner OWNER/ADMIN cannot access admin endpoints (no Spatie permission leakage)
    $this->actingAs($owner)->get(route('admin.partners.index'))->assertForbidden();
    $this->actingAs($admin)->get(route('admin.properties.index'))->assertForbidden();
});

it('preserves DRAFT-only safeguards, batch limits, malformed JSON rejection, and accurate submission audits', function () {
    $partner = phase45Partner();
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Portal Safeguard Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);
    $csvFeed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'CSV Feed',
        'source_type' => FeedSourceType::CSV_UPLOAD,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $owner = phase45Member($partner, PartnerMemberRole::OWNER);

    // 1. Malformed JSON rejected cleanly without audit entry
    $this->actingAs($owner)
        ->post(route('partner.feeds.ingest', [$partner->id, $feed->id]), [
            'payload_json' => '{invalid json',
        ])
        ->assertSessionHasErrors('payload_json');

    expect(AuditLog::where('action', 'partner.portal.submission')->count())->toBe(0);

    // 2. Oversized batch (> 100) rejected cleanly
    $oversized = [];
    for ($i = 1; $i <= 101; $i++) {
        $oversized[] = phase45Item("EXT-OV-{$i}");
    }
    $this->actingAs($owner)
        ->post(route('partner.feeds.ingest', [$partner->id, $feed->id]), ['items' => $oversized])
        ->assertSessionHasErrors('items');

    // 3. Non-json_push feed rejected cleanly
    $this->actingAs($owner)
        ->post(route('partner.feeds.ingest', [$partner->id, $csvFeed->id]), ['items' => [phase45Item('EXT-CSV-1')]])
        ->assertSessionHasErrors('feed');

    // 4. Valid submission enforces DRAFT and ignores untrusted fields, logging accurate summary without raw payload
    $this->actingAs($owner)
        ->post(route('partner.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => [
                phase45Item('EXT-SAFE-1', [
                    'status'                 => PropertyStatus::ACTIVE->value,
                    'legal_clearance_status' => 'cleared',
                ]),
            ],
        ])
        ->assertRedirect();

    $import = PartnerListingImport::where('external_listing_id', 'EXT-SAFE-1')->firstOrFail();
    $property = Property::findOrFail($import->property_id);

    expect($property->status)->toBe(PropertyStatus::DRAFT)
        ->and($property->published_at)->toBeNull();

    $audit = AuditLog::where('action', 'partner.portal.submission')->firstOrFail();
    expect($audit->new_values['summary']['imported'])->toBe(1)
        ->and($audit->new_values)->not->toHaveKey('raw_payload')
        ->and($audit->new_values)->not->toHaveKey('items');
});
