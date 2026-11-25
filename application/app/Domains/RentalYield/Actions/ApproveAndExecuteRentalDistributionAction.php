<?php

namespace App\Domains\RentalYield\Actions;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Property\Models\Property;
use App\Domains\RentalYield\Enums\RentalDistributionStatus;
use App\Domains\RentalYield\Enums\RentalSettlementStatus;
use App\Domains\RentalYield\Exceptions\InvalidRentalDistributionException;
use App\Domains\RentalYield\Models\PropertyRentalDistribution;
use App\Domains\RentalYield\Models\PropertyRentalSettlement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ApproveAndExecuteRentalDistributionAction
{
    public function __construct(
        protected LedgerService $ledgerService
    ) {}

    /**
     * Approves and executes dividend disbursement to all fractional titleholders,
     * posting balanced double-entry ledger transactions to investor wallets and tax clearing accounts.
     *
     * @param PropertyRentalDistribution $distribution
     * @param User $approver
     * @return PropertyRentalDistribution
     * @throws InvalidRentalDistributionException
     */
    public function execute(PropertyRentalDistribution $distribution, User $approver): PropertyRentalDistribution
    {
        return DB::transaction(function () use ($distribution, $approver) {
            $lockedDistribution = PropertyRentalDistribution::where('id', $distribution->id)
                ->lockForUpdate()
                ->firstOrFail();

            // 1. Idempotency Check
            if ($lockedDistribution->status === RentalDistributionStatus::DISTRIBUTED) {
                return $lockedDistribution;
            }

            if (! $lockedDistribution->status->canExecute()) {
                throw new InvalidRentalDistributionException(
                    "Rental distribution is in status '{$lockedDistribution->status->value}' and cannot be executed."
                );
            }

            $property = Property::where('id', $lockedDistribution->property_id)->lockForUpdate()->firstOrFail();

            $settlements = PropertyRentalSettlement::where('rental_distribution_id', $lockedDistribution->id)
                ->lockForUpdate()
                ->get();

            if ($settlements->isEmpty()) {
                throw new InvalidRentalDistributionException('No settlements found for this rental distribution.');
            }

            $currency = $lockedDistribution->currency;

            // 2. Setup Double-Entry Ledger Accounts
            // Asset: Property Rental Clearing / Escrow Account
            $rentalEscrowAccount = $this->ledgerService->getOrCreateSystemAccount(
                "SYS-RENTAL-ESCROW-{$currency}",
                "Property Rental Escrow Clearing ({$currency})",
                AccountType::ASSET,
                $currency
            );

            // Liability: Statutory Withholding Tax Clearing Account (Due to Tax Authority)
            $taxClearingAccount = $this->ledgerService->getOrCreateSystemAccount(
                "SYS-TAX-WHT-CLEARING-{$currency}",
                "Statutory WHT Clearing Payable ({$currency})",
                AccountType::LIABILITY,
                $currency
            );

            $totalGross = (float) $settlements->sum('gross_dividend');
            $totalTax = (float) $settlements->sum('withholding_tax');
            $totalNet = (float) $settlements->sum('net_dividend_payable');

            $postings = [];

            // A. Debit: Platform Rental Escrow (Reduces platform cash reserve for this payout)
            $postings[] = [
                'account'   => $rentalEscrowAccount,
                'direction' => PostingDirection::DEBIT,
                'amount'    => $totalGross,
            ];

            // B. Credit: Each Investor's Wallet / Equity Account (Net Dividends Payable)
            foreach ($settlements as $settlement) {
                $investorAccount = $this->ledgerService->getOrCreateSystemAccount(
                    "INV-WALLET-U{$settlement->user_id}-{$currency}",
                    "Investor Wallet (User #{$settlement->user_id} - {$currency})",
                    AccountType::LIABILITY,
                    $currency
                );

                $postings[] = [
                    'account'   => $investorAccount,
                    'direction' => PostingDirection::CREDIT,
                    'amount'    => (float) $settlement->net_dividend_payable,
                ];
            }

            // C. Credit: Tax Authority Withholding Tax Clearing
            if ($totalTax > 0) {
                $postings[] = [
                    'account'   => $taxClearingAccount,
                    'direction' => PostingDirection::CREDIT,
                    'amount'    => $totalTax,
                ];
            }

            // 3. Post to Balanced Multi-Currency Double-Entry Ledger
            $periodString = "{$lockedDistribution->period_start_date->toDateString()} to {$lockedDistribution->period_end_date->toDateString()}";
            $journalEntry = $this->ledgerService->post(
                $currency,
                "Rental Dividend Payout: {$property->title} ({$periodString}) [#{$lockedDistribution->id}]",
                $postings,
                PropertyRentalDistribution::class,
                $lockedDistribution->id,
                $approver
            );

            // 4. Update Settlements to Credited
            PropertyRentalSettlement::where('rental_distribution_id', $lockedDistribution->id)->update([
                'status'      => RentalSettlementStatus::CREDITED,
                'credited_at' => now(),
            ]);

            // 5. Update Distribution to Distributed
            $lockedDistribution->update([
                'status'                  => RentalDistributionStatus::DISTRIBUTED,
                'approved_by_id'          => $approver->id,
                'approved_at'             => now(),
                'ledger_journal_entry_id' => $journalEntry->id,
            ]);

            // 6. Record Immutable Audit Log
            AuditLog::create([
                'actor_id'    => $approver->id,
                'action'      => 'rental_distribution.executed',
                'entity_type' => PropertyRentalDistribution::class,
                'entity_id'   => $lockedDistribution->id,
                'old_values'  => ['status' => RentalDistributionStatus::CALCULATED->value],
                'new_values'  => [
                    'status'                  => RentalDistributionStatus::DISTRIBUTED->value,
                    'approved_by_id'          => $approver->id,
                    'ledger_journal_entry_id' => $journalEntry->id,
                    'total_gross'             => $totalGross,
                    'total_tax'               => $totalTax,
                    'total_net_disbursed'     => $totalNet,
                    'investors_credited'      => $settlements->count(),
                ],
                'ip_address'  => request()?->ip(),
                'user_agent'  => request()?->userAgent(),
                'created_at'  => now(),
            ]);

            return $lockedDistribution->fresh(['settlements.user', 'settlements.ownershipRecord', 'property', 'approvedBy']);
        });
    }
}
