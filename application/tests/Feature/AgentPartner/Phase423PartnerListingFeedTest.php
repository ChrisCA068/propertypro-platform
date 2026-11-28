<?php

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\State;
use App\Domains\Partner\Enums\FeedSourceType;
use App\Domains\Partner\Enums\FeedStatus;
use App\Domains\Partner\Enums\ImportItemStatus;
use App\Domains\Partner\Enums\PartnerType;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Models\Partner;
use App\Domains\Partner\Models\PartnerListingFeed;
use App\Domains\Partner\Models\PartnerListingImport;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
    $this->seed(GeographySeeder::class);
});

function createAdminWithPartnerPermission(): User
{
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $admin->givePermissionTo('manage_partners');

    return $admin;
}

function createVerifiedPartner(): Partner
{
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();

    return Partner::create([
        'name'                => 'Acme Partner Realty',
        'slug'                => 'acme-partner-realty-' . uniqid(),
        'partner_type'        => PartnerType::AGENCY,
        'verification_status' => PartnerVerificationStatus::VERIFIED,
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
    ]);
}

function validFeedItemPayload(string $externalId = 'EXT-001', array $overrides = []): array
{
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();

    return array_merge([
        'external_listing_id' => $externalId,
        'title'               => 'Lekki Phase 1 Terrace',
        'property_type'       => PropertyType::RESIDENTIAL->value,
        'investment_model'    => InvestmentModel::WHOLE->value,
        'currency'            => 'NGN',
        'price_total'         => 85000000,
        'location_address'    => '14 Admiralty Way',
        'location_city'       => 'Lekki',
        'location_state'      => 'Lagos',
        'description'         => 'Modern 4-bedroom terrace duplex.',
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
        'lga_id'              => $etiOsa->id,
    ], $overrides);
}

it('enforces manage_partners permission on partner listing feed endpoints', function () {
    $partner = createVerifiedPartner();
    $investor = User::factory()->create();
    $investor->assignRole('investor');

    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Primary Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $this->actingAs($investor)
        ->post(route('admin.partners.feeds.store', $partner->id), [
            'name'        => 'Unauthorized Feed',
            'source_type' => FeedSourceType::JSON_PUSH->value,
        ])
        ->assertForbidden();

    $this->actingAs($investor)
        ->patch(route('admin.partners.feeds.status', [$partner->id, $feed->id]), [
            'status' => FeedStatus::PAUSED->value,
        ])
        ->assertForbidden();

    $this->actingAs($investor)
        ->post(route('admin.partners.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => [validFeedItemPayload()],
        ])
        ->assertForbidden();
});

it('rejects ingestion for unverified partners and paused or disabled feeds', function () {
    $admin = createAdminWithPartnerPermission();
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();

    $unverifiedPartner = Partner::create([
        'name'                => 'Pending Partner',
        'slug'                => 'pending-partner-' . uniqid(),
        'partner_type'        => PartnerType::DEVELOPER,
        'verification_status' => PartnerVerificationStatus::PENDING,
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
    ]);

    $unverifiedFeed = PartnerListingFeed::create([
        'partner_id'  => $unverifiedPartner->id,
        'name'        => 'Pending Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.ingest', [$unverifiedPartner->id, $unverifiedFeed->id]), [
            'items' => [validFeedItemPayload()],
        ])
        ->assertSessionHasErrors('feed');

    $verifiedPartner = createVerifiedPartner();
    $pausedFeed = PartnerListingFeed::create([
        'partner_id'  => $verifiedPartner->id,
        'name'        => 'Paused Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::PAUSED,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.ingest', [$verifiedPartner->id, $pausedFeed->id]), [
            'items' => [validFeedItemPayload()],
        ])
        ->assertSessionHasErrors('feed');

    expect(Property::count())->toBe(0);
});

it('isolates imported properties as DRAFT and ignores untrusted payload fields', function () {
    $admin = createAdminWithPartnerPermission();
    $partner = createVerifiedPartner();

    // Existing unrelated manually created property that a payload might try to hijack
    $manualProperty = app(\App\Domains\Property\Actions\CreatePropertyAction::class)->execute([
        'title'            => 'Manual Property',
        'property_type'    => PropertyType::RESIDENTIAL->value,
        'investment_model' => InvestmentModel::WHOLE->value,
        'currency'         => 'NGN',
        'price_total'      => 50000000,
        'location_address' => '10 Ikoyi Crescent',
        'location_city'    => 'Ikoyi',
        'location_state'   => 'Lagos',
        'description'      => 'Manually created listing.',
        'status'           => PropertyStatus::ACTIVE->value,
    ], $admin);

    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'JSON Push Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
        'created_by_id' => $admin->id,
    ]);

    $payload = validFeedItemPayload('EXT-ISOLATE-1', [
        'property_id'            => $manualProperty->id,
        'partner_id'             => 999999,
        'status'                 => PropertyStatus::ACTIVE->value,
        'legal_clearance_status' => 'cleared',
        'published_at'           => now()->toDateTimeString(),
        'created_by_id'          => 999999,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => [$payload],
        ])
        ->assertRedirect();

    // Manual property untouched
    $manualProperty->refresh();
    expect($manualProperty->title)->toBe('Manual Property');

    // Imported property created as DRAFT and owned by actor
    $import = PartnerListingImport::where('partner_id', $partner->id)
        ->where('external_listing_id', 'EXT-ISOLATE-1')
        ->firstOrFail();

    $importedProperty = Property::findOrFail($import->property_id);
    expect($importedProperty->id)->not->toBe($manualProperty->id)
        ->and($importedProperty->status)->toBe(PropertyStatus::DRAFT)
        ->and($importedProperty->published_at)->toBeNull()
        ->and($importedProperty->created_by_id)->toBe($admin->id)
        ->and($import->status)->toBe(ImportItemStatus::IMPORTED);
});

it('quarantines updates when an already-imported property has progressed beyond DRAFT', function () {
    $admin = createAdminWithPartnerPermission();
    $partner = createVerifiedPartner();
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Quarantine Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => [validFeedItemPayload('EXT-QUAR-1', ['title' => 'Initial Draft Title'])],
        ])
        ->assertRedirect();

    $import = PartnerListingImport::where('external_listing_id', 'EXT-QUAR-1')->firstOrFail();
    $property = Property::findOrFail($import->property_id);
    $property->update(['status' => PropertyStatus::ACTIVE]);

    // Subsequent update attempts to overwrite the now-ACTIVE property
    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => [validFeedItemPayload('EXT-QUAR-1', ['title' => 'Attempted Overwrite'])],
        ])
        ->assertRedirect();

    $property->refresh();
    $import->refresh();

    expect($property->title)->toBe('Initial Draft Title')
        ->and($property->status)->toBe(PropertyStatus::ACTIVE)
        ->and($import->status)->toBe(ImportItemStatus::REJECTED)
        ->and($import->error_message)->toContain('draft');
});

it('isolates per-item rejections without rolling back valid items in the same batch', function () {
    $admin = createAdminWithPartnerPermission();
    $partner = createVerifiedPartner();
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Mixed Batch Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $fct = State::where('name', 'FCT')->firstOrFail();
    $amac = Lga::where('state_id', $fct->id)->where('name', 'AMAC')->firstOrFail();

    $validItem = validFeedItemPayload('EXT-BATCH-VALID');
    $invalidCurrencyItem = validFeedItemPayload('EXT-BATCH-USD', ['currency' => 'USD']);
    $invalidGeoItem = validFeedItemPayload('EXT-BATCH-GEO', [
        'state_id' => $lagos->id,
        'lga_id'   => $amac->id, // AMAC belongs to FCT, not Lagos
    ]);

    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => [$validItem, $invalidCurrencyItem, $invalidGeoItem],
        ])
        ->assertRedirect();

    $validImport = PartnerListingImport::where('external_listing_id', 'EXT-BATCH-VALID')->firstOrFail();
    $usdImport = PartnerListingImport::where('external_listing_id', 'EXT-BATCH-USD')->firstOrFail();
    $geoImport = PartnerListingImport::where('external_listing_id', 'EXT-BATCH-GEO')->firstOrFail();

    expect($validImport->status)->toBe(ImportItemStatus::IMPORTED)
        ->and($validImport->property_id)->not->toBeNull()
        ->and($usdImport->status)->toBe(ImportItemStatus::REJECTED)
        ->and($usdImport->property_id)->toBeNull()
        ->and($geoImport->status)->toBe(ImportItemStatus::REJECTED)
        ->and($geoImport->property_id)->toBeNull();
});

it('handles idempotent reruns and updates DRAFT properties when payload changes', function () {
    $admin = createAdminWithPartnerPermission();
    $partner = createVerifiedPartner();
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Idempotent Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $firstPayload = validFeedItemPayload('EXT-IDEMP-1', ['title' => 'First Title']);

    // 1. Initial import
    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => [$firstPayload],
        ])
        ->assertRedirect();

    $import = PartnerListingImport::where('external_listing_id', 'EXT-IDEMP-1')->firstOrFail();
    $originalPropertyId = $import->property_id;
    $originalHash = $import->payload_hash;

    // 2. Identical rerun -> skipped_unchanged
    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => [$firstPayload],
        ])
        ->assertRedirect();

    $import->refresh();
    expect($import->status)->toBe(ImportItemStatus::SKIPPED_UNCHANGED)
        ->and($import->payload_hash)->toBe($originalHash)
        ->and($import->property_id)->toBe($originalPropertyId)
        ->and(Property::count())->toBe(1);

    // 3. Changed payload while still DRAFT -> updated
    $updatedPayload = validFeedItemPayload('EXT-IDEMP-1', ['title' => 'Updated Draft Title']);
    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => [$updatedPayload],
        ])
        ->assertRedirect();

    $import->refresh();
    $property = Property::findOrFail($originalPropertyId);

    expect($import->status)->toBe(ImportItemStatus::UPDATED)
        ->and($import->payload_hash)->not->toBe($originalHash)
        ->and($property->title)->toBe('Updated Draft Title')
        ->and($property->status)->toBe(PropertyStatus::DRAFT);
});

it('records audit logs for feed lifecycle and preserves imported properties on feed deletion', function () {
    $admin = createAdminWithPartnerPermission();
    $partner = createVerifiedPartner();

    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.store', $partner->id), [
            'name'        => 'Audited Feed',
            'source_type' => FeedSourceType::JSON_PUSH->value,
        ])
        ->assertRedirect();

    $feed = PartnerListingFeed::where('partner_id', $partner->id)->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => [validFeedItemPayload('EXT-AUDIT-1')],
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->patch(route('admin.partners.feeds.status', [$partner->id, $feed->id]), [
            'status' => FeedStatus::PAUSED->value,
        ])
        ->assertRedirect();

    expect(AuditLog::where('action', 'partner.feed.created')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'partner.feed.ingested')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'partner.feed.status_updated')->exists())->toBeTrue();

    $propertyId = PartnerListingImport::where('external_listing_id', 'EXT-AUDIT-1')->value('property_id');
    expect($propertyId)->not->toBeNull();

    // Deleting the feed must not delete the imported property
    $feed->delete();
    expect(Property::find($propertyId))->not->toBeNull();
});
