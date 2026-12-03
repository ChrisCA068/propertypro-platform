<?php

namespace App\Domains\Investment\Actions;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Models\LedgerJournalEntry;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Investment\Enums\InstalmentStatus;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Events\InvestmentAllottedEvent;
use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\LegalOwnership\Services\LegalOwnershipService;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Exceptions\InvalidPaymentStateException;
use App\Domains\Payment\Models\Payment;
use App\Notifications\PlatformAlertNotification;
use App\Support\SafeNotificationDispatcher;
use Illuminate\Support\Facades\DB;

class SettleInstalmentPaymentAction
{
    public function __construct(
        protected LedgerService $ledgerService,
        protected LegalOwnershipService $legalOwnershipService
    ) {}

    /**
     * Settles an instalment ONLY after its linked Payment has been verified.
     * Posts balanced double-entry ledger entries, prevents duplicate settlement,
     * and allots the parent investment once all instalments are paid.
     */
    public function execute(Payment $payment): Instalment
    {
        if ($payment->instalment_id === null) {
            throw new InvalidPaymentStateException('Payment is not linked to an investment instalment.');
        }

        if ($payment->status !== PaymentStatus::VERIFIED) {
            throw new InvalidPaymentStateException('Instalment cannot be marked paid before payment verification succeeds.');
        }

        return DB::transaction(function () use ($payment) {
            $instalment = Instalment::with(['investment.property', 'investment.user'])
                ->lockForUpdate()
                ->findOrFail($payment->instalment_id);

            $investment = Investment::with('property', 'user')
                ->lockForUpdate()
                ->findOrFail($instalment->investment_id);

            $property = $investment->property;
            if (! $property || $property->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
                throw new PropertyLegalClearanceException(
                    "Property [{$property?->title}] is not cleared for fractional sale and cannot settle instalments."
                );
            }

            // Idempotency guard: if already settled or ledger entry already recorded for this instalment, do not double-post
            if ($instalment->status === InstalmentStatus::PAID) {
                return $instalment;
            }

            $alreadyPosted = LedgerJournalEntry::where('reference_type', Instalment::class)
                ->where('reference_id', $instalment->id)
                ->exists();

            if ($alreadyPosted) {
                if ($instalment->status !== InstalmentStatus::PAID) {
                    $instalment->update([
                        'amount_paid' => $instalment->amount_due,
                        'status'      => InstalmentStatus::PAID,
                        'paid_at'     => $instalment->paid_at ?? now(),
                    ]);
                }

                return $instalment->fresh();
            }

            $remaining = $instalment->remainingBalance();
            $paidAmount = round((float) $payment->amount, 2);

            if (abs($paidAmount - $remaining) > 0.01) {
                throw new InvalidPaymentStateException(
                    "Instalment payment amount ({$paidAmount}) does not match remaining balance ({$remaining})."
                );
            }

            $currency = $instalment->currency ?: $investment->currency;

            $platformEscrow = $this->ledgerService->getOrCreateSystemAccount(
                "SYS-ESCROW-{$currency}",
                "Platform Escrow Holdings ({$currency})",
                AccountType::ASSET,
                $currency
            );

            $investorEquity = $this->ledgerService->getOrCreateSystemAccount(
                "INV-CAPITAL-U{$investment->user_id}-{$currency}",
                "Investor Capital ({$investment->user->name} - {$currency})",
                AccountType::LIABILITY,
                $currency
            );

            $this->ledgerService->post(
                $currency,
                "Instalment #{$instalment->instalment_number} Settlement: {$property->title} (Investment #{$investment->id})",
                [
                    ['account' => $platformEscrow, 'direction' => PostingDirection::DEBIT, 'amount' => $paidAmount],
                    ['account' => $investorEquity, 'direction' => PostingDirection::CREDIT, 'amount' => $paidAmount],
                ],
                Instalment::class,
                $instalment->id,
                $payment->user ?? $investment->user
            );

            $newAmountPaid = round((float) $instalment->amount_paid + $paidAmount, 2);
            $fullyPaid = $newAmountPaid >= round((float) $instalment->amount_due, 2);

            $instalment->update([
                'amount_paid' => min((float) $instalment->amount_due, $newAmountPaid),
                'status'      => $fullyPaid ? InstalmentStatus::PAID : InstalmentStatus::PARTIALLY_PAID,
                'paid_at'     => $fullyPaid ? now() : null,
            ]);

            $remainingUnpaidCount = Instalment::where('investment_id', $investment->id)
                ->where('status', '!=', InstalmentStatus::CANCELLED->value)
                ->where('status', '!=', InstalmentStatus::PAID->value)
                ->count();

            if ($remainingUnpaidCount === 0 && ! $investment->status->isCompleted()) {
                $investment->update([
                    'status'         => InvestmentStatus::ALLOTTED,
                    'allotted_at'    => now(),
                    'payment_method' => $payment->method,
                    'reserved_until' => null,
                ]);

                if ($investment->ownership_record_id === null) {
                    $totalPrice = (float) $property->price_total;
                    $acquisitionValue = (float) $investment->total_amount;
                    $ownershipPercentage = $totalPrice > 0 ? round(($acquisitionValue / $totalPrice) * 100, 6) : 0.000000;

                    $ownershipRecord = $this->legalOwnershipService->allocateOwnershipInterest(
                        property: $property,
                        investor: $investment->user,
                        percentage: $ownershipPercentage,
                        unitsCount: $investment->units_count,
                        acquisitionValue: $acquisitionValue,
                        performedBy: $payment->user ?? $investment->user,
                        investment: $investment,
                        legalInstrumentType: $property->ownership_structure->label()
                    );

                    $investment->update(['ownership_record_id' => $ownershipRecord->id]);
                }

                DB::afterCommit(function () use ($investment) {
                    InvestmentAllottedEvent::dispatch($investment->fresh());
                });
            } elseif ($investment->status === InvestmentStatus::PENDING_PAYMENT) {
                $investment->update([
                    'status'         => InvestmentStatus::ESCROW_HELD,
                    'payment_method' => $payment->method,
                    'reserved_until' => null,
                ]);
            }

            AuditLog::create([
                'actor_id'    => ($payment->reviewed_by_id ?? $payment->user_id ?? $investment->user_id),
                'action'      => 'instalment_payment_settled',
                'entity_type' => Instalment::class,
                'entity_id'   => $instalment->id,
                'old_values'  => ['status' => InstalmentStatus::PENDING->value],
                'new_values'  => [
                    'status'      => $instalment->status->value,
                    'amount_paid' => $instalment->amount_paid,
                    'payment_id'  => $payment->id,
                ],
                'ip_address'  => request()?->ip(),
                'user_agent'  => request()?->userAgent(),
                'created_at'  => now(),
            ]);

            $investor = $investment->user;
            if ($investor !== null) {
                DB::afterCommit(function () use ($investor, $instalment, $property, $paidAmount) {
                    app(SafeNotificationDispatcher::class)->sendUnique($investor, new PlatformAlertNotification(
                        title: 'Instalment Payment Verified',
                        message: sprintf(
                            'Instalment #%d for %s (₦%s) has been verified and posted to your ledger.',
                            $instalment->instalment_number,
                            $property->title,
                            number_format($paidAmount, 2)
                        ),
                        category: 'investment',
                        actionUrl: route('investor.instalments'),
                    ));
                });
            }

            return $instalment->fresh();
        });
    }
}
