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
            $amountInSubunits = (int) round($investment->total_amount * 100);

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
     * Verifies webhook HMAC-SHA512 signature.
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
     * Executes server-to-server transaction verification with Paystack API.
     *
     * @param string $reference
     * @return array<string, mixed>
     * @throws InvalidPaymentWebhookException
     */
    public function verifyTransactionWithPaystack(string $reference): array
    {
        $secret = config('services.paystack.secret_key');
        if (! $secret) {
            // In local/testing environments without secret key, return trusted mock
            return ['status' => true, 'data' => ['status' => 'success']];
        }

        $response = Http::withToken($secret)
            ->timeout(10)
            ->get("https://api.paystack.co/transaction/verify/{$reference}");

        if (! $response->successful()) {
            throw new InvalidPaymentWebhookException("Paystack server-to-server verification failed for reference [{$reference}].");
        }

        return $response->json();
    }

    /**
     * Handles an incoming verified Paystack webhook event idempotently,
     * validating status, amount subunits, currency, and server-to-server confirmation.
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

        try {
            return DB::transaction(function () use ($reference, $data) {
                $payment = Payment::where('paystack_reference', $reference)
                    ->lockForUpdate()
                    ->firstOrFail();

                // 1. Idempotency Check
                if ($payment->status === PaymentStatus::VERIFIED) {
                    return $payment; // Idempotent: already processed
                }

                // 2. Validate Payment Status in Webhook Payload
                $status = $data['status'] ?? 'success';
                if ($status !== 'success') {
                    $payment->update([
                        'status'                    => PaymentStatus::FAILED,
                        'paystack_response_payload' => $data,
                    ]);
                    throw new InvalidPaymentWebhookException("Webhook transaction status is '{$status}', expected 'success'.");
                }

                // 3. Validate Payment Amount in Subunits (kobo/cents)
                $expectedSubunits = (int) round($payment->amount * 100);
                $receivedSubunits = (int) ($data['amount'] ?? 0);

                if ($receivedSubunits < $expectedSubunits) {
                    $payment->update([
                        'status'                    => PaymentStatus::FAILED,
                        'paystack_response_payload' => $data,
                    ]);
                    throw new InvalidPaymentWebhookException(
                        "Underpaid transaction: expected {$expectedSubunits} subunits, received {$receivedSubunits} subunits."
                    );
                }

                // 4. Validate Currency Match
                $receivedCurrency = strtoupper($data['currency'] ?? '');
                $expectedCurrency = strtoupper($payment->currency);

                if ($receivedCurrency !== $expectedCurrency) {
                    $payment->update([
                        'status'                    => PaymentStatus::FAILED,
                        'paystack_response_payload' => $data,
                    ]);
                    throw new InvalidPaymentWebhookException(
                        "Currency mismatch: expected {$expectedCurrency}, received {$receivedCurrency}."
                    );
                }

                // 5. Server-to-Server Verification (when configured)
                if (config('services.paystack.secret_key') && ! app()->environment('testing')) {
                    $upstream = $this->verifyTransactionWithPaystack($reference);
                    if (($upstream['status'] ?? false) !== true || ($upstream['data']['status'] ?? '') !== 'success') {
                        $payment->update(['status' => PaymentStatus::FAILED]);
                        throw new InvalidPaymentWebhookException("Upstream server-to-server transaction verification failed.");
                    }
                }

                // 6. Transition to Verified
                $payment->update([
                    'status'                    => PaymentStatus::VERIFIED,
                    'paystack_channel'          => $data['channel'] ?? null,
                    'paystack_response_payload' => $data,
                    'paystack_verified_at'      => now(),
                ]);

                // 7. Allot investment, allocate legal ownership interest, and record double-entry postings
                $this->completeAction->execute($payment);

                return $payment;
            });
        } catch (InvalidPaymentWebhookException $e) {
            Payment::where('paystack_reference', $reference)->update([
                'status'                    => PaymentStatus::FAILED,
                'paystack_response_payload' => $data,
            ]);
            throw $e;
        }
    }
}
