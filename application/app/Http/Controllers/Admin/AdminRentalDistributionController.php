<?php

namespace App\Http\Controllers\Admin;

use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Property\Models\Property;
use App\Domains\RentalYield\Actions\ApproveAndExecuteRentalDistributionAction;
use App\Domains\RentalYield\Actions\CalculateRentalDistributionAction;
use App\Domains\RentalYield\Exceptions\InvalidRentalDistributionException;
use App\Domains\RentalYield\Models\PropertyRentalDistribution;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminRentalDistributionController extends Controller
{
    public function __construct(
        protected CalculateRentalDistributionAction $calculateAction,
        protected ApproveAndExecuteRentalDistributionAction $executeAction
    ) {}

    /**
     * Display rental distributions history and staging console for a property asset.
     */
    public function index(Property $property): Response
    {
        $property->load([
            'ownershipRecords' => function ($q) {
                $q->where('status', 'legally_confirmed')->with('investor');
            },
        ]);

        $distributions = PropertyRentalDistribution::with(['approvedBy', 'settlements.user'])
            ->where('property_id', $property->id)
            ->orderByDesc('period_end_date')
            ->paginate(15);

        return Inertia::render('Admin/Properties/RentalDistributions', [
            'property'      => $property,
            'distributions' => $distributions,
        ]);
    }

    /**
     * Calculate and stage a new periodic rental dividend distribution.
     */
    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'period_start_date'    => ['required', 'date'],
            'period_end_date'      => ['required', 'date', 'after_or_equal:period_start_date'],
            'distribution_date'    => ['nullable', 'date'],
            'gross_rental_revenue' => ['required', 'numeric', 'min:0.01'],
            'operating_expenses'   => ['nullable', 'numeric', 'min:0'],
            'management_fees'      => ['nullable', 'numeric', 'min:0'],
            'statutory_tax_rate'   => ['nullable', 'numeric', 'between:0,1'],
            'notes'                => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $distribution = $this->calculateAction->execute($property, $validated, $request->user());

            return redirect()->back()->with(
                'success',
                "Rental dividend calculation staged successfully with {$distribution->settlements()->count()} investor settlement allocations."
            );
        } catch (PropertyLegalClearanceException|InvalidRentalDistributionException $e) {
            return redirect()->back()->withErrors(['distribution' => $e->getMessage()]);
        }
    }

    /**
     * Approve and execute dividend disbursement, crediting investor wallets and posting to the double-entry ledger.
     */
    public function execute(Request $request, PropertyRentalDistribution $distribution): RedirectResponse
    {
        try {
            $this->executeAction->execute($distribution, $request->user());

            return redirect()->back()->with(
                'success',
                "Rental dividend distribution [{$distribution->uuid}] approved and paid out to all fractional titleholders."
            );
        } catch (InvalidRentalDistributionException $e) {
            return redirect()->back()->withErrors(['distribution' => $e->getMessage()]);
        }
    }
}
