<?php

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\State;
use App\Domains\Partner\Enums\ApiPullAuthType;
use App\Domains\Partner\Enums\FeedSourceType;
use App\Domains\Partner\Enums\FeedStatus;
use App\Domains\Partner\Enums\PartnerMemberRole;
use App\Domains\Partner\Enums\PartnerMemberStatus;
use App\Domains\Partner\Enums\PartnerType;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Jobs\SyncPartnerApiFeedJob;
use App\Domains\Partner\Models\Partner;
use App\Domains\Partner\Models\PartnerListingFeed;
use App\Domains\Partner\Models\PartnerListingImport;
use App\Domains\Partner\Models\PartnerUser;
use App\Domains\Partner\Services\PartnerApiPullService;
use App\Domains\Partner\Services\PartnerListingFeedIngestionService;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
    $this->seed(GeographySeeder::class);
});

function phase411Admin(): User
{
    $admin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $admin->givePermissionTo('manage_partners');

    return $admin;
}

function phase411Partner(): Partner
{
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();

    return Partner::create([
        'name'                => 'API Partner ' . uniqid(),
        'slug'                => 'api-partner-' . uniqid(),
        'partner_type'        => PartnerType::AGENCY,
        'verification_status' => PartnerVerificationStatus::VERIFIED,
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
    ]);
}

function bindPublicDnsMock(string $resolvedIp = '93.184.216.34'): PartnerApiPullService
{
    $service = new class(app(PartnerListingFeedIngestionService::class), $resolvedIp) extends PartnerApiPullService {
        public function __construct(
            PartnerListingFeedIngestionService $ingestionService,
            private readonly string $mockIp,
        ) {
            parent::__construct($ingestionService);
        }

        protected function resolveHostIps(string $host): array
        {
            return [$this->mockIp];
        }
    };

    app()->instance(PartnerApiPullService::class, $service);

    return $service;
}

it('enforces admin authorization and 404 feed ownership on api_pull config and sync endpoints', function () {
    $partnerA = phase411Partner();
    $partnerB = phase411Partner();
    $feedA = PartnerListingFeed::create([
        'partner_id'  => $partnerA->id,
        'name'        => 'API Feed A',
        'source_type' => FeedSourceType::API_PULL,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $partnerOwner = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $partnerOwner->assignRole('investor');
    PartnerUser::create([
        'partner_id' => $partnerA->id,
        'user_id'    => $partnerOwner->id,
        'role'       => PartnerMemberRole::OWNER,
        'status'     => PartnerMemberStatus::ACTIVE,
        'joined_at'  => now(),
    ]);

    // Partner owner cannot configure or sync api_pull
    $this->actingAs($partnerOwner)
        ->patch(route('admin.partners.feeds.api_config', [$partnerA->id, $feedA->id]), [
            'endpoint_url' => 'https://partner.example.com/feed.json',
            'auth_type'    => ApiPullAuthType::NONE->value,
        ])
        ->assertForbidden();

    $this->actingAs($partnerOwner)
        ->post(route('admin.partners.feeds.sync', [$partnerA->id, $feedA->id]))
        ->assertForbidden();

    $admin = phase411Admin();
    $this->actingAs($admin)
        ->patch(route('admin.partners.feeds.api_config', [$partnerB->id, $feedA->id]), [
            'endpoint_url' => 'https://partner.example.com/feed.json',
            'auth_type'    => ApiPullAuthType::NONE->value,
        ])
        ->assertNotFound();

    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.sync', [$partnerB->id, $feedA->id]))
        ->assertNotFound();
});

it('blocks SSRF schemes, embedded credentials, non-443 ports, raw IPs, private/metadata IPs, and redirects', function () {
    $svc = app(PartnerApiPullService::class);

    // IP range checks
    foreach (['127.0.0.1', '10.0.0.1', '172.16.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '::1', 'fe80::1', 'fc00::1', '::ffff:127.0.0.1'] as $blockedIp) {
        expect($svc->isPublicIp($blockedIp))->toBeFalse();
    }
    expect($svc->isPublicIp('93.184.216.34'))->toBeTrue();

    // URL validation checks
    foreach ([
        'http://partner.example.com/feed.json',
        'file:///etc/passwd',
        'https://user:pass@partner.example.com/feed.json',
        'https://partner.example.com:8443/feed.json',
        'https://127.0.0.1/feed.json',
        'https://169.254.169.254/latest/meta-data/',
    ] as $badUrl) {
        expect(fn () => $svc->validateAndResolveUrl($badUrl))->toThrow(InvalidArgumentException::class);
    }

    // DNS resolving to cloud metadata IP is blocked
    $metadataDnsSvc = bindPublicDnsMock('169.254.169.254');
    expect(fn () => $metadataDnsSvc->validateAndResolveUrl('https://rebind.example.com/feed.json'))
        ->toThrow(InvalidArgumentException::class);

    // 3xx Redirect is rejected during pull
    $pullSvc = bindPublicDnsMock('93.184.216.34');
    $admin = phase411Admin();
    $partner = phase411Partner();
    $feed = PartnerListingFeed::create([
        'partner_id'   => $partner->id,
        'name'         => 'Redirect Feed',
        'source_type'  => FeedSourceType::API_PULL,
        'status'       => FeedStatus::ACTIVE,
        'endpoint_url' => 'https://partner.example.com/feed.json',
        'auth_type'    => ApiPullAuthType::NONE,
    ]);

    Http::fake([
        'https://partner.example.com/*' => Http::response('', 302, ['Location' => 'https://169.254.169.254/']),
    ]);

    expect(fn () => $pullSvc->pull($feed, $admin))->toThrow(InvalidArgumentException::class);
    expect($feed->fresh()->last_sync_status)->toBe('failed')
        ->and(AuditLog::where('action', 'partner.feed.api_sync_failed')->exists())->toBeTrue();
});

it('encrypts credentials, masks them in Inertia props, and preserves secrets when omitted on update', function () {
    bindPublicDnsMock('93.184.216.34');
    $admin = phase411Admin();
    $partner = phase411Partner();
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Auth Feed',
        'source_type' => FeedSourceType::API_PULL,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $secret = 'super-secret-partner-token-999';

    $this->actingAs($admin)
        ->patch(route('admin.partners.feeds.api_config', [$partner->id, $feed->id]), [
            'endpoint_url'          => 'https://partner.example.com/listings.json',
            'auth_type'             => ApiPullAuthType::BEARER_TOKEN->value,
            'secret'                => $secret,
            'sync_interval_minutes' => 60,
        ])
        ->assertRedirect();

    $rawDbValue = DB::table('partner_listing_feeds')->where('id', $feed->id)->value('encrypted_credentials');
    expect($rawDbValue)->not->toContain($secret)
        ->and($feed->fresh()->encrypted_credentials)->toBe(['secret' => $secret])
        ->and($feed->fresh()->toArray())->not->toHaveKey('encrypted_credentials');

    $audit = AuditLog::where('action', 'partner.feed.api_configured')->firstOrFail();
    expect(json_encode($audit->new_values))->not->toContain($secret);

    // Updating interval without supplying secret preserves existing encrypted_credentials
    $this->actingAs($admin)
        ->patch(route('admin.partners.feeds.api_config', [$partner->id, $feed->id]), [
            'endpoint_url'          => 'https://partner.example.com/listings.json',
            'auth_type'             => ApiPullAuthType::BEARER_TOKEN->value,
            'secret'                => '',
            'sync_interval_minutes' => 120,
        ])
        ->assertRedirect();

    expect($feed->fresh()->encrypted_credentials)->toBe(['secret' => $secret]);

    // Inertia props mask credentials
    $this->actingAs($admin)
        ->get(route('admin.partners.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('partners.0.feeds.0.api_config.has_credentials', true)
            ->where('partners.0.feeds.0.api_config.endpoint_url', 'https://partner.example.com/listings.json')
            ->missing('partners.0.feeds.0.api_config.secret')
            ->missing('partners.0.feeds.0.encrypted_credentials')
        );
});

it('dispatches SyncPartnerApiFeedJob and ingests valid items as DRAFT while rejecting oversized responses', function () {
    $pullSvc = bindPublicDnsMock('93.184.216.34');
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();

    $admin = phase411Admin();
    $partner = phase411Partner();
    $feed = PartnerListingFeed::create([
        'partner_id'            => $partner->id,
        'name'                  => 'Queued API Feed',
        'source_type'           => FeedSourceType::API_PULL,
        'status'                => FeedStatus::ACTIVE,
        'endpoint_url'          => 'https://partner.example.com/listings.json',
        'auth_type'             => ApiPullAuthType::API_KEY_HEADER,
        'auth_header_name'      => 'X-Partner-Key',
        'encrypted_credentials' => ['secret' => 'key-123'],
    ]);

    Bus::fake();
    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.sync', [$partner->id, $feed->id]))
        ->assertRedirect();
    Bus::assertDispatched(SyncPartnerApiFeedJob::class, fn ($job) => $job->feedId === $feed->id);

    // Execute job against faked HTTPS response
    Http::fake([
        'https://partner.example.com/*' => Http::sequence()
            ->push([
                'items' => [[
                    'external_listing_id' => 'API-EXT-1',
                    'title'               => 'Ikoyi API Villa',
                    'property_type'       => PropertyType::RESIDENTIAL->value,
                    'investment_model'    => InvestmentModel::WHOLE->value,
                    'currency'            => 'NGN',
                    'price_total'         => 110000000,
                    'location_address'    => '1 Glover Road',
                    'location_city'       => 'Ikoyi',
                    'location_state'      => 'Lagos',
                    'description'         => 'Synced from partner API.',
                    'country_id'          => $ng->id,
                    'state_id'            => $lagos->id,
                    'lga_id'              => $etiOsa->id,
                    'status'              => PropertyStatus::ACTIVE->value,
                ]],
            ], 200)
            ->push(str_repeat('A', PartnerApiPullService::MAX_RESPONSE_BYTES + 10), 200),
    ]);

    (new SyncPartnerApiFeedJob($feed->id, $admin->id))->handle($pullSvc);

    $import = PartnerListingImport::where('external_listing_id', 'API-EXT-1')->firstOrFail();
    $property = Property::findOrFail($import->property_id);

    expect($property->status)->toBe(PropertyStatus::DRAFT)
        ->and($feed->fresh()->last_sync_status)->toBe('success')
        ->and(AuditLog::where('action', 'partner.feed.api_synced')->exists())->toBeTrue();

    Http::assertSent(fn ($req) => $req->hasHeader('X-Partner-Key', 'key-123'));

    // Second call returns > 2 MB response -> rejected safely
    expect(fn () => (new SyncPartnerApiFeedJob($feed->id, $admin->id))->handle($pullSvc))
        ->toThrow(InvalidArgumentException::class);

    expect($feed->fresh()->last_sync_status)->toBe('failed');
});
