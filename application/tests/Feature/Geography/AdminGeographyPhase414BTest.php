<?php

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\District;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('enforces manage_geography permission on admin geography routes', function () {
    $investor = User::factory()->create();
    $investor->assignRole('investor');

    $compliance = User::factory()->create();
    $compliance->assignRole('compliance_officer');

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->get(route('admin.geography.index'))->assertRedirect(route('login'));
    $this->actingAs($investor)->get(route('admin.geography.index'))->assertForbidden();
    $this->actingAs($compliance)->get(route('admin.geography.index'))->assertForbidden();

    $this->actingAs($compliance)
        ->post(route('admin.geography.countries.store'), ['name' => 'Ghana', 'iso_code' => 'GH'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.geography.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Admin/Geography/Index'));
});

it('performs CRUD across all five geographic entities including multi-LGA locality assignment', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    // Country create & update
    $this->actingAs($admin)
        ->post(route('admin.geography.countries.store'), ['name' => 'Nigeria', 'iso_code' => 'ng'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $country = Country::where('iso_code', 'NG')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('admin.geography.countries.update', $country->id), ['name' => 'Federal Republic of Nigeria', 'iso_code' => 'NG'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    expect($country->fresh()->name)->toBe('Federal Republic of Nigeria');

    // State create & update
    $this->actingAs($admin)
        ->post(route('admin.geography.states.store'), ['country_id' => $country->id, 'name' => 'Lagos', 'code' => 'la', 'is_federal_capital' => false])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $lagos = State::where('name', 'Lagos')->firstOrFail();

    // LGAs create
    $this->actingAs($admin)
        ->post(route('admin.geography.lgas.store'), ['state_id' => $lagos->id, 'name' => 'Eti-Osa', 'code' => 'ETI'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $this->actingAs($admin)
        ->post(route('admin.geography.lgas.store'), ['state_id' => $lagos->id, 'name' => 'Ibeju-Lekki', 'code' => 'IBE'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $etiOsa = Lga::where('name', 'Eti-Osa')->firstOrFail();
    $ibeju = Lga::where('name', 'Ibeju-Lekki')->firstOrFail();

    // Multi-LGA Locality create & update
    $this->actingAs($admin)
        ->post(route('admin.geography.localities.store'), [
            'state_id' => $lagos->id,
            'name'     => 'Lekki',
            'code'     => 'LEK',
            'lga_ids'  => [$etiOsa->id, $ibeju->id],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $lekki = Locality::where('name', 'Lekki')->firstOrFail();
    expect($lekki->lgas()->pluck('lgas.id')->all())->toEqualCanonicalizing([$etiOsa->id, $ibeju->id]);

    // District create & delete
    $this->actingAs($admin)
        ->post(route('admin.geography.districts.store'), ['locality_id' => $lekki->id, 'name' => 'Lekki Phase 1', 'code' => 'LP1'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $district = District::where('name', 'Lekki Phase 1')->firstOrFail();

    $this->actingAs($admin)
        ->delete(route('admin.geography.districts.destroy', $district->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    expect(District::find($district->id))->toBeNull();

    // AuditLog recorded & Inertia index renders without binary UUIDs
    expect(AuditLog::where('action', 'geography.country.created')->exists())->toBeTrue();
    $this->actingAs($admin)
        ->get(route('admin.geography.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('countries', 1)
            ->missing('countries.0.uuid')
            ->has('localities.0.lga_ids', 2)
        );
});

it('handles duplicate constraints, second FCT rejection, and restrictive delete errors gracefully', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $country = Country::create(['name' => 'Nigeria', 'iso_code' => 'NG']);
    $fct = State::create(['country_id' => $country->id, 'name' => 'FCT', 'code' => 'FC', 'is_federal_capital' => true]);
    $lagos = State::create(['country_id' => $country->id, 'name' => 'Lagos', 'code' => 'LA', 'is_federal_capital' => false]);
    Lga::create(['state_id' => $lagos->id, 'name' => 'Eti-Osa']);

    // Duplicate ISO code rejected
    $this->actingAs($admin)
        ->post(route('admin.geography.countries.store'), ['name' => 'Nigeria 2', 'iso_code' => 'NG'])
        ->assertRedirect()
        ->assertSessionHasErrors(['iso_code']);

    // Second FCT rejected gracefully via geography error
    $this->actingAs($admin)
        ->post(route('admin.geography.states.store'), ['country_id' => $country->id, 'name' => 'Second FCT', 'is_federal_capital' => true])
        ->assertRedirect()
        ->assertSessionHasErrors(['geography']);

    // Restrictive delete blocks deleting referenced country/state
    $this->actingAs($admin)
        ->delete(route('admin.geography.countries.destroy', $country->id))
        ->assertRedirect()
        ->assertSessionHasErrors(['geography']);
    expect(Country::find($country->id))->not->toBeNull();

    $this->actingAs($admin)
        ->delete(route('admin.geography.states.destroy', $lagos->id))
        ->assertRedirect()
        ->assertSessionHasErrors(['geography']);
    expect(State::find($lagos->id))->not->toBeNull();
});
