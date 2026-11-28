<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Events\AgentReviewedEvent;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Agent\Services\AgentTerritoryService;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Financial\Models\LedgerAccount;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\State;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Events\InvestmentAllottedEvent;
use App\Domains\Investment\Models\Investment;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\Partner\Enums\ApiPullAuthType;
use App\Domains\Partner\Enums\FeedSourceType;
use App\Domains\Partner\Enums\FeedStatus;
use App\Domains\Partner\Enums\PartnerType;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Models\Partner;
use App\Domains\Partner\Models\PartnerListingFeed;
use App\Domains\Partner\Services\PartnerApiPullService;
use App\Domains\Partner\Services\PartnerListingFeedIngestionService;
use App\Domains\Property\Actions\CreatePropertyAction;
use App\Domains\Property\Actions\SchedulePropertyInspectionAction;
use App\Domains\Property\Actions\SubmitPropertyEnquiryAction;
use App\Domains\Property\Actions\UpdateInspectionStatusAction;
use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\RentalYield\Actions\ApproveAndExecuteRentalDistributionAction;
use App\Domains\RentalYield\Enums\RentalDistributionStatus;
use App\Domains\RentalYield\Enums\RentalSettlementStatus;
use App\Domains\RentalYield\Models\PropertyRentalDistribution;
use App\Domains\RentalYield\Models\PropertyRentalSettlement;
use App\Models\User;
use App\Notifications\PlatformAlertNotification;
use App\Support\SafeNotificationDispatcher;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
    $this->seed(GeographySeeder::class);
});

function phase51User(string $role = 'investor'): User
{
    $user = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $user->assignRole($role);

    return $user;
}

function phase51Property(User $creator, array $geo = []): Property
{
    return app(CreatePropertyAction::class)->execute(array_merge([
        'title'            => 'Notification Property ' . uniqid(),
        'property_type'    => PropertyType::RESIDENTIAL->value,
        'investment_model' => InvestmentModel::WHOLE->value,
        'currency'         => 'NGN',
        'price_total'      => 80000000,
        'location_address' => '12 Ikoyi Crescent',
        'location_city'    => 'Ikoyi',
        'location_state'   => 'Lagos',
        'description'      => 'Property for notification testing.',
        'status'           => PropertyStatus::ACTIVE->value,
    ], $geo), $creator);
}

it('paginates, filters, marks read, and enforces cross-user 404 isolation in notification center', function () {
    $userA = phase51User('investor');
    $userB = phase51User('investor');
    $dispatcher = app(SafeNotificationDispatcher::class);

    for ($i = 1; $i <= 22; $i++) {
        $dispatcher->sendUnique($userA, new PlatformAlertNotification(
            title: "Alert {$i}",
            message: "Message {$i}",
            category: 'system',
            actionUrl: '/dashboard',
            dedupKey: "test:alert:{$i}",
        ));
    }

    $dispatcher->sendUnique($userB, new PlatformAlertNotification(
        title: 'User B Private Alert',
        message: 'Private',
        category: 'system',
        dedupKey: 'test:userb:1',
    ));

    // Inertia shares unread_count and recent 5
    $this->actingAs($userA)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Notifications/Index')
            ->has('notifications.data', 20)
            ->where('unreadCount', 22)
            ->where('auth.notifications.unread_count', 22)
            ->has('auth.notifications.recent', 5)
        );

    $firstNotificationId = $userA->notifications()->first()->id;
    $userBNotificationId = $userB->notifications()->first()->id;

    // Cross-user markRead returns 404
    $this->actingAs($userA)
        ->patch(route('notifications.read', $userBNotificationId))
        ->assertNotFound();

    // Mark individual notification read
    $this->actingAs($userA)
        ->patch(route('notifications.read', $firstNotificationId))
        ->assertRedirect();

    expect($userA->unreadNotifications()->count())->toBe(21);

    // Unread filter returns 20 on page 1
    $this->actingAs($userA)
        ->get(route('notifications.index', ['filter' => 'unread']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('unreadCount', 21)->has('notifications.data', 20));

    // Mark all read affects only userA
    $this->actingAs($userA)
        ->post(route('notifications.read_all'))
        ->assertRedirect();

    expect($userA->unreadNotifications()->count())->toBe(0)
        ->and($userB->unreadNotifications()->count())->toBe(1);
});

it('dispatches all nine operational triggers to exact intended recipients without sensitive data', function () {
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();

    $admin = phase51User('admin');
    $admin->givePermissionTo('manage_partners');
        $admin->givePermissionTo('review_kyc');

    $nonPartnerUser = phase51User('investor'); // investor role lacks manage_partners
    $investor = phase51User('investor');

    $agent = phase51User('agent');
    $agentProfile = AgentProfile::create([
        'user_id'          => $agent->id,
        'agency_name'      => 'Alert Realty',
        'business_address' => '1 Broad St',
        'city'             => 'Lagos',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'agent_status'     => AgentStatus::APPROVED,
    ]);
    app(AgentTerritoryService::class)->assign($agentProfile, ['country_id' => $ng->id, 'state_id' => $lagos->id], null, true);

    $otherAgent = phase51User('agent');
    $property = phase51Property($admin, ['country_id' => $ng->id, 'state_id' => $lagos->id]);

    // 1. Agent notified on regional enquiry assignment (no prospect email/phone leaked)
    app(SubmitPropertyEnquiryAction::class)->execute($property, [
        'first_name' => 'Secret',
        'last_name'  => 'Prospect',
        'email'      => 'secret-prospect@example.com',
        'phone'      => '08012345678',
        'message'    => 'Call me.',
    ], $investor);

    $enquiryNotif = $agent->notifications()->where('data->category', 'enquiry')->first();
    expect($enquiryNotif)->not->toBeNull()
        ->and(json_encode($enquiryNotif->data))->not->toContain('secret-prospect@example.com')
        ->and(json_encode($enquiryNotif->data))->not->toContain('08012345678')
        ->and($otherAgent->notifications()->count())->toBe(0);

    // 2. Agent notified on inspection assignment; 3. Investor notified on inspection update
    $inspection = app(SchedulePropertyInspectionAction::class)->execute($property, $investor, [
        'inspection_date' => now()->addDays(2)->toDateString(),
        'time_slot'       => '10:00 AM',
    ]);
    expect($agent->notifications()->where('data->category', 'inspection')->count())->toBe(1)
        ->and($otherAgent->notifications()->count())->toBe(0);

    app(UpdateInspectionStatusAction::class)->execute($inspection, InspectionStatus::CONFIRMED, $admin, 'Confirmed.');
    expect($investor->notifications()->where('data->category', 'inspection')->count())->toBe(1);

    // 4. Investor notified on InvestmentAllottedEvent
    $investment = Investment::create([
        'uuid'             => (string) \Illuminate\Support\Str::uuid(),
        'user_id'          => $investor->id,
        'property_id'      => $property->id,
        'investment_model' => InvestmentModel::WHOLE,
        'units_count'      => 1,
        'unit_price'       => 80000000,
        'total_amount'     => 80000000,
        'currency'         => 'NGN',
        'status'           => InvestmentStatus::ALLOTTED,
    ]);
    event(new InvestmentAllottedEvent($investment));
    expect($investor->notifications()->where('data->category', 'investment')->count())->toBe(1);

    // 5. Investor notified on dividend distribution
    $ledgerService = app(LedgerService::class);
    $escrow = $ledgerService->getOrCreateSystemAccount('SYS-RENTAL-ESCROW-NGN', 'Escrow', \App\Domains\Financial\Enums\AccountType::ASSET, 'NGN');
    $seedAccount = $ledgerService->getOrCreateSystemAccount('SYS-REVENUE-NGN', 'Seed', \App\Domains\Financial\Enums\AccountType::REVENUE, 'NGN');
    $ledgerService->post('NGN', 'Fund Escrow', [
        ['account' => $seedAccount, 'direction' => \App\Domains\Financial\Enums\PostingDirection::DEBIT, 'amount' => 1000000],
        ['account' => $escrow, 'direction' => \App\Domains\Financial\Enums\PostingDirection::CREDIT, 'amount' => 1000000],
    ]);

    $ownershipRecord = \App\Domains\LegalOwnership\Models\PropertyOwnershipRecord::create([
        'uuid'                 => (string) \Illuminate\Support\Str::uuid(),
        'certificate_number'   => 'CERT-' . uniqid(),
        'property_id'          => $property->id,
        'user_id'              => $investor->id,
        'investment_id'        => $investment->id,
        'ownership_percentage' => 100,
        'units_count'          => 1,
        'acquisition_value'    => 80000000,
        'acquisition_date'      => now()->toDateString(),
        'legal_instrument_type' => 'deed_of_assignment',
        'status'                => \App\Domains\LegalOwnership\Enums\OwnershipStatus::LEGALLY_CONFIRMED,
    ]);

    $distribution = PropertyRentalDistribution::create([
        'uuid'                        => (string) \Illuminate\Support\Str::uuid(),
        'property_id'                 => $property->id,
        'distribution_date'           => now()->toDateString(),
        'period_start_date'           => now()->subMonth()->toDateString(),
        'period_end_date'             => now()->toDateString(),
        'gross_rental_revenue'        => 100000,
        'operating_expenses'          => 0,
        'management_fees'             => 0,
        'net_operating_income'        => 100000,
        'statutory_tax_rate'          => 0,
        'total_tax_withheld'          => 0,
        'net_distributable_dividends' => 100000,
        'currency'                    => 'NGN',
        'status'                      => RentalDistributionStatus::CALCULATED,
    ]);
    PropertyRentalSettlement::create([
        'uuid'                   => (string) \Illuminate\Support\Str::uuid(),
        'rental_distribution_id' => $distribution->id,
        'ownership_record_id'    => $ownershipRecord->id,
        'user_id'                => $investor->id,
        'ownership_percentage'   => 100,
        'gross_dividend'         => 100000,
        'withholding_tax'        => 0,
        'net_dividend_payable'   => 100000,
        'status'                 => RentalSettlementStatus::PENDING,
    ]);
    app(ApproveAndExecuteRentalDistributionAction::class)->execute($distribution, $admin);
    expect($investor->notifications()->where('data->category', 'dividend')->count())->toBe(1);

    // 6. User notified on KYC review (no BVN/NIN leaked)
    $kycProfile = KycProfile::create([
        'user_id'    => $investor->id,
        'kyc_status' => KycStatus::PENDING_REVIEW,
        'first_name' => 'Test',
        'last_name'  => 'Investor',
        'bvn'        => '22233344455',
    ]);
    $this->actingAs($admin)->patch(route('admin.kyc.update', $kycProfile->id), [
        'kyc_status' => KycStatus::APPROVED->value,
    ])->assertRedirect();

    $kycNotif = $investor->notifications()->where('data->category', 'kyc')->first();
    expect($kycNotif)->not->toBeNull()
        ->and(json_encode($kycNotif->data))->not->toContain('22233344455');

    // 7. Agent user notified on AgentReviewedEvent
    event(new AgentReviewedEvent($agentProfile, AgentStatus::DRAFT, AgentStatus::APPROVED));
    expect($agent->notifications()->where('data->category', 'agent_review')->count())->toBe(1);

    // 8. manage_partners admins notified on quarantined partner feed import
    $partner = Partner::create([
        'name'                => 'Notif Partner',
        'slug'                => 'notif-partner-' . uniqid(),
        'partner_type'        => PartnerType::AGENCY,
        'verification_status' => PartnerVerificationStatus::VERIFIED,
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
    ]);
    $feed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Quarantine Notif Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);
    $ingestion = app(PartnerListingFeedIngestionService::class);
    $item = [
        'external_listing_id' => 'NOTIF-Q-1',
        'title'               => 'Draft Listing',
        'property_type'       => PropertyType::RESIDENTIAL->value,
        'investment_model'    => InvestmentModel::WHOLE->value,
        'currency'            => 'NGN',
        'price_total'         => 50000000,
        'location_address'    => '1 Broad St',
        'location_city'       => 'Lagos',
        'location_state'      => 'Lagos',
        'description'         => 'Draft.',
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
    ];
    $ingestion->ingest($feed, [$item], $admin);
    Property::where('title', 'Draft Listing')->update(['status' => PropertyStatus::ACTIVE->value]);
    $ingestion->ingest($feed, [array_merge($item, ['title' => 'Attempted Overwrite'])], $admin);

    expect($admin->notifications()->where('data->category', 'partner_feed')->count())->toBe(1)
        ->and($nonPartnerUser->notifications()->count())->toBe(0);

    // 9. manage_partners admins notified on API pull failure (without credentials)
    $apiFeed = PartnerListingFeed::create([
        'partner_id'            => $partner->id,
        'name'                  => 'API Fail Feed',
        'source_type'           => FeedSourceType::API_PULL,
        'status'                => FeedStatus::ACTIVE,
        'endpoint_url'          => 'https://partner.example.com/feed.json',
        'auth_type'             => ApiPullAuthType::BEARER_TOKEN,
        'encrypted_credentials' => ['secret' => 'top-secret-token'],
    ]);
    $pullSvc = new class(app(PartnerListingFeedIngestionService::class)) extends PartnerApiPullService {
        protected function resolveHostIps(string $host): array
        {
            return ['93.184.216.34'];
        }
    };
    Http::fake(['https://partner.example.com/*' => Http::response('Bad Gateway', 502)]);
    try {
        $pullSvc->pull($apiFeed, $admin);
    } catch (InvalidArgumentException) {
    }

    $apiNotif = $admin->notifications()->where('data->category', 'api_pull')->first();
    expect($apiNotif)->not->toBeNull()
        ->and(json_encode($apiNotif->data))->not->toContain('top-secret-token')
        ->and($nonPartnerUser->notifications()->count())->toBe(0);
});

it('suppresses duplicates on best-effort dedup_key and suppresses notifications on rolled-back transactions', function () {
    $user = phase51User('investor');
    $dispatcher = app(SafeNotificationDispatcher::class);

    // Rolled-back transaction produces zero notifications
    try {
        DB::transaction(function () use ($user, $dispatcher): void {
            $dispatcher->sendUnique($user, new PlatformAlertNotification(
                title: 'Should Roll Back',
                message: 'Never delivered',
                category: 'system',
                dedupKey: 'rollback:1',
            ));
            throw new RuntimeException('Force rollback');
        });
    } catch (RuntimeException) {
    }

    expect($user->notifications()->count())->toBe(0);

    // Best-effort dedup_key suppresses duplicate notifications
    $alert = new PlatformAlertNotification(
        title: 'Deduplicated Alert',
        message: 'Once only',
        category: 'system',
        dedupKey: 'dedup:same-key',
    );
    $dispatcher->sendUnique($user, $alert);
    $dispatcher->sendUnique($user, $alert);

    expect($user->notifications()->count())->toBe(1);

    // Notification dispatch failure does not break completed business operation
    \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSending::class, function (): void {
        throw new RuntimeException('Simulated notification channel failure');
    });

    $admin = phase51User('admin');
    $property = phase51Property($admin);
    $enquiry = app(SubmitPropertyEnquiryAction::class)->execute($property, [
        'first_name' => 'Resilient',
        'last_name'  => 'Lead',
        'email'      => 'resilient@example.com',
        'message'    => 'Business op must still succeed.',
    ], $user);

    expect($enquiry->exists)->toBeTrue();
});
