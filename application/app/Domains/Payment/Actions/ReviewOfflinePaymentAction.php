<?php

namespace App\Domains\Payment\Actions;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Investment\Actions\CompleteInvestmentPaymentAction;
use App\Domains\Investment\Actions\SettleInstalmentPaymentAction;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReviewOfflinePaymentAction
{
    public function __construct(
        protected CompleteInvestmentPaymentAction $completeAction,
        protected ?SettleInstalmentPaymentAction $settleInstalmentAction = null
    ) {
        $this->settleInstalmentAction ??= app(SettleInstalmentPaymentAction::class);
    }

    /**
     * Reviews, approves, or rejects an offline bank transfer proof of payment.
     *
     * @param Payment $payment
     * @param bool $approved
     * @param User $admin
     * @param string|null $reviewerNotes
     * @return Payment
     */
    public function execute(Payment $payment, bool $approved, User $admin, ?string $reviewerNotes = null): Payment
    {
        return DB::transaction(function () use ($payment, $approved, $admin, $reviewerNotes) {
            $lockedPayment = Payment::lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->status !== PaymentStatus::PENDING_VERIFICATION) {
                return $lockedPayment; // Idempotency
            }

            if ($approved) {
                $investment = $lockedPayment->investment;
                $investment->loadMissing('property');
                if ($investment->property && $investment->property->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
                    throw new PropertyLegalClearanceException(
                        "Cannot approve offline payment: property [{$investment->property->title}] is in clearance status '{$investment->property->legal_clearance_status->value}' and is not cleared for fractional sale."
                    );
                }

                $lockedPayment->update([
                    'status'         => PaymentStatus::VERIFIED,
                    'reviewed_by_id' => $admin->id,
                    'reviewed_at'    => now(),
                    'reviewer_notes' => $reviewerNotes,
                ]);

                // Settle instalment or allot full investment and record double-entry postings
                if ($lockedPayment->instalment_id !== null) {
                    $this->settleInstalmentAction->execute($lockedPayment);
                } else {
                    $this->completeAction->execute($lockedPayment);
                }
            } else {
                $lockedPayment->update([
                    'status'         => PaymentStatus::REJECTED,
                    'reviewed_by_id' => $admin->id,
                    'reviewed_at'    => now(),
                    'reviewer_notes' => $reviewerNotes,
                ]);

                // Cancel lump-sum investment and restore units; for instalment payments, keep schedule open for retry
                if ($lockedPayment->instalment_id === null) {
                    $investment = $lockedPayment->investment;
                    $investment->update(['status' => InvestmentStatus::CANCELLED]);

                    $property = Property::lockForUpdate()->find($investment->property_id);
                    if ($property && $property->available_units !== null) {
                        $property->increment('available_units', $investment->units_count);
                    }
                }
            }

            AuditLog::create([
                'actor_id'    => $admin->id,
                'action'      => $approved ? 'offline_payment_approved' : 'offline_payment_rejected',
                'entity_type' => Payment::class,
                'entity_id'   => $lockedPayment->id,
                'old_values'  => ['status' => 'pending_verification'],
                'new_values'  => ['status' => $lockedPayment->status->value, 'reviewer_notes' => $reviewerNotes],
                'ip_address'  => request()->ip(),
                'user_agent'  => request()->userAgent(),
                'created_at'  => now(),
            ]);

            return $lockedPayment;
        });
    }
}
