<?php

namespace App\Http\Controllers\Property;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Property\Actions\SchedulePropertyInspectionAction;
use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Exceptions\InvalidInspectionBookingException;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyInspection;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        return DB::transaction(function () use ($request, $inspection) {
            $locked = PropertyInspection::where('id', $inspection->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isCancellable()) {
                return redirect()->back()->withErrors(['inspection' => "Inspection in status '{$locked->status->value}' cannot be cancelled."]);
            }

            $oldStatus = $locked->status;
            $locked->update(['status' => InspectionStatus::CANCELLED]);

            AuditLog::create([
                'actor_id'    => $request->user()->id,
                'action'      => 'inspection.cancelled',
                'entity_type' => PropertyInspection::class,
                'entity_id'   => $locked->id,
                'old_values'  => ['status' => $oldStatus->value],
                'new_values'  => ['status' => InspectionStatus::CANCELLED->value],
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
                'created_at'  => now(),
            ]);

            return redirect()->back()->with('success', 'Inspection appointment cancelled successfully.');
        });
    }
}
