<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Financial\Exceptions\CurrencyMismatchException;
use App\Domains\Financial\Models\Currency;
use App\Domains\Geography\Exceptions\InvalidGeographyHierarchyException;
use App\Domains\Geography\Models\Country;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\Property\Actions\CreatePropertyAction;
use App\Domains\Property\Actions\UpdatePropertyAction;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PlotStatus;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Exceptions\PlotInventoryException;
use App\Domains\Property\Models\Estate;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyPlot;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminPropertyController extends Controller
{
    public function __construct(
        protected CreatePropertyAction $createAction,
        protected UpdatePropertyAction $updateAction
    ) {}

    /**
     * Display listing of properties in the administrative portal.
     */
    public function index(Request $request): Response
    {
        $query = Property::with(['media', 'inspections', 'estate:id,name,code', 'estatePhase:id,name,code'])
            ->withCount(['media', 'inspections', 'plots']);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('property_type')) {
            $query->where('property_type', $request->query('property_type'));
        }

        if ($request->filled('investment_model')) {
            $query->where('investment_model', $request->query('investment_model'));
        }

        if ($request->filled('estate_id')) {
            $query->where('estate_id', $request->query('estate_id'));
        }

        $properties = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        return Inertia::render('Admin/Properties/Index', [
            'properties' => $properties,
            'filters'    => $request->only(['status', 'property_type', 'investment_model', 'estate_id']),
            'statuses'   => PropertyStatus::cases(),
            'types'      => PropertyType::cases(),
            'models'     => InvestmentModel::cases(),
            'estates'    => Estate::orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    /**
     * Show form to create a new property.
     */
    public function create(): Response
    {
        return Inertia::render('Admin/Properties/Create', [
            'currencies' => Currency::where('is_enabled', true)->where('code', 'NGN')->get(),
            'types'      => PropertyType::cases(),
            'models'     => InvestmentModel::cases(),
            'structures' => OwnershipStructure::cases(),
            'statuses'   => PropertyStatus::cases(),
            'estates'    => Estate::with('phases:id,estate_id,name,code')->orderBy('name')->get(['id', 'name', 'code']),
            'countries'  => Country::orderBy('name')->get(['id', 'name', 'iso_code']),
        ]);
    }

    /**
     * Store a newly created property.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title'                   => ['required', 'string', 'max:255'],
            'property_code'           => ['nullable', 'string', 'max:40', 'unique:properties,property_code'],
            'property_type'           => ['required', Rule::enum(PropertyType::class)],
            'estate_id'               => ['nullable', 'integer', 'exists:estates,id'],
            'estate_phase_id'         => ['nullable', 'integer', 'exists:estate_phases,id'],
            'investment_model'        => ['required', Rule::enum(InvestmentModel::class)],
            'ownership_structure'     => ['nullable', Rule::enum(OwnershipStructure::class)],
            'status'                  => ['nullable', Rule::enum(PropertyStatus::class)],
            'currency'                => ['required', 'string', 'in:NGN', 'exists:currencies,code'],
            'price_total'             => ['required', 'numeric', 'min:0.01'],
            'price_per_unit'          => ['nullable', 'numeric', 'min:0.01'],
            'total_units'             => ['nullable', 'integer', 'min:1'],
            'min_investment_amount'   => ['nullable', 'numeric', 'min:0.01'],
            'max_investment_amount'   => ['nullable', 'numeric', Rule::when($request->filled('min_investment_amount'), ['gt:min_investment_amount'])],
            'projected_tenure_months' => ['nullable', 'integer', 'min:1'],
            'land_size_sqm'           => ['nullable', 'numeric', 'min:0'],
            'unit_size_sqm'           => ['nullable', 'numeric', 'min:0'],
            'expected_roi_percent'    => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'supports_outright'       => ['nullable', 'boolean'],
            'supports_instalments'    => ['nullable', 'boolean'],
            'is_featured'             => ['nullable', 'boolean'],
            'location_address'        => ['required', 'string', 'max:255'],
            'location_city'           => ['required', 'string', 'max:100'],
            'location_state'          => ['required', 'string', 'max:100'],
            'location_country'        => ['required', 'string', 'max:100'],
            'country_id'              => ['nullable', 'integer', 'exists:countries,id'],
            'state_id'                => ['nullable', 'integer', 'exists:states,id'],
            'lga_id'                  => ['nullable', 'integer', 'exists:lgas,id'],
            'locality_id'             => ['nullable', 'integer', 'exists:localities,id'],
            'district_id'             => ['nullable', 'integer', 'exists:districts,id'],
            'location_postal_code'    => ['nullable', 'string', 'max:30'],
            'latitude'                => ['nullable', 'numeric', 'between:-90,90'],
            'longitude'               => ['nullable', 'numeric', 'between:-180,180'],
            'description'             => ['required', 'string'],
            'features'                => ['nullable', 'array'],
        ]);

        try {
            $property = $this->createAction->execute($validated, $request->user());

            return redirect()->route('admin.properties.edit', $property->uuid)
                ->with('success', "Property [{$property->title}] created successfully. You can now attach media assets and documentation.");
        } catch (InvalidGeographyHierarchyException $e) {
            return redirect()->back()->withInput()->withErrors(['geography' => $e->getMessage()]);
        } catch (PropertyLegalClearanceException|CurrencyMismatchException|PlotInventoryException $e) {
            return redirect()->back()->withInput()->withErrors(['property' => $e->getMessage()]);
        }
    }

    /**
     * Show property edit form and media manager.
     */
    public function edit(Property $property): Response
    {
        $property->load(['media', 'inspections.user', 'creator', 'estate.phases', 'estatePhase']);

        return Inertia::render('Admin/Properties/Edit', [
            'property'   => $property,
            'currencies' => Currency::where('is_enabled', true)->where('code', 'NGN')->get(),
            'types'      => PropertyType::cases(),
            'models'     => InvestmentModel::cases(),
            'structures' => OwnershipStructure::cases(),
            'statuses'   => PropertyStatus::cases(),
            'estates'    => Estate::with('phases:id,estate_id,name,code')->orderBy('name')->get(['id', 'name', 'code']),
            'countries'  => Country::orderBy('name')->get(['id', 'name', 'iso_code']),
            'plotsCount' => $property->plots()->count(),
        ]);
    }

    /**
     * Update an existing property.
     */
    public function update(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'title'                   => ['required', 'string', 'max:255'],
            'property_code'           => ['nullable', 'string', 'max:40', Rule::unique('properties', 'property_code')->ignore($property->id)],
            'property_type'           => ['required', Rule::enum(PropertyType::class)],
            'estate_id'               => ['nullable', 'integer', 'exists:estates,id'],
            'estate_phase_id'         => ['nullable', 'integer', 'exists:estate_phases,id'],
            'investment_model'        => ['required', Rule::enum(InvestmentModel::class)],
            'ownership_structure'     => ['nullable', Rule::enum(OwnershipStructure::class)],
            'status'                  => ['nullable', Rule::enum(PropertyStatus::class)],
            'price_total'             => ['required', 'numeric', 'min:0.01'],
            'price_per_unit'          => ['nullable', 'numeric', 'min:0.01'],
            'total_units'             => ['nullable', 'integer', 'min:1'],
            'available_units'         => ['nullable', 'integer', 'min:0'],
            'min_investment_amount'   => ['nullable', 'numeric', 'min:0.01'],
            'max_investment_amount'   => ['nullable', 'numeric', Rule::when($request->filled('min_investment_amount'), ['gt:min_investment_amount'])],
            'projected_tenure_months' => ['nullable', 'integer', 'min:1'],
            'land_size_sqm'           => ['nullable', 'numeric', 'min:0'],
            'unit_size_sqm'           => ['nullable', 'numeric', 'min:0'],
            'expected_roi_percent'    => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'supports_outright'       => ['nullable', 'boolean'],
            'supports_instalments'    => ['nullable', 'boolean'],
            'is_featured'             => ['nullable', 'boolean'],
            'location_address'        => ['required', 'string', 'max:255'],
            'location_city'           => ['required', 'string', 'max:100'],
            'location_state'          => ['required', 'string', 'max:100'],
            'location_country'        => ['required', 'string', 'max:100'],
            'country_id'              => ['nullable', 'integer', 'exists:countries,id'],
            'state_id'                => ['nullable', 'integer', 'exists:states,id'],
            'lga_id'                  => ['nullable', 'integer', 'exists:lgas,id'],
            'locality_id'             => ['nullable', 'integer', 'exists:localities,id'],
            'district_id'             => ['nullable', 'integer', 'exists:districts,id'],
            'location_postal_code'    => ['nullable', 'string', 'max:30'],
            'latitude'                => ['nullable', 'numeric', 'between:-90,90'],
            'longitude'               => ['nullable', 'numeric', 'between:-180,180'],
            'description'             => ['required', 'string'],
            'features'                => ['nullable', 'array'],
        ]);

        try {
            $this->updateAction->execute($property, $validated);

            return redirect()->back()->with('success', "Property [{$property->title}] updated successfully.");
        } catch (InvalidGeographyHierarchyException $e) {
            return redirect()->back()->withInput()->withErrors(['geography' => $e->getMessage()]);
        } catch (PropertyLegalClearanceException|PlotInventoryException $e) {
            return redirect()->back()->withErrors(['property' => $e->getMessage()]);
        }
    }

    /**
     * Remove a property asset.
     */
    public function destroy(Property $property): RedirectResponse
    {
        $hasCommittedPositions = Investment::where('property_id', $property->id)
            ->whereIn('status', [
                InvestmentStatus::PENDING_PAYMENT->value,
                InvestmentStatus::ESCROW_HELD->value,
                InvestmentStatus::ALLOTTED->value,
                InvestmentStatus::ACTIVE->value,
            ])->exists()
            || PropertyOwnershipRecord::where('property_id', $property->id)
                ->where('status', '!=', OwnershipStatus::TERMINATED->value)
                ->exists()
            || PropertyPlot::where('property_id', $property->id)
                ->whereIn('status', [
                    PlotStatus::RESERVED->value,
                    PlotStatus::PAYMENT_PENDING->value,
                    PlotStatus::PARTIALLY_PAID->value,
                    PlotStatus::ALLOCATED->value,
                    PlotStatus::SOLD->value,
                ])->exists();

        if ($hasCommittedPositions) {
            return redirect()->back()->withErrors([
                'property' => 'Properties with active investments, confirmed ownership records, or reserved/allocated/sold plots cannot be deleted.',
            ]);
        }

        $title = $property->title;
        $property->delete();

        return redirect()->route('admin.properties.index')->with('success', "Property [{$title}] deleted successfully.");
    }
}
