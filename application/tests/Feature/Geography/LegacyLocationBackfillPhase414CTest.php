<?php

use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use App\Domains\Geography\Services\LegacyLocationBackfillService;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Estate;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\GeographySeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
    $this->seed(GeographySeeder::class);
});

it('supports dry-run mode without modifying records and maps normalized aliases without inferring LGAs', function () {
    $user = User::factory()->create();
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $fct = State::where('country_id', $ng->id)->where('name', 'FCT')->firstOrFail();
    $lagos = State::where('country_id', $ng->id)->where('name', 'Lagos')->firstOrFail();
    $lekki = Locality::where('state_id', $lagos->id)->where('name', 'Lekki')->firstOrFail();
    $maitama = Locality::where('state_id', $fct->id)->where('name', 'Maitama')->firstOrFail();

    $estate = Estate::create([
        'name'             => 'Legacy Lekki Estate',
        'slug'             => 'legacy-lekki-estate',
        'code'             => 'LL-01',
        'location_address' => '1 Admiralty Way',
        'city'             => '  lekki ',
        'state'            => 'lagos',
        'country'          => 'NG',
        'status'           => PropertyStatus::ACTIVE->value,
        'created_by_id'    => $user->id,
    ]);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Legacy Abuja Property',
        'slug'                  => 'legacy-abuja-property',
        'property_type'         => PropertyType::RESIDENTIAL->value,
        'investment_model'      => InvestmentModel::WHOLE->value,
        'status'                => PropertyStatus::ACTIVE->value,
        'currency'              => 'NGN',
        'price_total'           => 25000000,
        'min_investment_amount' => 2500000,
        'location_address'      => '5 Nile Street',
        'location_city'         => 'Maitama',
        'location_state'        => 'FCT Abuja',
        'location_country'      => 'Nigeria',
        'description'           => 'Legacy Abuja record.',
        'created_by_id'         => $user->id,
    ]);

    // Dry run must not persist changes
    $this->artisan('geography:backfill', ['--dry-run' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Estates: scanned=1, updated=1, skipped_existing=0, unmatched=0, ambiguous=0')
        ->expectsOutputToContain('Properties: scanned=1, updated=1, skipped_existing=0, unmatched=0, ambiguous=0');

    expect($estate->fresh()->country_id)->toBeNull()
        ->and($property->fresh()->state_id)->toBeNull();

    // Real run persists country_id, state_id, locality_id and leaves lga_id/district_id null
    $this->artisan('geography:backfill')->assertSuccessful();

    $estate->refresh();
    $property->refresh();

    expect($estate->country_id)->toBe($ng->id)
        ->and($estate->state_id)->toBe($lagos->id)
        ->and($estate->locality_id)->toBe($lekki->id)
        ->and($estate->lga_id)->toBeNull()
        ->and($estate->district_id)->toBeNull()
        ->and($property->country_id)->toBe($ng->id)
        ->and($property->state_id)->toBe($fct->id)
        ->and($property->locality_id)->toBe($maitama->id)
        ->and($property->lga_id)->toBeNull();

    // Idempotent second run skips existing records
    $second = app(LegacyLocationBackfillService::class)->run(false);
    expect($second['estates']['skipped_existing'])->toBe(1)
        ->and($second['estates']['updated'])->toBe(0)
        ->and($second['properties']['skipped_existing'])->toBe(1)
        ->and($second['properties']['updated'])->toBe(0);
});

it('reports unmatched and ambiguous records without guessing and preserves already-linked records', function () {
    $user = User::factory()->create();
    $ng = Country::where('iso_code', 'NG')->firstOrFail();
    $lagos = State::where('country_id', $ng->id)->where('name', 'Lagos')->firstOrFail();
    $etiOsa = Lga::where('state_id', $lagos->id)->where('name', 'Eti-Osa')->firstOrFail();

    // Create two localities in Lagos sharing code 'DUP' to trigger ambiguity
    Locality::create(['state_id' => $lagos->id, 'name' => 'DupOne', 'code' => 'DUP']);
    Locality::create(['state_id' => $lagos->id, 'name' => 'DupTwo', 'code' => 'DUP']);

    $ambiguousEstate = Estate::create([
        'name'             => 'Ambiguous Estate',
        'slug'             => 'ambiguous-estate',
        'code'             => 'AMB-01',
        'location_address' => '10 Unknown Way',
        'city'             => 'DUP',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'status'           => PropertyStatus::ACTIVE->value,
        'created_by_id'    => $user->id,
    ]);

    $unmatchedEstate = Estate::create([
        'name'             => 'Unmatched Estate',
        'slug'             => 'unmatched-estate',
        'code'             => 'UNM-01',
        'location_address' => '99 Nowhere Ave',
        'city'             => 'Atlantis',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'status'           => PropertyStatus::ACTIVE->value,
        'created_by_id'    => $user->id,
    ]);

    // Pre-linked estate must never be overwritten even if legacy text differs
    $existingEstate = Estate::create([
        'name'             => 'Already Linked Estate',
        'slug'             => 'already-linked-estate',
        'code'             => 'EX-01',
        'location_address' => '2 Bourdillon',
        'city'             => 'Atlantis',
        'state'            => 'Lagos',
        'country'          => 'Nigeria',
        'country_id'       => $ng->id,
        'state_id'         => $lagos->id,
        'lga_id'           => $etiOsa->id,
        'status'           => PropertyStatus::ACTIVE->value,
        'created_by_id'    => $user->id,
    ]);

    $report = app(LegacyLocationBackfillService::class)->run(false);

    expect($report['estates']['scanned'])->toBe(3)
        ->and($report['estates']['updated'])->toBe(0)
        ->and($report['estates']['skipped_existing'])->toBe(1)
        ->and($report['estates']['ambiguous'])->toBe(1)
        ->and($report['estates']['unmatched'])->toBe(1)
        ->and($ambiguousEstate->fresh()->country_id)->toBeNull()
        ->and($unmatchedEstate->fresh()->country_id)->toBeNull()
        ->and($existingEstate->fresh()->lga_id)->toBe($etiOsa->id);
});
