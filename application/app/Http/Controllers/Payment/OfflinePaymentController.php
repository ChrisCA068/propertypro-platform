<?php

namespace App\Http\Controllers\Payment;

use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Payment\Actions\SubmitOfflinePaymentAction;
use App\Domains\Payment\Exceptions\InvalidPaymentStateException;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OfflinePaymentController extends Controller
{
    public function __construct(
        protected SubmitOfflinePaymentAction $submitAction
    ) {}

    /**
     * Submit proof of payment for an offline bank transfer.
     */
    public function store(Request $request, Investment $investment): RedirectResponse
    {
        abort_unless($investment->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'bank_name'            => ['required', 'string', 'max:100'],
            'account_number_last4' => ['required', 'string', 'size:4'],
            'bank_reference'       => ['required', 'string', 'max:100'],
            'transfer_date'        => ['required', 'date'],
            'receipt_file'         => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $investment->loadMissing('property');
        if ($investment->property && $investment->property->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
            return redirect()->back()->withErrors([
                'payment' => 'Property has not received legal clearance for fractional sale. Offline payment cannot be submitted.',
            ]);
        }

        try {
            $this->submitAction->execute(
                $investment,
                $request->user(),
                $validated,
                $request->file('receipt_file')
            );

            return redirect()->route('investor.portfolio')->with(
                'success',
                'Your payment receipt has been submitted for verification. Units are reserved in escrow pending administrative clearance.'
            );
        } catch (PropertyLegalClearanceException|InvalidPaymentStateException $e) {
            return redirect()->back()->withErrors(['payment' => $e->getMessage()]);
        }
    }
}
