<?php

namespace App\Domains\Investment\Actions;

use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Events\InvestmentAllottedEvent;
use App\Domains\Investment\Models\Investment;
use App\Domains\Payment\Models\Payment;
use Illuminate\Support\Facades\DB;

class CompleteInvestmentPaymentAction
{
    public function __construct(
        protected LedgerService $ledgerService
    ) {}

    /**
     * Completes an investment payment, records balanced double-entry ledger postings,
     * transitions investment to allotted, and dispatches the post-commit allotment event.
     */
    public function execute(Payment $payment): Investment
    {
        return DB::transaction(function () use ($payment) {
            $investment = Investment::lockForUpdate()->findOrFail($payment->investment_id);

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

            // 3. Dispatch post-commit domain event to trigger commission calculations
            DB::afterCommit(function () use ($investment) {
                InvestmentAllottedEvent::dispatch($investment);
            });

            return $investment;
        });
    }
}
