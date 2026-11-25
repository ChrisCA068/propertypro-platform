<?php

namespace App\Domains\Payment\Services;

use App\Domains\Investment\Actions\CompleteInvestmentPaymentAction;
use App\Domains\Investment\Models\Investment;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Exceptions\InvalidPaymentWebhookException;
use App\Domains\Payment\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PaystackGatewayService
{
    public function __construct(
        protected CompleteInvestmentPaymentAction $completeAction
    ) {}

    /**
     * Initializes a Paystack transaction.
     */
    public function initializePayment(Investment $investment, User $user, string $callbackUrl): Payment
    {
        $reference = 'PPRO-' . $investment->id . '-' . strtoupper(Str::random(10));
        $idempotencyKey = hash('sha256', "paystack-init-{$investment->id}-{$user->id}-{$reference}");

        $payment = Payment::create([
            'uuid'               => (string) Str::uuid(),
            'investment_id'      => $investment->id,
            'user_id'            => $user->id,
            'method'             => PaymentMethod::PAYSTACK,
            'currency'           => $investment->currency,
            'amount'             => $investment->total_amount,
            'status'             => PaymentStatus::INITIATED,
            'idempotency_key'    => $idempotencyKey,
            'paystack_reference' => $reference,
        ]);

        $secretKey = config('services.paystack.secret_key');

        if ($secretKey && ! app()->environment('testing')) {
            $amountInSubunits = (int) ($investment->total_amount * 100);

            $response = Http::withToken($secretKey)
                ->post('https://api.paystack.co/transaction/initialize', [
                    'email'        => $user->email,
                    'amount'       => $amountInSubunits,
                    'currency'     => $investment->currency,
                    'reference'    => $reference,
                    'callback_url' => $callbackUrl,
                    'metadata'     => [
                        'investment_id' => $investment->id,
                        'user_id'       => $user->id,
                    ],
                ]);

            if ($response->successful()) {
                $data = $response->json('data');
                $payment->update([
                    'paystack_access_code'      => $data['access_code'] ?? null,
                    'paystack_response_payload' => $data,
                ]);
            }
        }

        return $payment;
    }

    /**
     * Verifies webhook HMAC signature.
     */
    public function verifyWebhookSignature(?string $signature, string $rawPayload): bool
    {
        $secret = config('services.paystack.secret_key');
        if (! $secret || ! $signature) {
            return false;
        }

        $expected = hash_hmac('sha512', $rawPayload, $secret);
        return hash_equals($expected, $signature);
    }

    /**
     * Handles an incoming verified Paystack webhook event idempotently.
     */
    public function handleWebhook(array $eventData): Payment
    {
        $event = $eventData['event'] ?? '';
        $data = $eventData['data'] ?? [];

        if ($event !== 'charge.success') {
            throw new InvalidPaymentWebhookException("Unsupported webhook event: {$event}");
        }

        $reference = $data['reference'] ?? null;

        if (! $reference) {
            throw new InvalidPaymentWebhookException("Missing transaction reference in webhook data.");
        }

        return DB::transaction(function () use ($reference, $data) {
            $payment = Payment::where('paystack_reference', $reference)
                ->lockForUpdate()
                ->firstOrFail();

            if ($payment->status === PaymentStatus::VERIFIED) {
                return $payment; // Idempotent: already processed
            }

            $payment->update([
                'status'                    => PaymentStatus::VERIFIED,
                'paystack_channel'          => $data['channel'] ?? null,
                'paystack_response_payload' => $data,
                'paystack_verified_at'      => now(),
            ]);

            // Allot investment and record double-entry postings
            $this->completeAction->execute($payment);

            return $payment;
        });
    }
}
