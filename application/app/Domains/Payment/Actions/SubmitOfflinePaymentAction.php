<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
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
        $investment->loadMissing('property');
        if ($investment->property && $investment->property->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
            throw new PropertyLegalClearanceException(
                "Property [{$investment->property->title}] has not received legal clearance for fractional sale."
            );
        }

        return DB::transaction(function () use ($investment, $user, $data, $receiptFile) {
            $path = $receiptFile->store('payments/receipts', 'local');
            $idempotencyKey = hash('sha256', "offline-pay-{$investment->id}-{$data['bank_reference']}-{$user->id}");

            $payment = Payment::create([
                'uuid'                 => (string) Str::uuid(),
                'investment_id'        => $investment->id,
                'user_id'              => $user->id,
                'method'               => PaymentMethod::OFFLINE_BANK_TRANSFER,
                'currency'             => $investment->currency,
                'amount'               => $investment->total_amount,
                'status'               => PaymentStatus::PENDING_VERIFICATION,
                'idempotency_key'      => $idempotencyKey,
                'bank_name'            => $data['bank_name'],
                'account_number_last4' => $data['account_number_last4'],
                'bank_reference'       => $data['bank_reference'],
                'transfer_date'        => $data['transfer_date'],
                'receipt_disk'         => 'local',
                'receipt_file_path'    => $path,
                'receipt_mime_type'    => $receiptFile->getClientMimeType() ?: 'application/octet-stream',
                'receipt_size_bytes'   => $receiptFile->getSize(),
            ]);

            // Mark investment as escrow_held awaiting manual administrative clearance
            $investment->update([
                'status'         => InvestmentStatus::ESCROW_HELD,
                'payment_method' => PaymentMethod::OFFLINE_BANK_TRANSFER,
            ]);

            return $payment;
        });
    }
}
