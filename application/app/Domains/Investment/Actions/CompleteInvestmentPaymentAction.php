<?php

namespace App\Domains\Investment\Actions;

use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Events\InvestmentAllottedEvent;
use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\LegalOwnership\Services\LegalOwnershipService;
use App\Domains\Payment\Models\Payment;
use Illuminate\Support\Facades\DB;

class CompleteInvestmentPaymentAction
{
    public function __construct(
        protected LedgerService $ledgerService,
        protected LegalOwnershipService $legalOwnershipService
    ) {}

    /**
     * Completes an investment payment, records balanced double-entry ledger postings,
     * transitions investment to allotted, and dispatches the post-commit allotment event.
     */
    public function execute(Payment $payment): Investment
    {
        return DB::transaction(function () use ($payment) {
            $investment = Investment::lockForUpdate()->findOrFail($payment->investment_id);

            // Assert property has legal clearance for fractional sale
            $property = $investment->property;
            if (! $property || $property->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
                throw new PropertyLegalClearanceException(
                    "Property [{$property?->title}] is not cleared for fractional sale and cannot receive investment allotment."
                );
            }

            // Idempotency: if already allotted, do not re-allot or double-post to ledger
            if ($investment->status === InvestmentStatus::ALLOTTED) {
                return $investment;
            }

            $currency = $investment->currency;
            $amount = (float) $payment->amount;

            // 1. Post to Double-Entry Ledger
            // Debit: Platform Escrow/Cash Asset
            // Credit: Investor Investment Capital Account (Liability: Platform holds investor's equity)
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
                "Investment Allotment: {$investment->units_count} units of {$investment->property->title} (#{$investment->id})",
                [
                    ['account' => $platformEscrow, 'direction' => PostingDirection::DEBIT, 'amount' => $amount],
                    ['account' => $investorEquity, 'direction' => PostingDirection::CREDIT, 'amount' => $amount],
                ],
                Investment::class,
                $investment->id,
                $payment->user
            );

            // 2. Transition Investment Status
            $investment->update([
                'status'         => InvestmentStatus::ALLOTTED,
                'allotted_at'    => now(),
                'payment_method' => $payment->method,
            ]);

            // 3. Allocate Legal Ownership Interest if property is cleared or fractional
            $property = $investment->property;
            if ($property && $property->legal_clearance_status === LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
                $totalPrice = (float) $property->price_total;
                $ownershipPercentage = $totalPrice > 0 ? round(($amount / $totalPrice) * 100, 6) : 0.000000;

                $ownershipRecord = $this->legalOwnershipService->allocateOwnershipInterest(
                    property: $property,
                    investor: $payment->user,
                    percentage: $ownershipPercentage,
                    unitsCount: $investment->units_count,
                    acquisitionValue: $amount,
                    performedBy: $payment->user,
                    investment: $investment,
                    legalInstrumentType: $property->ownership_structure->label()
                );

                $investment->update(['ownership_record_id' => $ownershipRecord->id]);
            }

            // 4. Dispatch post-commit domain event to trigger commission calculations
            DB::afterCommit(function () use ($investment) {
                InvestmentAllottedEvent::dispatch($investment);
            });

            return $investment;
        });
    }
}
