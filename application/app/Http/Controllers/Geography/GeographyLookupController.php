<?php

namespace App\Http\Controllers\Geography;

use App\Domains\Geography\Models\Country;
use App\Domains\Geography\Models\District;
use App\Domains\Geography\Models\Lga;
use App\Domains\Geography\Models\Locality;
use App\Domains\Geography\Models\State;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GeographyLookupController extends Controller
{
    public function countries(): JsonResponse
    {
        $countries = Country::query()
            ->orderBy('name')
            ->get(['id', 'name', 'iso_code']);

        return response()->json(['data' => $countries]);
    }

    public function states(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'country_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $states = State::query()
            ->when($validated['country_id'] ?? null, fn ($q, $countryId) => $q->where('country_id', (int) $countryId))
            ->orderBy('name')
            ->get(['id', 'country_id', 'name', 'code', 'is_federal_capital']);

        return response()->json(['data' => $states]);
    }

    public function lgas(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'state_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $lgas = Lga::query()
            ->when($validated['state_id'] ?? null, fn ($q, $stateId) => $q->where('state_id', (int) $stateId))
            ->orderBy('name')
            ->get(['id', 'state_id', 'name', 'code']);

        return response()->json(['data' => $lgas]);
    }

    public function localities(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'state_id' => ['nullable', 'integer', 'min:1'],
            'lga_id'   => ['nullable', 'integer', 'min:1'],
        ]);

        $localities = Locality::query()
            ->with('lgas:id')
            ->when($validated['state_id'] ?? null, fn ($q, $stateId) => $q->where('state_id', (int) $stateId))
            ->when($validated['lga_id'] ?? null, function ($q, $lgaId) {
                $q->whereHas('lgas', fn ($lq) => $lq->where('lgas.id', (int) $lgaId));
            })
            ->orderBy('name')
            ->get(['id', 'state_id', 'name', 'code'])
            ->map(fn (Locality $locality) => [
                'id'       => $locality->id,
                'state_id' => $locality->state_id,
                'name'     => $locality->name,
                'code'     => $locality->code,
                'lga_ids'  => $locality->lgas->pluck('id')->values()->all(),
            ]);

        return response()->json(['data' => $localities]);
    }

    public function districts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'locality_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $districts = District::query()
            ->when($validated['locality_id'] ?? null, fn ($q, $localityId) => $q->where('locality_id', (int) $localityId))
            ->orderBy('name')
            ->get(['id', 'locality_id', 'name', 'code']);

        return response()->json(['data' => $districts]);
    }
}
