<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Property\Enums\PlotStatus;
use App\Domains\Property\Exceptions\PlotInventoryException;
use App\Domains\Property\Models\PlotAllocationLog;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyPlot;
use App\Domains\Property\Services\EstatePlotInventoryService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminPropertyPlotController extends Controller
{
    public function __construct(
        protected EstatePlotInventoryService $inventoryService
    ) {}

    /**
     * Display the interactive plot inventory desk and allocation audit log for a property.
     */
    public function index(Property $property): Response
    {
        $property->load(['estate.phases', 'estatePhase']);

        $plots = $property->plots()
            ->with([
                'estatePhase:id,name,code',
                'reservedBy:id,name,email',
                'allocatedTo:id,name,email',
                'approvedBy:id,name',
            ])
            ->get()
            ->map(fn (PropertyPlot $plot) => [
                'uuid'               => $plot->uuid,
                'plot_number'        => $plot->plot_number,
                'block_label'        => $plot->block_label,
                'estate_phase_id'    => $plot->estate_phase_id,
                'phase_name'         => $plot->estatePhase?->name,
                'survey_reference'   => $plot->survey_reference,
                'dimensions'         => $plot->dimensions,
                'area_sqm'           => $plot->area_sqm,
                'price_ngn'          => $plot->price_ngn,
                'grid_row'           => $plot->grid_row,
                'grid_col'           => $plot->grid_col,
                'status'             => $plot->status->value,
                'status_label'       => $plot->status->label(),
                'visual_color'       => $plot->status->visualColor(),
                'reserved_by'        => $plot->reservedBy ? $plot->reservedBy->only(['id', 'name', 'email']) : null,
                'reserved_until'     => $plot->reserved_until?->toIso8601String(),
                'allocated_to'       => $plot->allocatedTo ? $plot->allocatedTo->only(['id', 'name', 'email']) : null,
                'approved_by_name'   => $plot->approvedBy?->name,
                'approved_at'        => $plot->approved_at?->toDayDateTimeString(),
                'notes'              => $plot->notes,
            ]);

        $logs = PlotAllocationLog::with([
            'plot:id,plot_number',
            'user:id,name,email',
            'actor:id,name',
        ])
            ->whereIn('property_plot_id', $property->plots()->pluck('id'))
            ->latest('id')
            ->limit(50)
            ->get();

        return Inertia::render('Admin/Estates/Plots', [
            'property' => $property,
            'plots'    => $plots,
            'logs'     => $logs,
            'statuses' => collect(PlotStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])->values(),
        ]);
    }

    /**
     * Register a single physical plot for the property.
     */
    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'estate_phase_id'  => ['nullable', 'integer', 'exists:estate_phases,id'],
            'plot_number'      => ['required', 'string', 'max:50'],
            'block_label'      => ['nullable', 'string', 'max:50'],
            'survey_reference' => ['nullable', 'string', 'max:120'],
            'dimensions'       => ['nullable', 'string', 'max:60'],
            'area_sqm'         => ['nullable', 'numeric', 'min:1'],
            'price_ngn'        => ['required', 'numeric', 'min:0.01'],
            'grid_row'         => ['nullable', 'integer', 'min:1', 'max:500'],
            'grid_col'         => ['nullable', 'integer', 'min:1', 'max:100'],
            'status'           => ['nullable', Rule::in([PlotStatus::AVAILABLE->value, PlotStatus::UNAVAILABLE->value, PlotStatus::SUSPENDED->value])],
            'notes'            => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $plot = $this->inventoryService->createPlot($property, $validated, $request->user());

            return back()->with('success', "Plot [{$plot->plot_number}] registered.");
        } catch (PlotInventoryException $e) {
            return back()->withInput()->withErrors(['plot' => $e->getMessage()]);
        }
    }

    /**
     * Batch-generate multiple sequential plots onto a visual grid layout.
     */
    public function storeBatch(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'estate_phase_id'  => ['nullable', 'integer', 'exists:estate_phases,id'],
            'prefix'           => ['required', 'string', 'max:20'],
            'start_number'     => ['required', 'integer', 'min:1'],
            'count'            => ['required', 'integer', 'min:1', 'max:100'],
            'columns'          => ['nullable', 'integer', 'min:1', 'max:20'],
            'start_row'        => ['nullable', 'integer', 'min:1', 'max:500'],
            'block_label'      => ['nullable', 'string', 'max:50'],
            'dimensions'       => ['nullable', 'string', 'max:60'],
            'area_sqm'         => ['nullable', 'numeric', 'min:1'],
            'price_ngn'        => ['required', 'numeric', 'min:0.01'],
        ]);

        try {
            $created = $this->inventoryService->createPlotBatch($property, $validated, $request->user());

            return back()->with('success', "{$created->count()} plot(s) generated successfully.");
        } catch (PlotInventoryException $e) {
            return back()->withInput()->withErrors(['plot' => $e->getMessage()]);
        }
    }

    /**
     * Update plot metadata (blocked automatically for sold plots).
     */
    public function update(Request $request, Property $property, PropertyPlot $plot): RedirectResponse
    {
        $validated = $request->validate([
            'estate_phase_id'  => ['nullable', 'integer', 'exists:estate_phases,id'],
            'block_label'      => ['nullable', 'string', 'max:50'],
            'survey_reference' => ['nullable', 'string', 'max:120'],
            'dimensions'       => ['nullable', 'string', 'max:60'],
            'area_sqm'         => ['nullable', 'numeric', 'min:1'],
            'price_ngn'        => ['nullable', 'numeric', 'min:0.01'],
            'grid_row'         => ['nullable', 'integer', 'min:1', 'max:500'],
            'grid_col'         => ['nullable', 'integer', 'min:1', 'max:100'],
            'notes'            => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->inventoryService->updatePlotDetails($property, $plot, $validated, $request->user());

            return back()->with('success', "Plot [{$plot->plot_number}] updated.");
        } catch (PlotInventoryException $e) {
            return back()->withErrors(['plot' => $e->getMessage()]);
        }
    }

    /**
     * Record payment progress (payment_pending or partially_paid) on a plot.
     */
    public function recordPaymentProgress(Request $request, Property $property, PropertyPlot $plot): RedirectResponse
    {
        $validated = $request->validate([
            'status'    => ['required', Rule::in([PlotStatus::PAYMENT_PENDING->value, PlotStatus::PARTIALLY_PAID->value])],
            'user_id'   => ['nullable', 'integer', 'exists:users,id'],
            'reference' => ['required', 'string', 'max:80'],
            'notes'     => ['nullable', 'string', 'max:1000'],
        ]);

        $affectedUser = ! empty($validated['user_id']) ? User::find($validated['user_id']) : null;

        try {
            $updated = $this->inventoryService->recordPaymentProgress(
                $property,
                $plot,
                PlotStatus::from($validated['status']),
                $request->user(),
                $validated['reference'],
                $affectedUser,
                $validated['notes'] ?? null
            );

            return back()->with('success', "Plot [{$updated->plot_number}] updated to {$updated->status->label()}.");
        } catch (PlotInventoryException $e) {
            return back()->withErrors(['plot' => $e->getMessage()]);
        }
    }

    /**
     * Final plot allocation approval (strictly super_admin or admin with manage_properties).
     */
    public function approveAllocation(Request $request, Property $property, PropertyPlot $plot): RedirectResponse
    {
        $validated = $request->validate([
            'user_id'   => ['required', 'integer', 'exists:users,id'],
            'reference' => ['nullable', 'string', 'max:80'],
            'notes'     => ['nullable', 'string', 'max:1000'],
        ]);

        $allottee = User::findOrFail($validated['user_id']);

        try {
            $updated = $this->inventoryService->approveAllocation(
                $property,
                $plot,
                $allottee,
                $request->user(),
                $validated['reference'] ?? null,
                $validated['notes'] ?? null
            );

            return back()->with('success', "Plot [{$updated->plot_number}] allocated to {$allottee->name}.");
        } catch (PlotInventoryException $e) {
            return back()->withErrors(['plot' => $e->getMessage()]);
        }
    }

    /**
     * Permanently finalize a plot as SOLD (strictly super_admin or admin with manage_properties).
     */
    public function markSold(Request $request, Property $property, PropertyPlot $plot): RedirectResponse
    {
        $validated = $request->validate([
            'reference' => ['nullable', 'string', 'max:80'],
            'notes'     => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $updated = $this->inventoryService->markSold(
                $property,
                $plot,
                $request->user(),
                $validated['reference'] ?? null,
                $validated['notes'] ?? null
            );

            return back()->with('success', "Plot [{$updated->plot_number}] permanently marked as Sold.");
        } catch (PlotInventoryException $e) {
            return back()->withErrors(['plot' => $e->getMessage()]);
        }
    }

    /**
     * Administratively release a non-sold plot back to Available.
     */
    public function release(Request $request, Property $property, PropertyPlot $plot): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->inventoryService->cancelOrReleasePlot(
                $property,
                $plot,
                $request->user(),
                $validated['reason']
            );

            return back()->with('success', "Plot [{$updated->plot_number}] released back to Available.");
        } catch (PlotInventoryException $e) {
            return back()->withErrors(['plot' => $e->getMessage()]);
        }
    }

    /**
     * Toggle non-committed plot availability between available, suspended, and unavailable.
     */
    public function updateAvailability(Request $request, Property $property, PropertyPlot $plot): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([PlotStatus::AVAILABLE->value, PlotStatus::SUSPENDED->value, PlotStatus::UNAVAILABLE->value])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->inventoryService->setPlotAvailability(
                $property,
                $plot,
                PlotStatus::from($validated['status']),
                $request->user(),
                $validated['reason']
            );

            return back()->with('success', "Plot [{$updated->plot_number}] availability set to {$updated->status->label()}.");
        } catch (PlotInventoryException $e) {
            return back()->withErrors(['plot' => $e->getMessage()]);
        }
    }
}
