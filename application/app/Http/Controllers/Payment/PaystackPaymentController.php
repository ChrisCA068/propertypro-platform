<?php

namespace App\Http\Controllers\Payment;

use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Payment\Services\PaystackGatewayService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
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

        $callbackUrl = route('investor.portfolio');
        $payment = $this->paystackService->initializePayment($investment, $request->user(), $callbackUrl);

        return response()->json([
            'status'               => 'success',
            'paystack_reference'   => $payment->paystack_reference,
            'paystack_access_code' => $payment->paystack_access_code,
            'amount'               => $payment->amount,
            'currency'             => $payment->currency,
        ]);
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
