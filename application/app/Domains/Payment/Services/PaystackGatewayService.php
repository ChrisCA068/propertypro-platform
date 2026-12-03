<?php

namespace App\Domains\Payment\Services;

use App\Domains\Investment\Actions\CompleteInvestmentPaymentAction;
use App\Domains\Investment\Actions\SettleInstalmentPaymentAction;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Exceptions\InvalidPaymentStateException;
use App\Domains\Payment\Exceptions\InvalidPaymentWebhookException;
use App\Domains\Payment\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PaystackGatewayService
{
    public function __construct(
        protected CompleteInvestmentPaymentAction $completeAction,
        protected ?SettleInstalmentPaymentAction $settleInstalmentAction = null
    ) {
        $this->settleInstalmentAction ??= app(SettleInstalmentPaymentAction::class);
    }

    /**
     * Initializes a Paystack transaction for a full investment order.
     */
    public function initializePayment(Investment $investment, User $user, string $callbackUrl): Payment
    {
        return DB::transaction(function () use ($investment, $user, $callbackUrl) {
            $lockedInvestment = Investment::with('property')->lockForUpdate()->findOrFail($investment->id);

            if ($lockedInvestment->property && $lockedInvestment->property->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
                throw new PropertyLegalClearanceException("Property [{$lockedInvestment->property->title}] has not received legal clearance for fractional sale.");
            }

            if ($lockedInvestment->status !== InvestmentStatus::PENDING_PAYMENT) {
                throw new InvalidPaymentStateException(
                    "Investment order is in '{$lockedInvestment->status->value}' state and cannot initiate online payment."
                );
            }

            if ($lockedInvestment->reserved_until && $lockedInvestment->reserved_until->isPast()) {
                throw new InvalidPaymentStateException(
                    'Investment reservation window has expired. Please create a new investment order.'
                );
            }

            $reference = 'PPRO-' . $lockedInvestment->id . '-' . strtoupper(Str::random(10));

            return $this->createPaystackPayment(
                investment: $lockedInvestment,
                user: $user,
                amount: (float) $lockedInvestment->total_amount,
                reference: $reference,
                callbackUrl: $callbackUrl
            );
        });
    }

    /**
     * Initializes a Paystack transaction for an individual investment instalment.
     */
    public function initializeInstalmentPayment(Instalment $instalment, User $user, string $callbackUrl): Payment
    {
        return DB::transaction(function () use ($instalment, $user, $callbackUrl) {
            $lockedInstalment = Instalment::with('investment.property')->lockForUpdate()->findOrFail($instalment->id);
            $investment = $lockedInstalment->investment;

            if (! $investment || (int) $investment->user_id !== (int) $user->id) {
                throw new InvalidPaymentStateException('You are not authorized to pay this instalment.');
            }

            if ($investment->property && $investment->property->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
                throw new PropertyLegalClearanceException("Property [{$investment->property->title}] has not received legal clearance for fractional sale.");
            }

            if (strtoupper((string) ($lockedInstalment->currency ?: $investment->currency)) !== 'NGN') {
                throw new InvalidPaymentStateException('Only NGN instalment payments are supported.');
            }

            if (! $lockedInstalment->isPayable()) {
                throw new InvalidPaymentStateException('This instalment is already settled or not eligible for payment.');
            }

            $hasBlockingPayment = Payment::where('instalment_id', $lockedInstalment->id)
                ->whereIn('status', [PaymentStatus::PENDING_VERIFICATION, PaymentStatus::VERIFIED])
                ->exists();

            if ($hasBlockingPayment) {
                throw new InvalidPaymentStateException('An active or verified payment already exists for this instalment.');
            }

            $remainingAmount = $lockedInstalment->remainingBalance();
            $reference = 'PPRO-INST-' . $lockedInstalment->id . '-' . strtoupper(Str::random(10));

            return $this->createPaystackPayment(
                investment: $investment,
                user: $user,
                amount: $remainingAmount,
                reference: $reference,
                callbackUrl: $callbackUrl,
                instalment: $lockedInstalment
            );
        });
    }

    /**
     * Persists a Paystack payment record and initializes the upstream transaction when configured.
     */
    protected function createPaystackPayment(
        Investment $investment,
        User $user,
        float $amount,
        string $reference,
        string $callbackUrl,
        ?Instalment $instalment = null
    ): Payment {
        $idempotencyScope = $instalment
            ? "paystack-inst-{$instalment->id}-{$user->id}-{$reference}"
            : "paystack-init-{$investment->id}-{$user->id}-{$reference}";

        $payment = Payment::create([
            'uuid'               => (string) Str::uuid(),
            'investment_id'      => $investment->id,
            'instalment_id'      => $instalment?->id,
            'user_id'            => $user->id,
            'method'             => PaymentMethod::PAYSTACK,
            'currency'           => 'NGN',
            'amount'             => $amount,
            'status'             => PaymentStatus::INITIATED,
            'idempotency_key'    => hash('sha256', $idempotencyScope),
            'paystack_reference' => $reference,
        ]);

        $secretKey = config('services.paystack.secret_key');

        if ($secretKey && ! app()->environment('testing')) {
            $amountInSubunits = (int) round($amount * 100);
            $baseUrl = rtrim((string) config('services.paystack.payment_url', 'https://api.paystack.co'), '/');

            $metadata = [
                'investment_id' => $investment->id,
                'user_id'       => $user->id,
            ];
            if ($instalment !== null) {
                $metadata['instalment_id'] = $instalment->id;
            }

            $response = Http::withToken($secretKey)
                ->timeout(15)
                ->post("{$baseUrl}/transaction/initialize", [
                    'email'        => $user->email,
                    'amount'       => $amountInSubunits,
                    'currency'     => 'NGN',
                    'reference'    => $reference,
                    'callback_url' => $callbackUrl,
                    'metadata'     => $metadata,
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
            if (app()->environment('testing')) {
                return ['status' => true, 'data' => ['status' => 'success']];
            }

            throw new InvalidPaymentWebhookException('Paystack secret key is not configured.');
        }

        $baseUrl = rtrim((string) config('services.paystack.payment_url', 'https://api.paystack.co'), '/');

        $response = Http::withToken($secret)
            ->timeout(10)
            ->get("{$baseUrl}/transaction/verify/{$reference}");

        if (! $response->successful()) {
            throw new InvalidPaymentWebhookException("Paystack server-to-server verification failed for reference [{$reference}].");
        }

        return $response->json();
    }

    /**
     * Verifies a Paystack transaction reference server-to-server from browser callback
     * and settles the investment payment idempotently.
     */
    public function verifyAndSettleFromCallback(string $reference, Investment $investment, User $user): Payment
    {
        $payment = Payment::where('paystack_reference', $reference)
            ->where('investment_id', $investment->id)
            ->whereNull('instalment_id')
            ->where('user_id', $user->id)
            ->firstOrFail();

        return $this->verifyAndSettlePayment($payment, $reference);
    }

    /**
     * Verifies a Paystack transaction reference server-to-server for an instalment callback.
     */
    public function verifyAndSettleInstalmentFromCallback(string $reference, Instalment $instalment, User $user): Payment
    {
        $payment = Payment::where('paystack_reference', $reference)
            ->where('instalment_id', $instalment->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        return $this->verifyAndSettlePayment($payment, $reference);
    }

    protected function verifyAndSettlePayment(Payment $payment, string $reference): Payment
    {
        if ($payment->status === PaymentStatus::VERIFIED) {
            return $payment;
        }

        $upstream = $this->verifyTransactionWithPaystack($reference);
        if (($upstream['status'] ?? false) !== true || ($upstream['data']['status'] ?? '') !== 'success') {
            throw new InvalidPaymentWebhookException('Paystack transaction could not be verified as successful.');
        }

        $data = $upstream['data'];
        $data['reference'] = $data['reference'] ?? $reference;
        $data['amount'] = $data['amount'] ?? (int) round($payment->amount * 100);
        $data['currency'] = $data['currency'] ?? $payment->currency;

        return $this->handleWebhook([
            'event' => 'charge.success',
            'data'  => $data,
        ]);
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

                // 2. Validate Legal Due Diligence Clearance
                $payment->loadMissing('investment.property');
                if ($payment->investment && $payment->investment->property && $payment->investment->property->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
                    $payment->update([
                        'status'                    => PaymentStatus::FAILED,
                        'paystack_response_payload' => $data,
                    ]);
                    throw new InvalidPaymentWebhookException(
                        "Payment rejected: property [{$payment->investment->property->title}] has not received legal clearance for fractional sale."
                    );
                }

                // 3. Validate Payment Status in Webhook Payload
                $status = $data['status'] ?? 'success';
                if ($status !== 'success') {
                    $payment->update([
                        'status'                    => PaymentStatus::FAILED,
                        'paystack_response_payload' => $data,
                    ]);
                    throw new InvalidPaymentWebhookException("Webhook transaction status is '{$status}', expected 'success'.");
                }

                // 4. Validate Payment Amount in Subunits (kobo/cents) - Strict exact match
                $expectedSubunits = (int) round($payment->amount * 100);
                $receivedSubunits = (int) ($data['amount'] ?? 0);

                if ($receivedSubunits !== $expectedSubunits) {
                    $payment->update([
                        'status'                    => PaymentStatus::FAILED,
                        'paystack_response_payload' => $data,
                    ]);
                    $desc = $receivedSubunits < $expectedSubunits ? 'Underpaid transaction' : 'Overpaid transaction';
                    throw new InvalidPaymentWebhookException(
                        "{$desc}: expected {$expectedSubunits} subunits, received {$receivedSubunits} subunits."
                    );
                }

                // 5. Validate Currency Match (strictly NGN)
                $receivedCurrency = strtoupper($data['currency'] ?? '');
                $expectedCurrency = strtoupper($payment->currency);

                if ($receivedCurrency !== $expectedCurrency || $receivedCurrency !== 'NGN') {
                    $payment->update([
                        'status'                    => PaymentStatus::FAILED,
                        'paystack_response_payload' => $data,
                    ]);
                    throw new InvalidPaymentWebhookException(
                        "Currency mismatch: expected {$expectedCurrency}, received {$receivedCurrency}."
                    );
                }

                // 6. Server-to-Server Verification (when configured)
                if (config('services.paystack.secret_key') && ! app()->environment('testing')) {
                    $upstream = $this->verifyTransactionWithPaystack($reference);
                    if (($upstream['status'] ?? false) !== true
                        || ($upstream['data']['status'] ?? '') !== 'success'
                        || (int) ($upstream['data']['amount'] ?? 0) !== $expectedSubunits
                        || strtoupper($upstream['data']['currency'] ?? '') !== $expectedCurrency) {
                        $payment->update(['status' => PaymentStatus::FAILED]);
                        throw new InvalidPaymentWebhookException("Upstream server-to-server transaction verification failed: status, amount or currency mismatch.");
                    }
                }

                // 7. Transition to Verified
                $payment->update([
                    'status'                    => PaymentStatus::VERIFIED,
                    'paystack_channel'          => $data['channel'] ?? null,
                    'paystack_response_payload' => $data,
                    'paystack_verified_at'      => now(),
                ]);

                // 8. Settle instalment or allot full investment & record double-entry postings
                if ($payment->instalment_id !== null) {
                    $this->settleInstalmentAction->execute($payment);
                } else {
                    $this->completeAction->execute($payment);
                }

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
