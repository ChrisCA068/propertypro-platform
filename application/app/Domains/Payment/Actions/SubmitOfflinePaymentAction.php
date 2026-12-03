<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Exceptions\InvalidPaymentStateException;
use App\Domains\Payment\Models\Payment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SubmitOfflinePaymentAction
{
    /**
     * Submits an offline bank transfer proof of payment.
     *
     * @param Investment $investment
     * @param User $user
     * @param array{
     *     bank_name: string,
     *     account_number_last4: string,
     *     bank_reference: string,
     *     transfer_date: string,
     * } $data
     * @param UploadedFile $receiptFile
     * @return Payment
     */
    public function execute(Investment $investment, User $user, array $data, UploadedFile $receiptFile): Payment
    {
        return DB::transaction(function () use ($investment, $user, $data, $receiptFile) {
            $lockedInvestment = Investment::with('property')->lockForUpdate()->findOrFail($investment->id);

            if ($lockedInvestment->property && $lockedInvestment->property->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
                throw new PropertyLegalClearanceException(
                    "Property [{$lockedInvestment->property->title}] has not received legal clearance for fractional sale."
                );
            }

            if ($lockedInvestment->status !== InvestmentStatus::PENDING_PAYMENT) {
                throw new InvalidPaymentStateException(
                    "Investment order is in '{$lockedInvestment->status->value}' state and cannot accept offline payment submissions."
                );
            }

            if ($lockedInvestment->reserved_until && $lockedInvestment->reserved_until->isPast()) {
                throw new InvalidPaymentStateException(
                    'Investment reservation window has expired. Please create a new investment order.'
                );
            }

            $payment = $this->storeOfflinePaymentRecord(
                investment: $lockedInvestment,
                user: $user,
                amount: (float) $lockedInvestment->total_amount,
                idempotencyScope: "offline-pay-{$lockedInvestment->id}-{$data['bank_reference']}-{$user->id}",
                data: $data,
                receiptFile: $receiptFile
            );

            // Mark investment as escrow_held awaiting manual administrative clearance
            $lockedInvestment->update([
                'status'         => InvestmentStatus::ESCROW_HELD,
                'payment_method' => PaymentMethod::OFFLINE_BANK_TRANSFER,
            ]);

            return $payment;
        });
    }

    /**
     * Submits an offline bank transfer proof of payment for an individual instalment.
     * Does NOT mark the instalment paid until admin verification succeeds.
     */
    public function executeForInstalment(Instalment $instalment, User $user, array $data, UploadedFile $receiptFile): Payment
    {
        return DB::transaction(function () use ($instalment, $user, $data, $receiptFile) {
            $lockedInstalment = Instalment::with('investment.property')->lockForUpdate()->findOrFail($instalment->id);
            $investment = $lockedInstalment->investment;

            if (! $investment || (int) $investment->user_id !== (int) $user->id) {
                throw new InvalidPaymentStateException('You are not authorized to pay this instalment.');
            }

            if ($investment->property && $investment->property->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
                throw new PropertyLegalClearanceException(
                    "Property [{$investment->property->title}] has not received legal clearance for fractional sale."
                );
            }

            if (! $lockedInstalment->isPayable()) {
                throw new InvalidPaymentStateException('This instalment is already settled or not eligible for payment.');
            }

            $hasBlockingPayment = Payment::where('instalment_id', $lockedInstalment->id)
                ->whereIn('status', [PaymentStatus::PENDING_VERIFICATION, PaymentStatus::VERIFIED])
                ->exists();

            if ($hasBlockingPayment) {
                throw new InvalidPaymentStateException(
                    'An offline or verified payment is already pending review or completed for this instalment.'
                );
            }

            $payment = $this->storeOfflinePaymentRecord(
                investment: $investment,
                user: $user,
                amount: $lockedInstalment->remainingBalance(),
                idempotencyScope: "offline-inst-{$lockedInstalment->id}-{$data['bank_reference']}-{$user->id}",
                data: $data,
                receiptFile: $receiptFile,
                instalment: $lockedInstalment
            );

            if ($investment->status === InvestmentStatus::PENDING_PAYMENT) {
                $investment->update([
                    'payment_method' => PaymentMethod::OFFLINE_BANK_TRANSFER,
                    'reserved_until' => null,
                ]);
            }

            return $payment;
        });
    }

    protected function storeOfflinePaymentRecord(
        Investment $investment,
        User $user,
        float $amount,
        string $idempotencyScope,
        array $data,
        UploadedFile $receiptFile,
        ?Instalment $instalment = null
    ): Payment {
        $path = $receiptFile->store('payments/receipts', 'local');

        return Payment::create([
            'uuid'                 => (string) Str::uuid(),
            'investment_id'        => $investment->id,
            'instalment_id'        => $instalment?->id,
            'user_id'              => $user->id,
            'method'               => PaymentMethod::OFFLINE_BANK_TRANSFER,
            'currency'             => 'NGN',
            'amount'               => $amount,
            'status'               => PaymentStatus::PENDING_VERIFICATION,
            'idempotency_key'      => hash('sha256', $idempotencyScope),
            'bank_name'            => $data['bank_name'],
            'account_number_last4' => $data['account_number_last4'],
            'bank_reference'       => $data['bank_reference'],
            'transfer_date'        => $data['transfer_date'],
            'receipt_disk'         => 'local',
            'receipt_file_path'    => $path,
            'receipt_mime_type'    => $receiptFile->getClientMimeType() ?: 'application/octet-stream',
            'receipt_size_bytes'   => $receiptFile->getSize(),
        ]);
    }
}
