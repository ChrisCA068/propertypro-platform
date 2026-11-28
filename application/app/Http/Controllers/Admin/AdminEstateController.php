<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Exceptions\PlotInventoryException;
use App\Domains\Property\Models\Estate;
use App\Domains\Property\Services\EstatePlotInventoryService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminEstateController extends Controller
{
    public function __construct(
        protected EstatePlotInventoryService $inventoryService
    ) {}

    /**
     * List all managed Estates with phases and property counts.
     */
    public function index(Request $request): Response
    {
        $estates = Estate::with(['phases', 'creator:id,name'])
            ->withCount('properties')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Admin/Estates/Index', [
            'estates'  => $estates,
            'filters'  => $request->only(['status']),
            'statuses' => collect(PropertyStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])->values(),
        ]);
    }

    /**
     * Create a new Estate.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'                => ['required', 'string', 'max:200'],
            'code'                => ['nullable', 'string', 'max:40'],
            'location_address'    => ['required', 'string', 'max:255'],
            'city'                => ['required', 'string', 'max:100'],
            'state'               => ['required', 'string', 'max:100'],
            'country'             => ['nullable', 'string', 'max:100'],
            'total_area_sqm'      => ['nullable', 'numeric', 'min:1'],
            'title_document_type' => ['nullable', 'string', 'max:100'],
            'title_status'        => ['nullable', 'string', 'max:60'],
            'description'         => ['nullable', 'string'],
            'is_featured'         => ['nullable', 'boolean'],
            'status'              => ['nullable', Rule::enum(PropertyStatus::class)],
        ]);

        try {
            $estate = $this->inventoryService->createEstate($validated, $request->user());

            return back()->with('success', "Estate [{$estate->name}] created successfully.");
        } catch (PlotInventoryException $e) {
            return back()->withInput()->withErrors(['estate' => $e->getMessage()]);
        }
    }

    /**
     * Update an existing Estate record.
     */
    public function update(Request $request, Estate $estate): RedirectResponse
    {
        $validated = $request->validate([
            'name'                => ['required', 'string', 'max:200'],
            'location_address'    => ['required', 'string', 'max:255'],
            'city'                => ['required', 'string', 'max:100'],
            'state'               => ['required', 'string', 'max:100'],
            'country'             => ['nullable', 'string', 'max:100'],
            'total_area_sqm'      => ['nullable', 'numeric', 'min:1'],
            'title_document_type' => ['nullable', 'string', 'max:100'],
            'title_status'        => ['nullable', 'string', 'max:60'],
            'description'         => ['nullable', 'string'],
            'is_featured'         => ['nullable', 'boolean'],
            'status'              => ['nullable', Rule::enum(PropertyStatus::class)],
        ]);

        DB::transaction(function () use ($request, $estate, $validated) {
            $old = $estate->only(array_keys($validated));
            $estate->update($validated);

            AuditLog::create([
                'actor_id'    => $request->user()->id,
                'action'      => 'estate.updated',
                'entity_type' => Estate::class,
                'entity_id'   => $estate->id,
                'old_values'  => $old,
                'new_values'  => $estate->only(array_keys($validated)),
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
                'created_at'  => now(),
            ]);
        });

        return back()->with('success', "Estate [{$estate->name}] updated.");
    }

    /**
     * Create a new Phase under an Estate.
     */
    public function storePhase(Request $request, Estate $estate): RedirectResponse
    {
        $validated = $request->validate([
            'name'        => ['required', 'string', 'max:150'],
            'code'        => ['required', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order'  => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            $phase = $this->inventoryService->createPhase($estate, $validated, $request->user());

            return back()->with('success', "Phase [{$phase->name}] added to [{$estate->name}].");
        } catch (PlotInventoryException $e) {
            return back()->withInput()->withErrors(['phase' => $e->getMessage()]);
        }
    }
}
