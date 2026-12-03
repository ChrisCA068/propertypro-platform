<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Investment\Enums\InstalmentStatus;
use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Services\InstalmentScheduleService;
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
        protected ReviewOfflinePaymentAction $reviewAction,
        protected ?InstalmentScheduleService $scheduleService = null
    ) {
        $this->scheduleService ??= new InstalmentScheduleService();
    }

    /**
     * Display offline bank transfers and instalment payment monitoring for administrative review.
     */
    public function index(Request $request): Response
    {
        $payments = Payment::with(['user', 'investment.property', 'instalment'])
            ->where('method', PaymentMethod::OFFLINE_BANK_TRANSFER)
            ->latest()
            ->paginate(15)
            ->through(function (Payment $payment) {
                $item = $payment->toArray();
                $item['has_receipt'] = ! empty($payment->receipt_file_path);

                return $item;
            });

        $instalmentStatus = (string) $request->query('instalment_status', 'all');
        if (! in_array($instalmentStatus, ['all', 'pending', 'overdue', 'paid'], true)) {
            $instalmentStatus = 'all';
        }

        $allInstalments = Instalment::with(['investment.user', 'investment.property', 'latestPayment'])
            ->notCancelled()
            ->orderBy('due_date')
            ->orderBy('instalment_number')
            ->get();

        $instalmentSummary = $this->scheduleService->summarize($allInstalments);

        $instalmentsQuery = Instalment::with(['investment.user', 'investment.property', 'latestPayment'])
            ->notCancelled()
            ->orderBy('due_date')
            ->orderBy('instalment_number');

        match ($instalmentStatus) {
            'overdue' => $instalmentsQuery->overdue(),
            'pending' => $instalmentsQuery->pending(),
            'paid'    => $instalmentsQuery->where('status', InstalmentStatus::PAID->value),
            default   => null,
        };

        $instalments = $instalmentsQuery->paginate(15, ['*'], 'instalments_page')->withQueryString();

        return Inertia::render('Admin/Payments/Index', [
            'payments'          => $payments,
            'instalments'       => $instalments,
            'instalmentSummary' => $instalmentSummary,
            'filters'           => [
                'tab'               => (string) $request->query('tab', 'offline'),
                'instalment_status' => $instalmentStatus,
            ],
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
