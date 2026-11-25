<?php

namespace App\Domains\Commission\Actions;

use App\Domains\Commission\Enums\CommissionStatus;
use App\Domains\Commission\Models\Commission;
use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Services\LedgerService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MaturePendingCommissionsAction
{
    public function __construct(
        protected LedgerService $ledgerService
    ) {}

    /**
     * Matures pending commissions whose holding period has elapsed,
     * credits agent wallets in the double-entry ledger, and transitions status.
     *
     * @return Collection<int, Commission>
     */
    public function execute(): Collection
    {
        return DB::transaction(function () {
            $matured = Commission::where('status', CommissionStatus::PENDING_HOLD)
                ->where('hold_until', '<=', now())
                ->lockForUpdate()
                ->get();

            $processed = collect();

            foreach ($matured as $comm) {
                $currency = $comm->currency;
                $amount = (float) $comm->commission_amount;

                // 1. Post to Double-Entry Ledger
                // Debit: Platform Commission Expense Account
                // Credit: Agent Wallet Liability (Agent can now withdraw their earned commission!)
                $platformExpense = $this->ledgerService->getOrCreateSystemAccount(
                    "SYS-COMM-EXPENSE-{$currency}",
                    "Affiliate Referral Commission Expense ({$currency})",
                    AccountType::EXPENSE,
                    $currency
                );

                $agentWallet = $this->ledgerService->getOrCreateUserWallet($comm->beneficiary, $currency);

                $journalEntry = $this->ledgerService->post(
                    $currency,
                    "Affiliate Commission Settlement (Gen {$comm->generation_depth}) for Inv #{$comm->investment_id}",
                    [
                        ['account' => $platformExpense, 'direction' => PostingDirection::DEBIT, 'amount' => $amount],
                        ['account' => $agentWallet, 'direction' => PostingDirection::CREDIT, 'amount' => $amount],
                    ],
                    Commission::class,
                    $comm->id,
                    null
                );

                // 2. Transition commission status
                $comm->update([
                    'status'                  => CommissionStatus::CREDITED_TO_LEDGER,
                    'matured_at'              => now(),
                    'ledger_journal_entry_id' => $journalEntry->id,
                ]);

                $processed->push($comm);
            }

            return $processed;
        });
    }
}
