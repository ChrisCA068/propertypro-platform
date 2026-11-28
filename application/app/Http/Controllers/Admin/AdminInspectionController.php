<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Property\Actions\UpdateInspectionStatusAction;
use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Exceptions\InvalidInspectionStatusTransitionException;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyInspection;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminInspectionController extends Controller
{
    public function __construct(
        protected UpdateInspectionStatusAction $updateStatusAction
    ) {}

    /**
     * Display all inspection bookings across all properties.
     */
    public function index(Request $request): Response
    {
        $query = PropertyInspection::with(['property', 'user', 'confirmedBy', 'assignedGuide']);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('property_id')) {
            $query->where('property_id', $request->query('property_id'));
        }

        if ($request->filled('date')) {
            $query->whereDate('inspection_date', $request->query('date'));
        }

        if ($request->query('assignment') === 'unassigned') {
            $query->whereNull('assigned_guide_id');
        } elseif ($request->query('assignment') === 'assigned') {
            $query->whereNotNull('assigned_guide_id');
        }

        $inspections = $query->orderByDesc('inspection_date')->paginate(20)->withQueryString();

        return Inertia::render('Admin/Inspections/Index', [
            'inspections' => $inspections,
            'properties'  => Property::select('id', 'title', 'slug')->get(),
            'guides'      => User::role(['super_admin', 'admin', 'agent'])->select('id', 'name')->orderBy('name')->get(),
            'statuses'    => InspectionStatus::cases(),
            'filters'     => $request->only(['status', 'property_id', 'date', 'assignment']),
        ]);
    }

    /**
     * Update inspection status and record administrative notes.
     */
    public function update(Request $request, PropertyInspection $inspection): RedirectResponse
    {
        $validated = $request->validate([
            'status'            => ['required', Rule::enum(InspectionStatus::class)],
            'admin_notes'       => ['nullable', 'string', 'max:1000'],
            'assigned_guide_id' => ['nullable', 'exists:users,id'],
        ]);

        $status = InspectionStatus::from($validated['status']);

        try {
            $this->updateStatusAction->execute(
                $inspection,
                $status,
                $request->user(),
                $validated['admin_notes'] ?? null,
                isset($validated['assigned_guide_id']) ? (int) $validated['assigned_guide_id'] : null
            );

            return redirect()->back()->with('success', "Inspection [{$inspection->uuid}] status updated to {$status->label()}.");
        } catch (InvalidInspectionStatusTransitionException $e) {
            return redirect()->back()->withErrors(['status' => $e->getMessage()]);
        }
    }
}
