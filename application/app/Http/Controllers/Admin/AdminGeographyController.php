<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\District;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminGeographyController extends Controller
{
    public function index(): Response
    {
        $countries = Country::query()
            ->select(['id', 'name', 'iso_code'])
            ->withCount('states')
            ->orderBy('name')
            ->get();

        $states = State::query()
            ->select(['id', 'country_id', 'name', 'code', 'is_federal_capital'])
            ->with('country:id,name')
            ->withCount(['lgas', 'localities'])
            ->orderBy('name')
            ->get();

        $lgas = Lga::query()
            ->select(['id', 'state_id', 'name', 'code'])
            ->with('state:id,name')
            ->withCount('localities')
            ->orderBy('name')
            ->get();

        $localities = Locality::query()
            ->select(['id', 'state_id', 'name', 'code'])
            ->with(['state:id,name', 'lgas:id,name'])
            ->withCount('districts')
            ->orderBy('name')
            ->get()
            ->map(fn (Locality $locality) => [
                'id'              => $locality->id,
                'state_id'        => $locality->state_id,
                'name'            => $locality->name,
                'code'            => $locality->code,
                'state'           => $locality->state ? ['id' => $locality->state->id, 'name' => $locality->state->name] : null,
                'lga_ids'         => $locality->lgas->pluck('id')->values()->all(),
                'lga_names'       => $locality->lgas->pluck('name')->values()->all(),
                'districts_count' => $locality->districts_count,
            ]);

        $districts = District::query()
            ->with('locality:id,name,state_id')
            ->orderBy('name')
            ->get(['id', 'locality_id', 'name', 'code']);

        return Inertia::render('Admin/Geography/Index', [
            'countries'  => $countries,
            'states'     => $states,
            'lgas'       => $lgas,
            'localities' => $localities,
            'districts'  => $districts,
        ]);
    }

    public function storeCountry(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'iso_code' => ['required', 'string', 'max:10', 'unique:countries,iso_code'],
        ]);

        try {
            $country = Country::create([
                'name'     => trim($validated['name']),
                'iso_code' => strtoupper(trim($validated['iso_code'])),
            ]);
            $this->audit($request, 'geography.country.created', Country::class, $country->id, null, ['name' => $country->name, 'iso_code' => $country->iso_code]);

            return back()->with('success', "Country [{$country->name}] created.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'Country');
        }
    }

    public function updateCountry(Request $request, Country $country): RedirectResponse
    {
        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'iso_code' => ['required', 'string', 'max:10', Rule::unique('countries', 'iso_code')->ignore($country->id)],
        ]);

        try {
            $old = $country->only(['name', 'iso_code']);
            $country->update([
                'name'     => trim($validated['name']),
                'iso_code' => strtoupper(trim($validated['iso_code'])),
            ]);
            $this->audit($request, 'geography.country.updated', Country::class, $country->id, $old, $country->only(['name', 'iso_code']));

            return back()->with('success', "Country [{$country->name}] updated.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'Country');
        }
    }

    public function destroyCountry(Request $request, Country $country): RedirectResponse
    {
        try {
            $snapshot = $country->only(['name', 'iso_code']);
            $id = $country->id;
            $country->delete();
            $this->audit($request, 'geography.country.deleted', Country::class, $id, $snapshot, null);

            return back()->with('success', "Country [{$snapshot['name']}] deleted.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'Country');
        }
    }

    public function storeState(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'country_id'         => ['required', 'integer', 'exists:countries,id'],
            'name'               => ['required', 'string', 'max:255'],
            'code'               => ['nullable', 'string', 'max:20'],
            'is_federal_capital' => ['nullable', 'boolean'],
        ]);

        try {
            $state = State::create([
                'country_id'         => (int) $validated['country_id'],
                'name'               => trim($validated['name']),
                'code'               => isset($validated['code']) && $validated['code'] !== '' ? strtoupper(trim($validated['code'])) : null,
                'is_federal_capital' => (bool) ($validated['is_federal_capital'] ?? false),
            ]);
            $this->audit($request, 'geography.state.created', State::class, $state->id, null, $state->only(['country_id', 'name', 'code', 'is_federal_capital']));

            return back()->with('success', "State [{$state->name}] created.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'State');
        }
    }

    public function updateState(Request $request, State $state): RedirectResponse
    {
        $validated = $request->validate([
            'country_id'         => ['required', 'integer', 'exists:countries,id'],
            'name'               => ['required', 'string', 'max:255'],
            'code'               => ['nullable', 'string', 'max:20'],
            'is_federal_capital' => ['nullable', 'boolean'],
        ]);

        try {
            $old = $state->only(['country_id', 'name', 'code', 'is_federal_capital']);
            $state->update([
                'country_id'         => (int) $validated['country_id'],
                'name'               => trim($validated['name']),
                'code'               => isset($validated['code']) && $validated['code'] !== '' ? strtoupper(trim($validated['code'])) : null,
                'is_federal_capital' => (bool) ($validated['is_federal_capital'] ?? false),
            ]);
            $this->audit($request, 'geography.state.updated', State::class, $state->id, $old, $state->only(['country_id', 'name', 'code', 'is_federal_capital']));

            return back()->with('success', "State [{$state->name}] updated.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'State');
        }
    }

    public function destroyState(Request $request, State $state): RedirectResponse
    {
        try {
            $snapshot = $state->only(['country_id', 'name', 'code']);
            $id = $state->id;
            $state->delete();
            $this->audit($request, 'geography.state.deleted', State::class, $id, $snapshot, null);

            return back()->with('success', "State [{$snapshot['name']}] deleted.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'State');
        }
    }

    public function storeLga(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'state_id' => ['required', 'integer', 'exists:states,id'],
            'name'     => ['required', 'string', 'max:255', Rule::unique('lgas', 'name')->where('state_id', $request->input('state_id'))],
            'code'     => ['nullable', 'string', 'max:20'],
        ]);

        try {
            $lga = Lga::create([
                'state_id' => (int) $validated['state_id'],
                'name'     => trim($validated['name']),
                'code'     => isset($validated['code']) && $validated['code'] !== '' ? strtoupper(trim($validated['code'])) : null,
            ]);
            $this->audit($request, 'geography.lga.created', Lga::class, $lga->id, null, $lga->only(['state_id', 'name', 'code']));

            return back()->with('success', "LGA [{$lga->name}] created.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'LGA');
        }
    }

    public function updateLga(Request $request, Lga $lga): RedirectResponse
    {
        $validated = $request->validate([
            'state_id' => ['required', 'integer', 'exists:states,id'],
            'name'     => ['required', 'string', 'max:255', Rule::unique('lgas', 'name')->where('state_id', $request->input('state_id'))->ignore($lga->id)],
            'code'     => ['nullable', 'string', 'max:20'],
        ]);

        try {
            $old = $lga->only(['state_id', 'name', 'code']);
            $lga->update([
                'state_id' => (int) $validated['state_id'],
                'name'     => trim($validated['name']),
                'code'     => isset($validated['code']) && $validated['code'] !== '' ? strtoupper(trim($validated['code'])) : null,
            ]);
            $this->audit($request, 'geography.lga.updated', Lga::class, $lga->id, $old, $lga->only(['state_id', 'name', 'code']));

            return back()->with('success', "LGA [{$lga->name}] updated.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'LGA');
        }
    }

    public function destroyLga(Request $request, Lga $lga): RedirectResponse
    {
        try {
            $snapshot = $lga->only(['state_id', 'name', 'code']);
            $id = $lga->id;
            $lga->delete();
            $this->audit($request, 'geography.lga.deleted', Lga::class, $id, $snapshot, null);

            return back()->with('success', "LGA [{$snapshot['name']}] deleted.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'LGA');
        }
    }

    public function storeLocality(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'state_id'  => ['required', 'integer', 'exists:states,id'],
            'name'      => ['required', 'string', 'max:255', Rule::unique('localities', 'name')->where('state_id', $request->input('state_id'))],
            'code'      => ['nullable', 'string', 'max:20'],
            'lga_ids'   => ['nullable', 'array'],
            'lga_ids.*' => ['integer', Rule::exists('lgas', 'id')->where('state_id', $request->input('state_id'))],
        ]);

        try {
            $locality = DB::transaction(function () use ($validated) {
                $loc = Locality::create([
                    'state_id' => (int) $validated['state_id'],
                    'name'     => trim($validated['name']),
                    'code'     => isset($validated['code']) && $validated['code'] !== '' ? strtoupper(trim($validated['code'])) : null,
                ]);
                $loc->lgas()->sync($validated['lga_ids'] ?? []);
                return $loc;
            });

            $this->audit($request, 'geography.locality.created', Locality::class, $locality->id, null, [
                'state_id' => $locality->state_id,
                'name'     => $locality->name,
                'lga_ids'  => $validated['lga_ids'] ?? [],
            ]);

            return back()->with('success', "Locality [{$locality->name}] created.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'Locality');
        }
    }

    public function updateLocality(Request $request, Locality $locality): RedirectResponse
    {
        $validated = $request->validate([
            'state_id'  => ['required', 'integer', 'exists:states,id'],
            'name'      => ['required', 'string', 'max:255', Rule::unique('localities', 'name')->where('state_id', $request->input('state_id'))->ignore($locality->id)],
            'code'      => ['nullable', 'string', 'max:20'],
            'lga_ids'   => ['nullable', 'array'],
            'lga_ids.*' => ['integer', Rule::exists('lgas', 'id')->where('state_id', $request->input('state_id'))],
        ]);

        try {
            $old = [
                'state_id' => $locality->state_id,
                'name'     => $locality->name,
                'lga_ids'  => $locality->lgas()->pluck('lgas.id')->all(),
            ];

            DB::transaction(function () use ($locality, $validated) {
                $locality->update([
                    'state_id' => (int) $validated['state_id'],
                    'name'     => trim($validated['name']),
                    'code'     => isset($validated['code']) && $validated['code'] !== '' ? strtoupper(trim($validated['code'])) : null,
                ]);
                if (array_key_exists('lga_ids', $validated)) {
                    $locality->lgas()->sync($validated['lga_ids'] ?? []);
                }
            });

            $this->audit($request, 'geography.locality.updated', Locality::class, $locality->id, $old, [
                'state_id' => $locality->state_id,
                'name'     => $locality->name,
                'lga_ids'  => $locality->lgas()->pluck('lgas.id')->all(),
            ]);

            return back()->with('success', "Locality [{$locality->name}] updated.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'Locality');
        }
    }

    public function destroyLocality(Request $request, Locality $locality): RedirectResponse
    {
        try {
            $snapshot = $locality->only(['state_id', 'name', 'code']);
            $id = $locality->id;
            $locality->delete();
            $this->audit($request, 'geography.locality.deleted', Locality::class, $id, $snapshot, null);

            return back()->with('success', "Locality [{$snapshot['name']}] deleted.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'Locality');
        }
    }

    public function storeDistrict(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locality_id' => ['required', 'integer', 'exists:localities,id'],
            'name'        => ['required', 'string', 'max:255', Rule::unique('districts', 'name')->where('locality_id', $request->input('locality_id'))],
            'code'        => ['nullable', 'string', 'max:20'],
        ]);

        try {
            $district = District::create([
                'locality_id' => (int) $validated['locality_id'],
                'name'        => trim($validated['name']),
                'code'        => isset($validated['code']) && $validated['code'] !== '' ? strtoupper(trim($validated['code'])) : null,
            ]);
            $this->audit($request, 'geography.district.created', District::class, $district->id, null, $district->only(['locality_id', 'name', 'code']));

            return back()->with('success', "District [{$district->name}] created.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'District');
        }
    }

    public function updateDistrict(Request $request, District $district): RedirectResponse
    {
        $validated = $request->validate([
            'locality_id' => ['required', 'integer', 'exists:localities,id'],
            'name'        => ['required', 'string', 'max:255', Rule::unique('districts', 'name')->where('locality_id', $request->input('locality_id'))->ignore($district->id)],
            'code'        => ['nullable', 'string', 'max:20'],
        ]);

        try {
            $old = $district->only(['locality_id', 'name', 'code']);
            $district->update([
                'locality_id' => (int) $validated['locality_id'],
                'name'        => trim($validated['name']),
                'code'        => isset($validated['code']) && $validated['code'] !== '' ? strtoupper(trim($validated['code'])) : null,
            ]);
            $this->audit($request, 'geography.district.updated', District::class, $district->id, $old, $district->only(['locality_id', 'name', 'code']));

            return back()->with('success', "District [{$district->name}] updated.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'District');
        }
    }

    public function destroyDistrict(Request $request, District $district): RedirectResponse
    {
        try {
            $snapshot = $district->only(['locality_id', 'name', 'code']);
            $id = $district->id;
            $district->delete();
            $this->audit($request, 'geography.district.deleted', District::class, $id, $snapshot, null);

            return back()->with('success', "District [{$snapshot['name']}] deleted.");
        } catch (QueryException $e) {
            return $this->constraintError($e, 'District');
        }
    }

    private function constraintError(QueryException $e, string $entityLabel): RedirectResponse
    {
        $driverCode = $e->errorInfo[1] ?? null;
        $msg = $e->getMessage();

        if ($driverCode == 1451 || stripos($msg, 'FOREIGN KEY') !== false) {
            return back()->withInput()->withErrors([
                'geography' => "{$entityLabel} cannot be deleted because it is still referenced by child geography records, estates, or properties.",
            ]);
        }

        if ($driverCode == 1062 || stripos($msg, 'UNIQUE') !== false || stripos($msg, 'Duplicate entry') !== false) {
            return back()->withInput()->withErrors([
                'geography' => "{$entityLabel} conflicts with an existing unique record (such as duplicate code, name, or Federal Capital Territory).",
            ]);
        }

        return back()->withInput()->withErrors([
            'geography' => "{$entityLabel} operation could not be completed due to a database integrity constraint.",
        ]);
    }

    private function audit(Request $request, string $action, string $entityType, int $entityId, ?array $old, ?array $new): void
    {
        AuditLog::create([
            'actor_id'    => $request->user()->id,
            'action'      => $action,
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'old_values'  => $old,
            'new_values'  => $new,
            'ip_address'  => $request->ip(),
            'user_agent'  => $request->userAgent(),
            'created_at'  => now(),
        ]);
    }
}
