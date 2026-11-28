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
use App\Domains\Partner\Services\PartnerListingFeedIngestionService;
use App\Domains\Property\Actions\CreatePropertyAction;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
    $this->seed(GeographySeeder::class);
});

function phase43Admin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $admin->givePermissionTo('manage_partners');

    return $admin;
}

function phase43Partner(): Partner
{
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();

    return Partner::create([
        'name'                => 'Desk Partner Ltd',
        'slug'                => 'desk-partner-' . uniqid(),
        'partner_type'        => PartnerType::AGENCY,
        'verification_status' => PartnerVerificationStatus::VERIFIED,
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
    ]);
}

function phase43Item(string $externalId = 'EXT-43-1', array $overrides = []): array
{
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();

    return array_merge([
        'external_listing_id' => $externalId,
        'title'               => 'Ikoyi Waterfront Duplex',
        'property_type'       => PropertyType::RESIDENTIAL->value,
        'investment_model'    => InvestmentModel::WHOLE->value,
        'currency'            => 'NGN',
        'price_total'         => 120000000,
        'location_address'    => '22 Bourdillon Road',
        'location_city'       => 'Ikoyi',
        'location_state'      => 'Lagos',
        'description'         => 'Spacious waterfront duplex.',
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
        'lga_id'              => $etiOsa->id,
    ], $overrides);
}

it('enforces manage_partners permission and partner-feed ownership on feed imports desk', function () {
    $partnerA = phase43Partner();
    $partnerB = phase43Partner();
    $feedA = PartnerListingFeed::create([
        'partner_id'  => $partnerA->id,
        'name'        => 'Partner A Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $investor = User::factory()->create();
    $investor->assignRole('investor');

    $this->actingAs($investor)
        ->get(route('admin.partners.feeds.imports', [$partnerA->id, $feedA->id]))
        ->assertForbidden();

    $admin = phase43Admin();
    $this->actingAs($admin)
        ->get(route('admin.partners.feeds.imports', [$partnerB->id, $feedA->id]))
        ->assertNotFound();
});

it('displays partner feed summaries and supports status transitions on admin partners desk', function () {
    $admin = phase43Admin();
    $partner = phase43Partner();
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Main Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    app(PartnerListingFeedIngestionService::class)->ingest($feed, [
        phase43Item('EXT-DESK-1'),
        phase43Item('EXT-DESK-BAD', ['currency' => 'USD']),
    ], $admin);

    $this->actingAs($admin)
        ->get(route('admin.partners.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Partners/Index')
            ->has('partners.0.feeds', 1)
            ->where('partners.0.feeds.0.name', 'Main Feed')
            ->where('partners.0.feeds.0.counts.imported', 1)
            ->where('partners.0.feeds.0.counts.rejected', 1)
        );

    $this->actingAs($admin)
        ->patch(route('admin.partners.feeds.status', [$partner->id, $feed->id]), [
            'status' => FeedStatus::DISABLED->value,
        ])
        ->assertRedirect();

    expect($feed->fresh()->status)->toBe(FeedStatus::DISABLED)
        ->and(AuditLog::where('action', 'partner.feed.status_updated')->where('entity_id', $feed->id)->exists())->toBeTrue();
});

it('paginates, filters, and links imported properties on the feed imports review desk', function () {
    $admin = phase43Admin();
    $partner = phase43Partner();
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Review Desk Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $items = [];
    for ($i = 1; $i <= 16; $i++) {
        $items[] = phase43Item("EXT-PAG-{$i}", ['title' => "Listing {$i}"]);
    }
    $items[] = phase43Item('EXT-PAG-ERR', ['currency' => 'EUR']);

    app(PartnerListingFeedIngestionService::class)->ingest($feed, $items, $admin);

    // Page 1 shows 15 rows
    $this->actingAs($admin)
        ->get(route('admin.partners.feeds.imports', [$partner->id, $feed->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Partners/FeedImports')
            ->has('imports.data', 15)
            ->where('feed.counts.imported', 16)
            ->where('feed.counts.rejected', 1)
        );

    // Filter rejected + search
    $this->actingAs($admin)
        ->get(route('admin.partners.feeds.imports', [
            $partner->id,
            $feed->id,
            'status' => ImportItemStatus::REJECTED->value,
            'search' => 'EXT-PAG-ERR',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Partners/FeedImports')
            ->has('imports.data', 1)
            ->where('imports.data.0.external_listing_id', 'EXT-PAG-ERR')
            ->where('imports.data.0.status', ImportItemStatus::REJECTED->value)
            ->where('imports.data.0.property', null)
        );

    // Imported row includes property uuid for Admin Properties edit workflow
    $this->actingAs($admin)
        ->get(route('admin.partners.feeds.imports', [
            $partner->id,
            $feed->id,
            'search' => 'EXT-PAG-16',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('imports.data', 1)
            ->where('imports.data.0.property.status', PropertyStatus::DRAFT->value)
            ->where('imports.data.0.property.uuid', fn ($uuid) => is_string($uuid) && strlen($uuid) > 10)
        );
});

it('enforces description and features size bounds while preserving structured features compatibility', function () {
    $admin = phase43Admin();
    $partner = phase43Partner();
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Bounds Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $tooLongDescription = phase43Item('EXT-DESC-LONG', [
        'description' => str_repeat('A', PartnerListingFeedIngestionService::MAX_DESCRIPTION_LENGTH + 1),
    ]);
    $tooManyFeatures = phase43Item('EXT-FEAT-COUNT', [
        'features' => array_fill(0, PartnerListingFeedIngestionService::MAX_FEATURES_COUNT + 1, 'Pool'),
    ]);
    $tooLargeFeatures = phase43Item('EXT-FEAT-BYTES', [
        'features' => [str_repeat('X', PartnerListingFeedIngestionService::MAX_FEATURES_BYTES + 100)],
    ]);
    $validStructuredFeatures = phase43Item('EXT-FEAT-OK', [
        'features' => ['bedrooms' => 4, 'gated' => true, 'highlights' => ['Pool', 'Solar']],
    ]);

    $summary = app(PartnerListingFeedIngestionService::class)->ingest($feed, [
        $tooLongDescription,
        $tooManyFeatures,
        $tooLargeFeatures,
        $validStructuredFeatures,
    ], $admin);

    expect($summary['rejected'])->toBe(3)
        ->and($summary['imported'])->toBe(1)
        ->and(PartnerListingImport::where('external_listing_id', 'EXT-FEAT-OK')->value('status'))->toBe(ImportItemStatus::IMPORTED);
});

it('enforces 100-item batch limit in both controller and ingestion service', function () {
    $admin = phase43Admin();
    $partner = phase43Partner();
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Batch Limit Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $oversizedBatch = [];
    for ($i = 1; $i <= PartnerListingFeedIngestionService::MAX_BATCH_SIZE + 1; $i++) {
        $oversizedBatch[] = phase43Item("EXT-OV-{$i}");
    }

    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.ingest', [$partner->id, $feed->id]), [
            'items' => $oversizedBatch,
        ])
        ->assertSessionHasErrors('items');

    expect(fn () => app(PartnerListingFeedIngestionService::class)->ingest($feed, $oversizedBatch, $admin))
        ->toThrow(InvalidArgumentException::class);
});

it('reconciles duplicate-import QueryException via bounded retry without retrying unrelated QueryExceptions', function () {
    $admin = phase43Admin();
    $partner = phase43Partner();
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Concurrency Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    // 1. Pre-existing committed import row for EXT-RACE-1; simulate a unique-constraint
    //    QueryException on attempt 1, followed by bounded retry reconciliation on attempt 2.
    PartnerListingImport::create([
        'partner_listing_feed_id' => $feed->id,
        'partner_id'              => $feed->partner_id,
        'external_listing_id'     => 'EXT-RACE-1',
        'property_id'             => null,
        'payload_hash'            => hash('sha256', 'initial-hash'),
        'status'                  => ImportItemStatus::REJECTED,
        'raw_payload'             => [],
        'imported_at'             => now(),
    ]);

    $realCreate = app(CreatePropertyAction::class);
    $calls = 0;

    $mockCreate = Mockery::mock(CreatePropertyAction::class);
    $mockCreate->shouldReceive('execute')->twice()->andReturnUsing(function (array $data, User $actor) use (&$calls, $realCreate) {
        $calls++;
        if ($calls === 1) {
            $pdoEx = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: partner_listing_imports.partner_id, partner_listing_imports.external_listing_id');
            $pdoEx->errorInfo = ['23000', 19, 'UNIQUE constraint failed: partner_listing_imports.partner_id, partner_listing_imports.external_listing_id'];

            throw new QueryException('sqlite', 'insert into partner_listing_imports', [], $pdoEx);
        }

        return $realCreate->execute($data, $actor);
    });

    $service = new PartnerListingFeedIngestionService(
        $mockCreate,
        app(\App\Domains\Property\Actions\UpdatePropertyAction::class),
        app(\App\Domains\Geography\Services\GeographyConsistencyValidator::class),
    );

    $summary = $service->ingest($feed, [phase43Item('EXT-RACE-1', ['title' => 'Reconciled Via Race Retry'])], $admin);

    expect($summary['imported'])->toBe(1)
        ->and($summary['rejected'])->toBe(0)
        ->and(Property::count())->toBe(1)
        ->and(Property::first()->title)->toBe('Reconciled Via Race Retry');

    // 2. Unrelated QueryException (e.g. NOT NULL constraint) must NOT trigger retry and must reject safely
    $nonUniqueCreate = Mockery::mock(CreatePropertyAction::class);
    $nonUniqueCreate->shouldReceive('execute')->once()->andReturnUsing(function () {
        $pdoEx = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 NOT NULL constraint failed: properties.slug');
        $pdoEx->errorInfo = ['23000', 19, 'NOT NULL constraint failed: properties.slug'];

        throw new QueryException('sqlite', 'insert into properties', [], $pdoEx);
    });

    $nonUniqueService = new PartnerListingFeedIngestionService(
        $nonUniqueCreate,
        app(\App\Domains\Property\Actions\UpdatePropertyAction::class),
        app(\App\Domains\Geography\Services\GeographyConsistencyValidator::class),
    );

    $nonUniqueSummary = $nonUniqueService->ingest($feed, [phase43Item('EXT-NON-UNIQUE')], $admin);
    $rejectedImport = PartnerListingImport::where('external_listing_id', 'EXT-NON-UNIQUE')->firstOrFail();

    expect($nonUniqueSummary['rejected'])->toBe(1)
        ->and($rejectedImport->status)->toBe(ImportItemStatus::REJECTED)
        ->and($rejectedImport->error_message)->not->toContain('SQLSTATE');
});

it('handles retry exhaustion on repeated duplicate-import QueryException safely without leaking SQL or creating duplicates', function () {
    $admin = phase43Admin();
    $partner = phase43Partner();
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Retry Exhaustion Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);

    PartnerListingImport::create([
        'partner_listing_feed_id' => $feed->id,
        'partner_id'              => $partner->id,
        'external_listing_id'     => 'EXT-EXHAUST-1',
        'property_id'             => null,
        'payload_hash'            => hash('sha256', 'seed'),
        'status'                  => ImportItemStatus::REJECTED,
        'raw_payload'             => [],
        'imported_at'             => now(),
    ]);

    $mockCreate = Mockery::mock(CreatePropertyAction::class);
    $mockCreate->shouldReceive('execute')->twice()->andReturnUsing(function () {
        $pdoEx = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: partner_listing_imports.partner_id, partner_listing_imports.external_listing_id');
        $pdoEx->errorInfo = ['23000', 19, 'UNIQUE constraint failed: partner_listing_imports.partner_id, partner_listing_imports.external_listing_id'];

        throw new QueryException('sqlite', 'insert into partner_listing_imports', [], $pdoEx);
    });

    $service = new PartnerListingFeedIngestionService(
        $mockCreate,
        app(\App\Domains\Property\Actions\UpdatePropertyAction::class),
        app(\App\Domains\Geography\Services\GeographyConsistencyValidator::class),
    );

    $summary = $service->ingest($feed, [phase43Item('EXT-EXHAUST-1')], $admin);
    $import = PartnerListingImport::where('partner_id', $partner->id)
        ->where('external_listing_id', 'EXT-EXHAUST-1')
        ->firstOrFail();

    expect($summary['rejected'])->toBe(1)
        ->and($summary['imported'])->toBe(0)
        ->and(Property::count())->toBe(0)
        ->and(PartnerListingImport::count())->toBe(1)
        ->and($import->status)->toBe(ImportItemStatus::REJECTED)
        ->and($import->error_message)->toBe('Concurrent or conflicting import detected for external listing ID.')
        ->and($import->error_message)->not->toContain('SQLSTATE');
});
