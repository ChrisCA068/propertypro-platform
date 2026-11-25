<?php

namespace App\Http\Controllers\Investor;

use App\Domains\Investment\Actions\CreateInvestmentOrderAction;
use App\Domains\Investment\Exceptions\InsufficientPropertyUnitsException;
use App\Domains\Investment\Exceptions\PropertyNotInvestableException;
use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Models\Property;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestmentController extends Controller
{
    public function __construct(
        protected CreateInvestmentOrderAction $orderAction
    ) {}

    /**
     * Create an investment order with unit reservation.
     */
    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'units_count'      => ['required', 'integer', 'min:1'],
            'investment_model' => ['nullable', 'string', 'in:fractional,whole'],
        ]);

        $preferredModel = ! empty($validated['investment_model'])
            ? InvestmentModel::from($validated['investment_model'])
            : null;

        try {
            $investment = $this->orderAction->execute(
                $request->user(),
                $property,
                (int) $validated['units_count'],
                $preferredModel
            );

            return redirect()->route('investor.checkout', ['investment' => $investment->uuid]);
        } catch (PropertyLegalClearanceException|PropertyNotInvestableException|InsufficientPropertyUnitsException $e) {
            return redirect()->back()->withErrors(['investment' => $e->getMessage()]);
        }
    }

    /**
     * Checkout payment selection screen for an investment.
     */
    public function checkout(Request $request, Investment $investment): Response
    {
        abort_unless($investment->user_id === $request->user()->id, 403);

        $investment->load('property');

        return Inertia::render('Investor/Checkout', [
            'investment' => $investment,
        ]);
    }
}
