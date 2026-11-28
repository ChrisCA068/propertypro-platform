<?php

namespace App\Domains\Investment\Actions;

use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Investment\Enums\ExitStatus;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Exceptions\UnperfectedOwnershipExitException;
use App\Domains\Investment\Models\Investment;
use App\Domains\Investment\Models\InvestmentExitSettlement;
use App\Domains\Investment\Models\PropertyExit;
use App\Domains\Investment\Models\PropertyExitExpenseLine;
use App\Domains\Investment\Models\PropertyExitTaxLine;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\LegalOwnership\Enums\OwnershipTransactionType;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\LegalOwnership\Models\PropertyOwnershipTransaction;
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
     * Executes property exit liquidation, calculates gross capital gains, applies itemized percentage
     * expenses and taxes, allocates net proceeds using the Legal Ownership Register, and credits investor wallets.
     *
     * @param Property $property
     * @param array{
     *     exit_date: string,
     *     gross_exit_valuation?: float,
     *     current_valuation?: float,
     *     total_deductions_expenses?: float,
     *     expense_lines?: array<int, array{category_name: string, percentage_rate: float, amount?: float}>,
     *     tax_lines?: array<int, array{tax_name: string, tax_rate_percent?: float, taxable_base_amount?: float, tax_amount: float}>,
     *     tax_rule_reference?: string|null,
     *     notes?: string|null,
     * } $data
     * @param User $admin
     * @return PropertyExit
     */
    public function execute(Property $property, array $data, User $admin): PropertyExit
    {
        return DB::transaction(function () use ($property, $data, $admin) {
            $lockedProperty = Property::lockForUpdate()->findOrFail($property->id);

            // 1. Determine Valuation and Acquisition Cost
            $exitValuation = (float) ($data['current_valuation'] ?? $data['gross_exit_valuation'] ?? 0.00);

            // Check if there are unperfected/pending ownership allocations
            $unconfirmedCount = PropertyOwnershipRecord::where('property_id', $lockedProperty->id)
                ->whereIn('status', [
                    OwnershipStatus::PROPOSED->value,
                    OwnershipStatus::PENDING_DOCUMENTATION->value,
                ])
                ->count();

            if ($unconfirmedCount > 0) {
                throw new UnperfectedOwnershipExitException(
                    "Cannot execute exit liquidation for Property [{$lockedProperty->title}]: {$unconfirmedCount} unperfected or pending ownership allocation(s) exist. All ownership interests must be legally confirmed before liquidation."
                );
            }

            // Fetch only legally confirmed ownership records
            $ownershipRecords = PropertyOwnershipRecord::where('property_id', $lockedProperty->id)
                ->where('status', OwnershipStatus::LEGALLY_CONFIRMED->value)
                ->lockForUpdate()
                ->get();

            // Fetch all allotted/active investments on this property
            $investments = Investment::where('property_id', $lockedProperty->id)
                ->whereIn('status', [InvestmentStatus::ALLOTTED, InvestmentStatus::ACTIVE])
                ->lockForUpdate()
                ->get();

            $totalAcquisition = (float) $investments->sum('total_amount');
            if ($totalAcquisition === 0.00 && $ownershipRecords->isNotEmpty()) {
                $totalAcquisition = (float) $ownershipRecords->sum('acquisition_value');
            }

            // Gross Capital Gain or Loss: G = V_exit - C_acq
            $grossGainOrLoss = round($exitValuation - $totalAcquisition, 2);

            // 2. Process Itemized Percentage-Based Exit Expenses: E_total = Sum(r_i * V_exit)
            $totalExpenses = 0.00;
            $expenseLinesData = $data['expense_lines'] ?? [];

            if (empty($expenseLinesData) && isset($data['total_deductions_expenses'])) {
                // Backward-compatible single deduction line
                $deductionAmount = (float) $data['total_deductions_expenses'];
                $rate = $exitValuation > 0 ? round($deductionAmount / $exitValuation, 4) : 0.0000;
                $expenseLinesData[] = [
                    'category_name'   => 'General Exit & Closing Costs',
                    'percentage_rate' => $rate,
                    'amount'          => $deductionAmount,
                ];
                $totalExpenses = $deductionAmount;
            } else {
                foreach ($expenseLinesData as &$line) {
                    $amount = isset($line['amount'])
                        ? (float) $line['amount']
                        : round($exitValuation * (float) $line['percentage_rate'], 2);
                    $line['amount'] = $amount;
                    $totalExpenses += $amount;
                }
                unset($line);
            }
            $totalExpenses = round($totalExpenses, 2);

            // 3. Process Itemized Taxes: T_total = Sum(Taxes)
            $totalTaxes = 0.00;
            $taxLinesData = $data['tax_lines'] ?? [];
            foreach ($taxLinesData as &$tLine) {
                $taxAmount = (float) $tLine['tax_amount'];
                $totalTaxes += $taxAmount;
            }
            unset($tLine);
            $totalTaxes = round($totalTaxes, 2);

            // 4. Net Distributable Proceeds: P_net = V_exit - E_total - T_total
            $netDistributableProceeds = round($exitValuation - $totalExpenses - $totalTaxes, 2);

            $currency = $lockedProperty->currency;

            // 5. Create Master Property Exit Record
            $propertyExit = PropertyExit::create([
                'uuid'                       => (string) Str::uuid(),
                'property_id'                => $lockedProperty->id,
                'currency'                   => $currency,
                'exit_date'                  => $data['exit_date'],
                'current_valuation'          => $exitValuation,
                'total_acquisition_cost'     => $totalAcquisition,
                'gross_gain_or_loss'         => $grossGainOrLoss,
                'total_exit_expenses'        => $totalExpenses,
                'total_taxes'                => $totalTaxes,
                'gross_exit_valuation'       => $exitValuation,
                'total_acquisition_value'    => $totalAcquisition,
                'gross_capital_gain'         => $grossGainOrLoss,
                'total_deductions_expenses'  => round($totalExpenses + $totalTaxes, 2),
                'net_distributable_proceeds' => $netDistributableProceeds,
                'tax_rule_reference'         => $data['tax_rule_reference'] ?? null,
                'status'                     => ExitStatus::SETTLED,
                'approved_by_id'             => $admin->id,
                'settled_at'                 => now(),
                'notes'                      => $data['notes'] ?? null,
            ]);

            // Save Expense Lines
            foreach ($expenseLinesData as $eLine) {
                PropertyExitExpenseLine::create([
                    'uuid'             => (string) Str::uuid(),
                    'property_exit_id' => $propertyExit->id,
                    'category_name'    => $eLine['category_name'],
                    'percentage_rate'  => $eLine['percentage_rate'],
                    'amount'           => $eLine['amount'],
                ]);
            }

            // Save Tax Lines
            foreach ($taxLinesData as $tLine) {
                PropertyExitTaxLine::create([
                    'uuid'                => (string) Str::uuid(),
                    'property_exit_id'    => $propertyExit->id,
                    'tax_name'            => $tLine['tax_name'],
                    'tax_rate_percent'    => $tLine['tax_rate_percent'] ?? null,
                    'taxable_base_amount' => $tLine['taxable_base_amount'] ?? $exitValuation,
                    'tax_amount'          => $tLine['tax_amount'],
                ]);
            }

            // 6. Prepare Ledger Clearing Account
            $liquidationClearing = $this->ledgerService->getOrCreateSystemAccount(
                "SYS-EXIT-CLEARING-P{$lockedProperty->id}-{$currency}",
                "Property Exit Settlement: {$lockedProperty->title} ({$currency})",
                AccountType::ASSET,
                $currency
            );

            // 7. Settle Proceeds to Investors based on Ownership Register or Allotted Investments
            if ($ownershipRecords->isNotEmpty()) {
                $recordSettlements = [];
                $sumNetProceeds = 0.00;
                foreach ($ownershipRecords as $record) {
                    $share = (float) $record->ownership_percentage / 100.0;
                    $netProceeds = max(0.00, round($netDistributableProceeds * $share, 2));
                    $sumNetProceeds = round($sumNetProceeds + $netProceeds, 2);
                    $recordSettlements[] = [
                        'record'             => $record,
                        'allocatedValuation' => round($exitValuation * $share, 2),
                        'allocatedGainLoss'  => round($grossGainOrLoss * $share, 2),
                        'allocatedExpenses'  => round($totalExpenses * $share, 2),
                        'allocatedTaxes'     => round($totalTaxes * $share, 2),
                        'netProceeds'        => $netProceeds,
                    ];
                }

                // Reconcile fractional rounding remainder onto the first positive settlement when net pool > 0
                if ($netDistributableProceeds > 0.00 && count($recordSettlements) > 0) {
                    $delta = round($netDistributableProceeds - $sumNetProceeds, 2);
                    if (abs($delta) > 0 && abs($delta) <= 0.05) {
                        $recordSettlements[0]['netProceeds'] = max(0.00, round($recordSettlements[0]['netProceeds'] + $delta, 2));
                    }
                }

                foreach ($recordSettlements as $item) {
                    $record = $item['record'];
                    $allocatedValuation = $item['allocatedValuation'];
                    $allocatedGainLoss  = $item['allocatedGainLoss'];
                    $allocatedExpenses  = $item['allocatedExpenses'];
                    $allocatedTaxes     = $item['allocatedTaxes'];
                    $netProceeds        = $item['netProceeds'];

                    $journalEntry = null;
                    if ($netProceeds > 0.00) {
                        $userWallet = $this->ledgerService->getOrCreateUserWallet($record->investor, $currency);

                        $journalEntry = $this->ledgerService->post(
                            $currency,
                            "Legal Exit Settlement for {$lockedProperty->title} (Cert: {$record->certificate_number})",
                            [
                                ['account' => $liquidationClearing, 'direction' => PostingDirection::DEBIT, 'amount' => $netProceeds],
                                ['account' => $userWallet, 'direction' => PostingDirection::CREDIT, 'amount' => $netProceeds],
                            ],
                            PropertyExit::class,
                            $propertyExit->id,
                            $admin
                        );
                    }

                    $acqAmount       = (float) $record->acquisition_value;
                    $returnOfCapital = min($netProceeds, $acqAmount);
                    $netGainOrLoss   = round($netProceeds - $acqAmount, 2);

                    InvestmentExitSettlement::create([
                        'uuid'                      => (string) Str::uuid(),
                        'property_exit_id'          => $propertyExit->id,
                        'ownership_record_id'       => $record->id,
                        'investment_id'             => $record->investment_id,
                        'user_id'                   => $record->user_id,
                        'currency'                  => $currency,
                        'certificate_number'        => $record->certificate_number,
                        'acquisition_amount'        => $acqAmount,
                        'return_of_capital'         => $returnOfCapital,
                        'ownership_percentage'      => $record->ownership_percentage,
                        'gross_proceeds'            => $allocatedValuation,
                        'allocated_gross_valuation' => $allocatedValuation,
                        'allocated_gain_or_loss'    => $allocatedGainLoss,
                        'investor_net_gain_or_loss' => $netGainOrLoss,
                        'allocated_expenses'        => $allocatedExpenses,
                        'allocated_taxes'           => $allocatedTaxes,
                        'fees_deductions'           => round($allocatedExpenses + $allocatedTaxes, 2),
                        'net_proceeds_payable'      => $netProceeds,
                        'ledger_journal_entry_id'   => $journalEntry?->id,
                        'settled_at'                => now(),
                    ]);

                    // Transition ownership record to TERMINATED (preserving historical title record)
                    $record->update([
                        'status'        => OwnershipStatus::TERMINATED,
                        'terminated_at' => now(),
                    ]);

                    // Log exit transaction
                    PropertyOwnershipTransaction::create([
                        'uuid'                     => (string) Str::uuid(),
                        'property_id'              => $lockedProperty->id,
                        'from_ownership_record_id' => $record->id,
                        'from_user_id'             => $record->user_id,
                        'transaction_type'         => OwnershipTransactionType::EXIT_LIQUIDATION,
                        'ownership_percentage'     => $record->ownership_percentage,
                        'units_count'              => $record->units_count,
                        'consideration_amount'     => $netProceeds,
                        'currency'                 => $currency,
                        'effective_date'           => now()->toDateString(),
                        'performed_by_id'          => $admin->id,
                        'audit_notes'              => "Exit liquidation payout of {$netProceeds} {$currency} for Certificate {$record->certificate_number}.",
                    ]);

                    if ($record->investment) {
                        $record->investment->update([
                            'status'  => InvestmentStatus::EXITED,
                            'exit_id' => $propertyExit->id,
                        ]);
                    }
                }
            } else {
                // Fallback for direct investment orders
                $invSettlements = [];
                $sumNetProceeds = 0.00;
                foreach ($investments as $inv) {
                    $ownershipPercentage = $totalAcquisition > 0
                        ? round((float) $inv->total_amount / $totalAcquisition, 6)
                        : 1.00;

                    $netProceeds = max(0.00, round($netDistributableProceeds * $ownershipPercentage, 2));
                    $sumNetProceeds = round($sumNetProceeds + $netProceeds, 2);
                    $invSettlements[] = [
                        'inv'                => $inv,
                        'ownershipPercentage'=> $ownershipPercentage,
                        'grossProceeds'      => round($exitValuation * $ownershipPercentage, 2),
                        'allocatedGainLoss'  => round($grossGainOrLoss * $ownershipPercentage, 2),
                        'allocatedExpenses'  => round($totalExpenses * $ownershipPercentage, 2),
                        'allocatedTaxes'     => round($totalTaxes * $ownershipPercentage, 2),
                        'netProceeds'        => $netProceeds,
                    ];
                }

                if ($netDistributableProceeds > 0.00 && count($invSettlements) > 0) {
                    $delta = round($netDistributableProceeds - $sumNetProceeds, 2);
                    if (abs($delta) > 0 && abs($delta) <= 0.05) {
                        $invSettlements[0]['netProceeds'] = max(0.00, round($invSettlements[0]['netProceeds'] + $delta, 2));
                    }
                }

                foreach ($invSettlements as $item) {
                    $inv = $item['inv'];
                    $ownershipPercentage = $item['ownershipPercentage'];
                    $grossProceeds     = $item['grossProceeds'];
                    $allocatedGainLoss = $item['allocatedGainLoss'];
                    $allocatedExpenses = $item['allocatedExpenses'];
                    $allocatedTaxes    = $item['allocatedTaxes'];
                    $netProceeds       = $item['netProceeds'];

                    $journalEntry = null;
                    if ($netProceeds > 0.00) {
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
                    }

                    $acqAmount       = (float) $inv->total_amount;
                    $returnOfCapital = min($netProceeds, $acqAmount);
                    $netGainOrLoss   = round($netProceeds - $acqAmount, 2);

                    InvestmentExitSettlement::create([
                        'uuid'                      => (string) Str::uuid(),
                        'property_exit_id'          => $propertyExit->id,
                        'investment_id'             => $inv->id,
                        'user_id'                   => $inv->user_id,
                        'currency'                  => $currency,
                        'acquisition_amount'        => $acqAmount,
                        'return_of_capital'         => $returnOfCapital,
                        'ownership_percentage'      => round($ownershipPercentage * 100, 6),
                        'gross_proceeds'            => $grossProceeds,
                        'allocated_gross_valuation' => $grossProceeds,
                        'allocated_gain_or_loss'    => $allocatedGainLoss,
                        'investor_net_gain_or_loss' => $netGainOrLoss,
                        'allocated_expenses'        => $allocatedExpenses,
                        'allocated_taxes'           => $allocatedTaxes,
                        'fees_deductions'           => round($allocatedExpenses + $allocatedTaxes, 2),
                        'net_proceeds_payable'      => $netProceeds,
                        'ledger_journal_entry_id'   => $journalEntry?->id,
                        'settled_at'                => now(),
                    ]);

                    $inv->update([
                        'status'  => InvestmentStatus::EXITED,
                        'exit_id' => $propertyExit->id,
                    ]);
                }
            }

            // 8. Mark Property Exited
            $lockedProperty->update(['status' => PropertyStatus::EXITED]);

            return $propertyExit->fresh(['settlements', 'expenseLines', 'taxLines']);
        });
    }
}
