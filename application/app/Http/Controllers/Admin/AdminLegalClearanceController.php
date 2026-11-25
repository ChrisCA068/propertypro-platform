<?php

namespace App\Http\Controllers\Admin;

use App\Domains\LegalOwnership\Models\PropertyOwnershipTransaction;
use App\Domains\LegalOwnership\Services\PropertyLegalClearanceService;
use App\Domains\Property\Models\Property;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminLegalClearanceController extends Controller
{
    public function __construct(
        protected PropertyLegalClearanceService $clearanceService
    ) {}

    /**
     * Display properties pending legal due diligence, clearance statuses, and ownership transaction history.
     */
    public function index(): Response
    {
        $properties = Property::with(['legalCounselSignoff'])
            ->orderByDesc('created_at')
            ->get();

        $transactions = PropertyOwnershipTransaction::with(['property', 'fromUser', 'toUser', 'performer'])
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return Inertia::render('Admin/LegalClearance/Index', [
            'properties'   => $properties,
            'transactions' => $transactions,
        ]);
    }

    /**
     * Legal counsel sign-off to clear a property for fractional sales.
     */
    public function signoff(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'title_document_type'        => ['required', 'string', 'max:100'],
            'title_registration_number'  => ['required', 'string', 'max:100'],
            'issuing_land_registry'      => ['required', 'string', 'max:100'],
            'regulatory_framework_notes' => ['nullable', 'string'],
        ]);

        $this->clearanceService->clearForFractionalSale($property, $request->user(), $validated);

        return redirect()->back()->with('success', "Property [{$property->title}] has been legally verified and cleared for fractional sale.");
    }

    /**
     * Place a property on legal compliance hold.
     */
    public function hold(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'hold_reason' => ['required', 'string', 'max:500'],
        ]);

        $this->clearanceService->placeOnLegalHold($property, $request->user(), $validated['hold_reason']);

        return redirect()->back()->with('warning', "Property [{$property->title}] placed on legal compliance hold.");
    }
}
