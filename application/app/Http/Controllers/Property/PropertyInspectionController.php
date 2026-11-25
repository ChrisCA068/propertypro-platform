<?php

namespace App\Http\Controllers\Property;

use App\Domains\Property\Actions\SchedulePropertyInspectionAction;
use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Exceptions\InvalidInspectionBookingException;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyInspection;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PropertyInspectionController extends Controller
{
    public function __construct(
        protected SchedulePropertyInspectionAction $scheduleAction
    ) {}

    /**
     * Display the authenticated user's scheduled property inspections.
     */
    public function index(Request $request): Response
    {
        $inspections = PropertyInspection::with(['property.media'])
            ->where('user_id', $request->user()->id)
            ->orderByDesc('inspection_date')
            ->paginate(10);

        return Inertia::render('Investor/Inspections', [
            'inspections' => $inspections,
        ]);
    }

    /**
     * Schedule a site visit inspection for a property.
     */
    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'inspection_date' => ['required', 'date', 'after_or_equal:today'],
            'time_slot'       => ['required', 'string', 'max:50'],
            'attendees_count' => ['nullable', 'integer', 'min:1', 'max:10'],
            'notes'           => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->scheduleAction->execute($property, $request->user(), $validated);

            return redirect()->back()->with('success', 'Your property inspection has been scheduled. Our team will review and confirm your visit.');
        } catch (InvalidInspectionBookingException $e) {
            return redirect()->back()->withErrors(['inspection' => $e->getMessage()]);
        }
    }

    /**
     * Cancel an active inspection request.
     */
    public function cancel(Request $request, PropertyInspection $inspection): RedirectResponse
    {
        // Enforce ownership
        if ((int) $inspection->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized access to this inspection record.');
        }

        if (! $inspection->status->isCancellable()) {
            return redirect()->back()->withErrors(['inspection' => 'This inspection cannot be cancelled in its current state.']);
        }

        $inspection->update(['status' => InspectionStatus::CANCELLED]);

        return redirect()->back()->with('success', 'Inspection appointment cancelled successfully.');
    }
}
