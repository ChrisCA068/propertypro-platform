<?php

namespace App\Domains\Investment\Actions;

use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Investment\Enums\ExitStatus;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Investment;
use App\Domains\Investment\Models\InvestmentExitSettlement;
use App\Domains\Investment\Models\PropertyExit;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProcessCapitalGainsExitAction
{
    public function __construct(
        protected LedgerService $ledgerService
    ) {}

    /**
     * Executes property exit liquidation, calculates gross capital gains, applies deductions,
     * settles net proceeds to investors' multi-currency wallets, and creates balanced ledger entries.
     *
     * @param Property $property
     * @param array{
     *     exit_date: string,
     *     gross_exit_valuation: float,
     *     total_deductions_expenses?: float,
     *     notes?: string|null,
     * } $data
     * @param User $admin
     * @return PropertyExit
     */
    public function execute(Property $property, array $data, User $admin): PropertyExit
    {
        return DB::transaction(function () use ($property, $data, $admin) {
            $lockedProperty = Property::lockForUpdate()->findOrFail($property->id);

            // Fetch all allotted/active investments on this property
            $investments = Investment::where('property_id', $lockedProperty->id)
                ->whereIn('status', [InvestmentStatus::ALLOTTED, InvestmentStatus::ACTIVE])
                ->lockForUpdate()
                ->get();

            $totalAcquisition = (float) $investments->sum('total_amount');
            $grossValuation = (float) $data['gross_exit_valuation'];
            $deductions = (float) ($data['total_deductions_expenses'] ?? 0.00);

            $grossCapitalGain = round($grossValuation - $totalAcquisition, 2);
            $netDistributable = round($grossValuation - $deductions, 2);

            $currency = $lockedProperty->currency;

            // 1. Create Property Exit Record
            $propertyExit = PropertyExit::create([
                'uuid'                       => (string) Str::uuid(),
                'property_id'                => $lockedProperty->id,
                'currency'                   => $currency,
                'exit_date'                  => $data['exit_date'],
                'gross_exit_valuation'       => $grossValuation,
                'total_acquisition_value'    => $totalAcquisition,
                'gross_capital_gain'         => $grossCapitalGain,
                'total_deductions_expenses'  => $deductions,
                'net_distributable_proceeds' => $netDistributable,
                'status'                     => ExitStatus::SETTLED,
                'approved_by_id'             => $admin->id,
                'settled_at'                 => now(),
                'notes'                      => $data['notes'] ?? null,
            ]);

            // 2. Prepare Ledger Clearing Account for Property Liquidation
            $liquidationClearing = $this->ledgerService->getOrCreateSystemAccount(
                "SYS-EXIT-CLEARING-P{$lockedProperty->id}-{$currency}",
                "Property Exit Settlement: {$lockedProperty->title} ({$currency})",
                AccountType::ASSET,
                $currency
            );

            // 3. Calculate and distribute per-investor net proceeds
            foreach ($investments as $inv) {
                $ownershipPercentage = $totalAcquisition > 0
                    ? round((float) $inv->total_amount / $totalAcquisition, 6)
                    : 1.00;

                $grossProceeds = round($grossValuation * $ownershipPercentage, 2);
                $investorDeduction = round($deductions * $ownershipPercentage, 2);
                $netProceeds = round($netDistributable * $ownershipPercentage, 2);

                // Credit user wallet in double-entry ledger:
                // Debit: Platform Liquidation Clearing (Asset decreases)
                // Credit: Investor Wallet (Liability increases: user can now withdraw their net return!)
                $userWallet = $this->ledgerService->getOrCreateUserWallet($inv->user, $currency);

                $journalEntry = $this->ledgerService->post(
                    $currency,
                    "Capital Gain Exit Settlement for {$lockedProperty->title} (Inv #{$inv->id})",
                    [
                        ['account' => $liquidationClearing, 'direction' => PostingDirection::DEBIT, 'amount' => $netProceeds],
                        ['account' => $userWallet, 'direction' => PostingDirection::CREDIT, 'amount' => $netProceeds],
                    ],
                    PropertyExit::class,
                    $propertyExit->id,
                    $admin
                );

                InvestmentExitSettlement::create([
                    'uuid'                    => (string) Str::uuid(),
                    'property_exit_id'        => $propertyExit->id,
                    'investment_id'           => $inv->id,
                    'user_id'                 => $inv->user_id,
                    'currency'                => $currency,
                    'acquisition_amount'      => $inv->total_amount,
                    'ownership_percentage'    => $ownershipPercentage,
                    'gross_proceeds'          => $grossProceeds,
                    'fees_deductions'         => $investorDeduction,
                    'net_proceeds_payable'    => $netProceeds,
                    'ledger_journal_entry_id' => $journalEntry->id,
                    'settled_at'              => now(),
                ]);

                // Transition investment to exited
                $inv->update([
                    'status'  => InvestmentStatus::EXITED,
                    'exit_id' => $propertyExit->id,
                ]);
            }

            // 4. Mark Property Exited
            $lockedProperty->update(['status' => PropertyStatus::EXITED]);

            return $propertyExit;
        });
    }
}
