<?php

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\State;
use App\Domains\Partner\Enums\FeedSourceType;
use App\Domains\Partner\Enums\FeedStatus;
use App\Domains\Partner\Enums\PartnerMemberRole;
use App\Domains\Partner\Enums\PartnerMemberStatus;
use App\Domains\Partner\Enums\PartnerType;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Models\Partner;
use App\Domains\Partner\Models\PartnerListingFeed;
use App\Domains\Partner\Models\PartnerListingImport;
use App\Domains\Partner\Models\PartnerUser;
use App\Domains\Partner\Services\PartnerCsvFeedParserService;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
    $this->seed(GeographySeeder::class);
});

function phase46Partner(PartnerVerificationStatus $status = PartnerVerificationStatus::VERIFIED): Partner
{
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();

    return Partner::create([
        'name'                => 'CSV Partner ' . uniqid(),
        'slug'                => 'csv-partner-' . uniqid(),
        'partner_type'        => PartnerType::AGENCY,
        'verification_status' => $status,
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
    ]);
}

function phase46Member(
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

function makeCsvUpload(string $content, string $filename = 'listings.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($filename, $content);
}

it('enforces authorization and tenant isolation for admin and partner CSV uploads', function () {
    $partnerA = phase46Partner();
    $partnerB = phase46Partner();
    $unverified = phase46Partner(PartnerVerificationStatus::PENDING);

    $csvFeedA = PartnerListingFeed::create([
        'partner_id'  => $partnerA->id,
        'name'        => 'CSV Feed A',
        'source_type' => FeedSourceType::CSV_UPLOAD,
        'status'      => FeedStatus::ACTIVE,
    ]);
    $csvFeedB = PartnerListingFeed::create([
        'partner_id'  => $partnerB->id,
        'name'        => 'CSV Feed B',
        'source_type' => FeedSourceType::CSV_UPLOAD,
        'status'      => FeedStatus::ACTIVE,
    ]);

    $admin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $admin->givePermissionTo('manage_partners');

    $ownerA = phase46Member($partnerA, PartnerMemberRole::OWNER);
    $adminA = phase46Member($partnerA, PartnerMemberRole::ADMIN);
    $memberA = phase46Member($partnerA, PartnerMemberRole::MEMBER);
    $suspendedA = phase46Member($partnerA, PartnerMemberRole::OWNER, PartnerMemberStatus::SUSPENDED);
    $unverifiedOwner = phase46Member($unverified, PartnerMemberRole::OWNER);

    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();

    $validCsv = implode("\r\n", [
        'external_listing_id,title,property_type,investment_model,currency,price_total,location_address,location_city,location_state,description,country_id,state_id,lga_id,features',
        "CSV-1,Lekki Villa,residential,whole,NGN,90000000,12 Admiralty,Lekki,Lagos,Clean villa,{$ng->id},{$lagos->id},{$etiOsa->id},Pool|Gated",
    ]);

    // Non-admin cannot hit admin upload route
    $this->actingAs($ownerA)
        ->post(route('admin.partners.feeds.upload_csv', [$partnerA->id, $csvFeedA->id]), ['file' => makeCsvUpload($validCsv)])
        ->assertForbidden();

    // MEMBER, suspended member, unverified partner, and cross-partner owner get 403
    foreach ([$memberA, $suspendedA] as $blocked) {
        $this->actingAs($blocked)
            ->post(route('partner.feeds.upload_csv', [$partnerA->id, $csvFeedA->id]), ['file' => makeCsvUpload($validCsv)])
            ->assertForbidden();
    }

    $this->actingAs($unverifiedOwner)
        ->post(route('partner.feeds.upload_csv', [$unverified->id, $csvFeedA->id]), ['file' => makeCsvUpload($validCsv)])
        ->assertForbidden();

    $this->actingAs($ownerA)
        ->post(route('partner.feeds.upload_csv', [$partnerB->id, $csvFeedB->id]), ['file' => makeCsvUpload($validCsv)])
        ->assertForbidden();

    // Mismatched partner/feed returns 404
    $this->actingAs($ownerA)
        ->post(route('partner.feeds.upload_csv', [$partnerA->id, $csvFeedB->id]), ['file' => makeCsvUpload($validCsv)])
        ->assertNotFound();

    // Partner ADMIN and Platform Admin succeed
    $this->actingAs($adminA)
        ->post(route('partner.feeds.upload_csv', [$partnerA->id, $csvFeedA->id]), ['file' => makeCsvUpload($validCsv)])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('admin.partners.feeds.upload_csv', [$partnerA->id, $csvFeedA->id]), [
            'file' => makeCsvUpload(str_replace('CSV-1', 'CSV-2', $validCsv)),
        ])
        ->assertRedirect();

    expect(Property::count())->toBe(2)
        ->and(Property::where('status', PropertyStatus::DRAFT)->count())->toBe(2)
        ->and(AuditLog::where('action', 'partner.portal.csv_submission')->count())->toBe(1)
        ->and(AuditLog::where('action', 'partner.feed.csv_uploaded')->count())->toBe(1);
});

it('rejects non-csv extensions, non-csv_upload feeds, paused feeds, and invalid parser inputs without audit entries', function () {
    $partner = phase46Partner();
    $owner = phase46Member($partner, PartnerMemberRole::OWNER);

    $jsonFeed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'JSON Feed',
        'source_type' => FeedSourceType::JSON_PUSH,
        'status'      => FeedStatus::ACTIVE,
    ]);
    $pausedCsvFeed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Paused CSV Feed',
        'source_type' => FeedSourceType::CSV_UPLOAD,
        'status'      => FeedStatus::PAUSED,
    ]);
    $activeCsvFeed = PartnerListingFeed::create([
        'partner_id'  => $partner->id,
        'name'        => 'Active CSV Feed',
        'source_type' => FeedSourceType::CSV_UPLOAD,
        'status'      => FeedStatus::ACTIVE,
    ]);

    // 1. Reject .txt upload
    $this->actingAs($owner)
        ->post(route('partner.feeds.upload_csv', [$partner->id, $activeCsvFeed->id]), [
            'file' => makeCsvUpload("external_listing_id,title\n1,Test", 'listings.txt'),
        ])
        ->assertSessionHasErrors('file');

    // 2. Reject json_push feed
    $this->actingAs($owner)
        ->post(route('partner.feeds.upload_csv', [$partner->id, $jsonFeed->id]), [
            'file' => makeCsvUpload("external_listing_id,title\n1,Test"),
        ])
        ->assertSessionHasErrors('file');

    // 3. Reject paused csv_upload feed
    $this->actingAs($owner)
        ->post(route('partner.feeds.upload_csv', [$partner->id, $pausedCsvFeed->id]), [
            'file' => makeCsvUpload("external_listing_id,title\n1,Test"),
        ])
        ->assertSessionHasErrors('file');

    expect(AuditLog::where('action', 'partner.portal.csv_submission')->count())->toBe(0);
});

it('enforces RFC CSV parsing, strict headers, 100-row cap, features rules, and original data preservation', function () {
    $parser = app(PartnerCsvFeedParserService::class);

    // 1. RFC CSV: BOM, CRLF, quoted commas, escaped quotes "", multiline description, blank rows, empty trailing fields, + prefix preserved
    $rfcCsv = "\xEF\xBB\xBFexternal_listing_id,title,description,features,min_investment_amount\r\n"
        . "\"EXT-RFC-1\",\"+Luxury \"\"Skyline\"\" Villa, Phase 2\",\"Line 1\r\nLine 2\",\"[\"\"Pool\"\", \"\"Gym\"\"]\",\r\n"
        . ",,,,\r\n"
        . "EXT-RFC-2,=LiteralTitle,Plain desc,Solar|Security,\r\n";

    $parsed = $parser->parseString($rfcCsv);

    expect($parsed)->toHaveCount(2)
        ->and($parsed[0]['title'])->toBe('+Luxury "Skyline" Villa, Phase 2')
        ->and($parsed[0]['description'])->toBe("Line 1\r\nLine 2")
        ->and($parsed[0]['features'])->toBe(['Pool', 'Gym'])
        ->and($parsed[0]['min_investment_amount'])->toBeNull()
        ->and($parsed[1]['title'])->toBe('=LiteralTitle')
        ->and($parsed[1]['features'])->toBe(['Solar', 'Security']);

    // 2. Reject disallowed protected header (status)
    expect(fn () => $parser->parseString("external_listing_id,status\n1,active"))
        ->toThrow(InvalidArgumentException::class);

    // 3. Reject duplicate header after normalization
    expect(fn () => $parser->parseString("external_listing_id, Title ,title\n1,A,B"))
        ->toThrow(InvalidArgumentException::class);

    // 4. Reject > 100 data rows
    $rows = ['external_listing_id,title'];
    for ($i = 1; $i <= 101; $i++) {
        $rows[] = "EXT-{$i},Title {$i}";
    }
    expect(fn () => $parser->parseString(implode("\n", $rows)))
        ->toThrow(InvalidArgumentException::class);

    // 5. Reject JSON object or non-string JSON array in features
    expect(fn () => $parser->parseString("external_listing_id,features\n1,\"{\"\"a\"\":1}\""))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $parser->parseString("external_listing_id,features\n1,\"[123]\""))
        ->toThrow(InvalidArgumentException::class);

    // 6. Reject non-UTF8 / binary content
    expect(fn () => $parser->parseString("external_listing_id,title\n1,\xFF\xFE\x00"))
        ->toThrow(InvalidArgumentException::class);
});

it('shares has_partner_portal flag only for active members of verified partners', function () {
    $verifiedPartner = phase46Partner(PartnerVerificationStatus::VERIFIED);
    $pendingPartner = phase46Partner(PartnerVerificationStatus::PENDING);

    $activeMember = phase46Member($verifiedPartner, PartnerMemberRole::MEMBER, PartnerMemberStatus::ACTIVE);
    $suspendedMember = phase46Member($verifiedPartner, PartnerMemberRole::OWNER, PartnerMemberStatus::SUSPENDED);
    $pendingPartnerOwner = phase46Member($pendingPartner, PartnerMemberRole::OWNER, PartnerMemberStatus::ACTIVE);
    $outsider = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);

    $this->actingAs($activeMember)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.has_partner_portal', true));

    foreach ([$suspendedMember, $pendingPartnerOwner, $outsider] as $user) {
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.has_partner_portal', false));
    }
});
