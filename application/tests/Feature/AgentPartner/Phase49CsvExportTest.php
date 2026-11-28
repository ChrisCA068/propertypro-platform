<?php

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
use App\Domains\Partner\Services\PartnerListingFeedIngestionService;
use App\Domains\Property\Actions\CreatePropertyAction;
use App\Domains\Property\Actions\SubmitPropertyEnquiryAction;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyEnquiry;
use App\Models\User;
use App\Support\CsvExportService;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
    $this->seed(GeographySeeder::class);
});

function phase49Partner(PartnerVerificationStatus $status = PartnerVerificationStatus::VERIFIED): Partner
{
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();

    return Partner::create([
        'name'                => 'Export Partner ' . uniqid(),
        'slug'                => 'export-partner-' . uniqid(),
        'partner_type'        => PartnerType::AGENCY,
        'verification_status' => $status,
        'country_id'          => $ng->id,
        'state_id'            => $lagos->id,
    ]);
}

function phase49Member(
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

it('neutralizes spreadsheet formula prefixes at export boundary without mutating stored values', function () {
    $svc = app(CsvExportService::class);

    expect($svc->sanitizeCell('=CMD()'))->toBe("'=CMD()")
        ->and($svc->sanitizeCell('+1+1'))->toBe("'+1+1")
        ->and($svc->sanitizeCell('-2+3'))->toBe("'-2+3")
        ->and($svc->sanitizeCell('@SUM(A1)'))->toBe("'@SUM(A1)")
        ->and($svc->sanitizeCell("\t=1+1"))->toBe("'\t=1+1")
        ->and($svc->sanitizeCell("\r=1+1"))->toBe("'\r=1+1")
        ->and($svc->sanitizeCell('  =1+1'))->toBe("'  =1+1")
        ->and($svc->sanitizeCell('Normal Title'))->toBe('Normal Title');
});

it('exports filtered admin and partner feed imports with formula neutralization, authorization, and field isolation', function () {
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();

    $admin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $admin->givePermissionTo('manage_partners');

    $partnerA = phase49Partner();
    $partnerB = phase49Partner();
    $unverified = phase49Partner(PartnerVerificationStatus::PENDING);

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

    $memberA = phase49Member($partnerA, PartnerMemberRole::MEMBER, PartnerMemberStatus::ACTIVE);
    $suspendedA = phase49Member($partnerA, PartnerMemberRole::OWNER, PartnerMemberStatus::SUSPENDED);
    $unverifiedOwner = phase49Member($unverified, PartnerMemberRole::OWNER, PartnerMemberStatus::ACTIVE);

    app(PartnerListingFeedIngestionService::class)->ingest($feedA, [
        [
            'external_listing_id' => '=EXT-FORMULA-1',
            'title'               => '+Luxury "Skyline", Villa',
            'property_type'       => PropertyType::RESIDENTIAL->value,
            'investment_model'    => InvestmentModel::WHOLE->value,
            'currency'            => 'NGN',
            'price_total'         => 95000000,
            'location_address'    => '10 Admiralty Way',
            'location_city'       => 'Lekki',
            'location_state'      => 'Lagos',
            'description'         => 'Valid listing with formula title.',
            'country_id'          => $ng->id,
            'state_id'            => $lagos->id,
            'lga_id'              => $etiOsa->id,
        ],
        [
            'external_listing_id' => 'EXT-REJECT-1',
            'title'               => 'Bad Currency',
            'property_type'       => PropertyType::RESIDENTIAL->value,
            'investment_model'    => InvestmentModel::WHOLE->value,
            'currency'            => 'USD',
            'price_total'         => 1000,
            'location_address'    => '10 Admiralty Way',
            'location_city'       => 'Lekki',
            'location_state'      => 'Lagos',
            'description'         => 'Rejected item.',
        ],
    ], $admin);

    // 1. Authorization & 404 checks
    $this->actingAs($memberA)->get(route('admin.partners.feeds.imports.export', [$partnerA->id, $feedA->id]))->assertForbidden();
    $this->actingAs($admin)->get(route('admin.partners.feeds.imports.export', [$partnerB->id, $feedA->id]))->assertNotFound();

    $this->actingAs($suspendedA)->get(route('partner.feeds.imports.export', [$partnerA->id, $feedA->id]))->assertForbidden();
    $this->actingAs($unverifiedOwner)->get(route('partner.feeds.imports.export', [$unverified->id, $feedA->id]))->assertForbidden();
    $this->actingAs($memberA)->get(route('partner.feeds.imports.export', [$partnerB->id, $feedB->id]))->assertForbidden();
    $this->actingAs($memberA)->get(route('partner.feeds.imports.export', [$partnerA->id, $feedB->id]))->assertNotFound();

    // 2. Admin export filtered by imported status includes Property UUID and neutralizes formulas
    $adminResponse = $this->actingAs($admin)
        ->get(route('admin.partners.feeds.imports.export', [$partnerA->id, $feedA->id, 'status' => ImportItemStatus::IMPORTED->value]));
    $adminResponse->assertOk();
    $adminCsv = $adminResponse->streamedContent();

    $importedProp = Property::firstOrFail();
    expect($adminCsv)->toContain('Property UUID')
        ->and($adminCsv)->toContain($importedProp->uuid)
        ->and($adminCsv)->toContain("'=EXT-FORMULA-1")
        ->and($adminCsv)->toContain("'+Luxury \"\"Skyline\"\", Villa")
        ->and($adminCsv)->not->toContain('EXT-REJECT-1');

    // Stored DB values remain unmutated
    expect($importedProp->title)->toBe('+Luxury "Skyline", Villa')
        ->and(PartnerListingImport::where('external_listing_id', '=EXT-FORMULA-1')->exists())->toBeTrue();

    // 3. Partner MEMBER export succeeds, omits Property UUID, and respects search filter
    $partnerResponse = $this->actingAs($memberA)
        ->get(route('partner.feeds.imports.export', [$partnerA->id, $feedA->id, 'search' => 'REJECT']));
    $partnerResponse->assertOk();
    $partnerCsv = $partnerResponse->streamedContent();

    expect($partnerCsv)->not->toContain('Property UUID')
        ->and($partnerCsv)->not->toContain($importedProp->uuid)
        ->and($partnerCsv)->toContain('EXT-REJECT-1')
        ->and($partnerCsv)->not->toContain('EXT-FORMULA-1');
});

it('exports filtered property enquiries for admins with formula neutralization and blocks non-admins', function () {
    $admin = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $admin->assignRole('admin');

    $investor = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $investor->assignRole('investor');

    $agent = User::factory()->create(['account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    $agent->assignRole('agent');

    $property = app(CreatePropertyAction::class)->execute([
        'title'            => 'Enquiry Export Property',
        'property_type'    => PropertyType::RESIDENTIAL->value,
        'investment_model' => InvestmentModel::WHOLE->value,
        'currency'         => 'NGN',
        'price_total'      => 50000000,
        'location_address' => '1 Broad Street',
        'location_city'    => 'Lagos',
        'location_state'   => 'Lagos',
        'description'      => 'Property for enquiry export test.',
        'status'           => PropertyStatus::ACTIVE->value,
    ], $admin);

    $enquiry = app(SubmitPropertyEnquiryAction::class)->execute($property, [
        'first_name' => '=HYPERLINK("http://evil")',
        'last_name'  => 'Prospect',
        'email'      => 'prospect@example.com',
        'message'    => 'Hello',
    ]);

    $this->actingAs($investor)->get(route('admin.enquiries.export'))->assertForbidden();
    $this->actingAs($agent)->get(route('admin.enquiries.export'))->assertForbidden();

    $response = $this->actingAs($admin)->get(route('admin.enquiries.export', ['assignment' => 'unassigned']));
    $response->assertOk();
    $csv = $response->streamedContent();

    expect($csv)->toContain("'=HYPERLINK(")
        ->and($csv)->toContain('pending_regional_assignment')
        ->and(PropertyEnquiry::findOrFail($enquiry->id)->first_name)->toBe('=HYPERLINK("http://evil")');
});
