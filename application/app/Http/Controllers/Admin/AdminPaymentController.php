<?php

namespace App\Http\Controllers\Admin;

use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Payment\Actions\ReviewOfflinePaymentAction;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Exceptions\InvalidPaymentStateException;
use App\Domains\Payment\Models\Payment;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            ->paginate(15)
            ->through(function (Payment $payment) {
                $item = $payment->toArray();
                $item['has_receipt'] = ! empty($payment->receipt_file_path);

                return $item;
            });

        return Inertia::render('Admin/Payments/Index', [
            'payments' => $payments,
        ]);
    }

    /**
     * Stream the uploaded offline bank transfer proof receipt privately to authorized reviewers.
     */
    public function receipt(Payment $payment): StreamedResponse
    {
        abort_unless($payment->method === PaymentMethod::OFFLINE_BANK_TRANSFER && $payment->receipt_file_path, 404);

        $disk = $payment->receipt_disk ?: 'local';
        abort_unless(Storage::disk($disk)->exists($payment->receipt_file_path), 404);

        return Storage::disk($disk)->response($payment->receipt_file_path);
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

        try {
            $this->reviewAction->execute(
                $payment,
                (bool) $validated['approved'],
                $request->user(),
                $validated['reviewer_notes'] ?? null
            );

            $actionWord = $validated['approved'] ? 'approved and investment allotted' : 'rejected and units restored';
            return back()->with('success', "Offline payment was successfully {$actionWord}.");
        } catch (PropertyLegalClearanceException|InvalidPaymentStateException|\InvalidArgumentException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }
    }
}
