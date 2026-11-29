<?php

namespace App\Domains\Investment\Actions;

use App\Domains\Investment\Models\Instalment;
use App\Domains\Financial\Services\LedgerService;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class PayInstalmentAction
{
    public function __construct(protected LedgerService $ledgerService)
    {
    }

    /**
     * Process a payment for an instalment.
     *
     * @param Instalment $instalment The instalment to pay
     * @param float $amount The amount to pay (must be >= amount due unless partial payments are allowed)
     * @return Instalment Updated instalment instance
     */
    public function execute(Instalment $instalment, float $amount): Instalment
    {
        return DB::transaction(function () use ($instalment, $amount) {
            // Lock the instalment row for update to prevent concurrent payments
            $instalment = Instalment::lockForUpdate()->findOrFail($instalment->id);

            // Idempotency: if already paid fully, abort
            if ($instalment->status === 'paid') {
                return $instalment;
            }

            // Determine if partial payments are allowed by business rules
            // For now we respect the existing system: only full payments are accepted
            // (the controller validates the amount, but we double‑check here)
            if ($amount < (float) $instalment->amount_due) {
                // Partial not supported – treat as error by throwing
                throw new \InvalidArgumentException('Partial instalment payments are not supported.');
            }

            // Record ledger entry – reuse LedgerService for double‑entry accounting
            $currency = $instalment->investment->currency;
            $investorId = $instalment->investment->user_id;

            // Platform escrow account (similar to investment payment flow)
            $platformEscrow = $this->ledgerService->getOrCreateSystemAccount(
                "SYS-ESCROW-{$currency}",
                "Platform Escrow Holdings ({$currency})",
                \App\Domains\Financial\Enums\AccountType::ASSET,
                $currency
            );

            // Investor equity liability account
            $investorEquity = $this->ledgerService->getOrCreateSystemAccount(
                "INV-CAPITAL-U{$investorId}-{$currency}",
                "Investor Capital (User {$investorId} - {$currency})",
                \App\Domains\Financial\Enums\AccountType::LIABILITY,
                $currency
            );

            $this->ledgerService->post(
                $currency,
                "Instalment Payment: {$instalment->id} ({$instalment->investment->property->title})",
                [
                    ['account' => $platformEscrow, 'direction' => \App\Domains\Financial\Enums\PostingDirection::DEBIT, 'amount' => $amount],
                    ['account' => $investorEquity, 'direction' => \App\Domains\Financial\Enums\PostingDirection::CREDIT, 'amount' => $amount],
                ],
                Instalment::class,
                $instalment->id,
                $instalment->investment->user
            );

            // Update instalment fields
            $instalment->update([
                'amount_paid' => $amount,
                'status' => 'paid',
                'paid_at' => Carbon::now(),
            ]);

            return $instalment;
        });
    }
}
