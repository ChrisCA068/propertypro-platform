<?php

namespace App\Http\Controllers\Investor;

use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Services\InstalmentScheduleService;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Payment\Actions\SubmitOfflinePaymentAction;
use App\Domains\Payment\Exceptions\InvalidPaymentStateException;
use App\Domains\Payment\Exceptions\InvalidPaymentWebhookException;
use App\Domains\Payment\Models\Payment;
use App\Domains\Payment\Services\PaystackGatewayService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class InstalmentController extends Controller
{
    public function __construct(
        protected InstalmentScheduleService $scheduleService,
        protected PaystackGatewayService $paystackService,
        protected SubmitOfflinePaymentAction $submitOfflineAction
    ) {}

    /**
     * List all instalment schedules, summary metrics, and payment history for the investor.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $filter = (string) $request->query('status', 'all');
        if (! in_array($filter, ['all', 'upcoming', 'pending', 'paid', 'overdue'], true)) {
            $filter = 'all';
        }

        $allInstalments = Instalment::with([
            'investment.property',
            'payments' => fn ($q) => $q->latest('id'),
        ])
            ->notCancelled()
            ->whereHas('investment', fn ($q) => $q->where('user_id', $user->id))
            ->orderBy('due_date')
            ->orderBy('instalment_number')
            ->get();

        $summary = $this->scheduleService->summarize($allInstalments);

        $filtered = $allInstalments->filter(function (Instalment $item) use ($filter) {
            $effective = $item->effectiveStatus();
            return match ($filter) {
                'all'      => true,
                'paid'     => $effective === 'paid',
                'overdue'  => $effective === 'overdue',
                'pending'  => in_array($effective, ['pending', 'partially_paid'], true),
                'upcoming' => in_array($effective, ['pending', 'partially_paid'], true)
                    && $item->due_date !== null
                    && $item->due_date->isAfter(today()),
            };
        })->values();

        $paymentHistory = Payment::with('instalment.investment.property')
            ->where('user_id', $user->id)
            ->whereNotNull('instalment_id')
            ->latest('id')
            ->take(20)
            ->get();

        return Inertia::render('Investor/Instalments', [
            'instalments'    => $filtered,
            'summary'        => $summary,
            'paymentHistory' => $paymentHistory,
            'activeFilter'   => $filter,
        ]);
    }

    /**
     * Show payment checkout options and history for a single instalment.
     */
    public function show(Instalment $instalment): Response
    {
        Gate::authorize('view', $instalment);

        $instalment->load([
            'investment.property',
            'payments' => fn ($q) => $q->latest('id'),
        ]);

        return Inertia::render('Investor/InstalmentCheckout', [
            'instalment'       => $instalment,
            'remainingBalance' => $instalment->remainingBalance(),
        ]);
    }

    /**
     * Initialize a Paystack transaction for an eligible instalment.
     */
    public function initializePaystack(Request $request, Instalment $instalment): JsonResponse
    {
        Gate::authorize('pay', $instalment);

        try {
            $callbackUrl = route('investor.instalments.paystack.callback', $instalment->uuid);
            $payment = $this->paystackService->initializeInstalmentPayment($instalment, $request->user(), $callbackUrl);

            return response()->json([
                'status'               => 'success',
                'paystack_reference'   => $payment->paystack_reference,
                'paystack_access_code' => $payment->paystack_access_code,
                'authorization_url'    => $payment->paystack_response_payload['authorization_url'] ?? null,
                'amount'               => $payment->amount,
                'currency'             => $payment->currency,
            ]);
        } catch (PropertyLegalClearanceException|InvalidPaymentStateException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * Handle Paystack callback for an instalment and verify server-to-server.
     */
    public function paystackCallback(Request $request, Instalment $instalment): RedirectResponse
    {
        $instalment->loadMissing('investment');
        abort_unless((int) $instalment->investment?->user_id === (int) $request->user()->id, 403);

        $reference = (string) ($request->query('reference') ?? $request->query('trxref') ?? '');
        if ($reference === '') {
            return redirect()->route('investor.instalments.show', $instalment->uuid)
                ->withErrors(['payment' => 'Missing Paystack transaction reference in callback.']);
        }

        try {
            $this->paystackService->verifyAndSettleInstalmentFromCallback($reference, $instalment, $request->user());

            return redirect()->route('investor.instalments')
                ->with('success', "Paystack payment verified for Instalment #{$instalment->instalment_number}.");
        } catch (InvalidPaymentWebhookException|InvalidPaymentStateException $e) {
            return redirect()->route('investor.instalments.show', $instalment->uuid)
                ->withErrors(['payment' => $e->getMessage()]);
        }
    }

    /**
     * Submit offline bank transfer proof of payment for an individual instalment.
     */
    public function storeOffline(Request $request, Instalment $instalment): RedirectResponse
    {
        Gate::authorize('pay', $instalment);

        $validated = $request->validate([
            'bank_name'            => ['required', 'string', 'max:100'],
            'account_number_last4' => ['required', 'string', 'size:4'],
            'bank_reference'       => ['required', 'string', 'max:100'],
            'transfer_date'        => ['required', 'date'],
            'receipt_file'         => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        try {
            $this->submitOfflineAction->executeForInstalment(
                $instalment,
                $request->user(),
                $validated,
                $request->file('receipt_file')
            );

            return redirect()->route('investor.instalments')->with(
                'success',
                "Bank transfer receipt for Instalment #{$instalment->instalment_number} submitted for administrative verification."
            );
        } catch (PropertyLegalClearanceException|InvalidPaymentStateException $e) {
            return redirect()->back()->withErrors(['payment' => $e->getMessage()]);
        }
    }

    /**
     * Initiate payment for an instalment using the selected verified payment rail.
     */
    public function pay(Request $request, Instalment $instalment): JsonResponse|RedirectResponse
    {
        Gate::authorize('pay', $instalment);

        $validated = $request->validate([
            'method' => ['required', Rule::in(['paystack', 'offline_bank_transfer'])],
        ]);

        if ($validated['method'] === 'paystack') {
            return $this->initializePaystack($request, $instalment);
        }

        return $this->storeOffline($request, $instalment);
    }
}
