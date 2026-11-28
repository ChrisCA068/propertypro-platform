<?php

namespace App\Http\Controllers\Payment;

use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Payment\Exceptions\InvalidPaymentStateException;
use App\Domains\Payment\Exceptions\InvalidPaymentWebhookException;
use App\Domains\Payment\Services\PaystackGatewayService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PaystackPaymentController extends Controller
{
    public function __construct(
        protected PaystackGatewayService $paystackService
    ) {}

    /**
     * Initialize Paystack transaction for an investment.
     */
    public function initialize(Request $request, Investment $investment): JsonResponse
    {
        abort_unless($investment->user_id === $request->user()->id, 403);

        $investment->loadMissing('property');
        if ($investment->property && $investment->property->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
            return response()->json([
                'message' => 'Property has not completed legal due diligence and is not cleared for fractional sale.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $callbackUrl = route('payment.paystack.callback', $investment->uuid);
            $payment = $this->paystackService->initializePayment($investment, $request->user(), $callbackUrl);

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
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * Handle browser redirect callback from Paystack checkout and verify server-to-server.
     */
    public function callback(Request $request, Investment $investment): RedirectResponse
    {
        abort_unless($investment->user_id === $request->user()->id, 403);

        $reference = (string) ($request->query('reference') ?? $request->query('trxref') ?? '');
        if ($reference === '') {
            return redirect()->route('investor.checkout', $investment->uuid)
                ->withErrors(['payment' => 'Missing Paystack transaction reference in callback.']);
        }

        try {
            $this->paystackService->verifyAndSettleFromCallback($reference, $investment, $request->user());

            return redirect()->route('investor.portfolio')
                ->with('success', 'Paystack payment verified and units allotted to your portfolio.');
        } catch (InvalidPaymentWebhookException $e) {
            return redirect()->route('investor.checkout', $investment->uuid)
                ->withErrors(['payment' => $e->getMessage()]);
        }
    }

    /**
     * Webhook listener for Paystack server-to-server events.
     */
    public function webhook(Request $request): JsonResponse
    {
        $signature = $request->header('x-paystack-signature');
        $rawPayload = $request->getContent();

        if (! $this->paystackService->verifyWebhookSignature($signature, $rawPayload)) {
            return response()->json(['message' => 'Invalid webhook signature.'], Response::HTTP_UNAUTHORIZED);
        }

        $this->paystackService->handleWebhook($request->all());

        return response()->json(['status' => 'received']);
    }
}
