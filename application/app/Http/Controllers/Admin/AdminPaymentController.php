<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Payment\Actions\ReviewOfflinePaymentAction;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminPaymentController extends Controller
{
    public function __construct(
        protected ReviewOfflinePaymentAction $reviewAction
    ) {}

    /**
     * Display offline bank transfers pending administrative review.
     */
    public function index(Request $request): Response
    {
        $payments = Payment::with(['user', 'investment.property'])
            ->where('method', PaymentMethod::OFFLINE_BANK_TRANSFER)
            ->latest()
            ->paginate(15);

        return Inertia::render('Admin/Payments/Index', [
            'payments' => $payments,
        ]);
    }

    /**
     * Approve or reject an offline bank transfer proof of payment.
     */
    public function update(Request $request, Payment $payment): RedirectResponse
    {
        $validated = $request->validate([
            'approved'       => ['required', 'boolean'],
            'reviewer_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->reviewAction->execute(
            $payment,
            (bool) $validated['approved'],
            $request->user(),
            $validated['reviewer_notes'] ?? null
        );

        $actionWord = $validated['approved'] ? 'approved and investment allotted' : 'rejected and units restored';
        return back()->with('success', "Offline payment was successfully {$actionWord}.");
    }
}
