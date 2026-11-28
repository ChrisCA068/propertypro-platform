<?php

namespace App\Domains\RentalYield\Actions;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\Property\Models\Property;
use App\Domains\RentalYield\Enums\RentalDistributionStatus;
use App\Domains\RentalYield\Enums\RentalSettlementStatus;
use App\Domains\RentalYield\Exceptions\InvalidRentalDistributionException;
use App\Domains\RentalYield\Models\PropertyRentalDistribution;
use App\Domains\RentalYield\Models\PropertyRentalSettlement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CalculateRentalDistributionAction
{
    /**
     * Calculates net rental income and stages fractional dividend settlements
     * for all legally confirmed titleholders of a property.
     *
     * @param Property $property
     * @param array<string, mixed> $data
     * @param User $creator
     * @return PropertyRentalDistribution
     * @throws PropertyLegalClearanceException
     * @throws InvalidRentalDistributionException
     */
    public function execute(Property $property, array $data, User $creator): PropertyRentalDistribution
    {
        return DB::transaction(function () use ($property, $data, $creator) {
            $lockedProperty = Property::where('id', $property->id)->lockForUpdate()->firstOrFail();

            // 1. Assert Legal Clearance
            if ($lockedProperty->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
                throw new PropertyLegalClearanceException(
                    "Property [{$lockedProperty->title}] is not cleared for fractional sale and cannot distribute rental dividends."
                );
            }

            // 2. Parse and Validate Dates
            $startDate = Carbon::parse($data['period_start_date'])->toDateString();
            $endDate = Carbon::parse($data['period_end_date'])->toDateString();
            $distributionDate = isset($data['distribution_date'])
                ? Carbon::parse($data['distribution_date'])->toDateString()
                : now()->toDateString();

            if ($startDate > $endDate) {
                throw new InvalidRentalDistributionException('Period start date cannot be after period end date.');
            }

            // 3. Prevent duplicate active distribution run for the same period
            $existing = PropertyRentalDistribution::where('property_id', $lockedProperty->id)
                ->whereDate('period_start_date', $startDate)
                ->whereDate('period_end_date', $endDate)
                ->whereIn('status', [
                    RentalDistributionStatus::CALCULATED->value,
                    RentalDistributionStatus::APPROVED->value,
                    RentalDistributionStatus::DISTRIBUTED->value,
                ])
                ->exists();

            if ($existing) {
                throw new InvalidRentalDistributionException(
                    "A rental distribution has already been staged or executed for property [{$lockedProperty->title}] covering {$startDate} to {$endDate}."
                );
            }

            // 4. Financial Metrics Validation
            $grossRevenue = round((float) $data['gross_rental_revenue'], 2);
            $expenses = isset($data['operating_expenses']) ? round((float) $data['operating_expenses'], 2) : 0.00;
            $managementFees = isset($data['management_fees']) ? round((float) $data['management_fees'], 2) : 0.00;
            $taxRate = isset($data['statutory_tax_rate']) ? (float) $data['statutory_tax_rate'] : 0.1000; // 10% default WHT

            if ($grossRevenue <= 0) {
                throw new InvalidRentalDistributionException('Gross rental revenue must be greater than zero.');
            }

            $noi = round($grossRevenue - $expenses - $managementFees, 2);

            if ($noi <= 0) {
                throw new InvalidRentalDistributionException(
                    "Net Operating Income (NOI) is non-positive ({$noi}). Operating expenses and fees exceed gross rental revenue."
                );
            }

            // 5. Query and Lock Legally Confirmed Ownership Records
            $ownershipRecords = PropertyOwnershipRecord::where('property_id', $lockedProperty->id)
                ->where('status', OwnershipStatus::LEGALLY_CONFIRMED)
                ->where('ownership_percentage', '>', 0)
                ->lockForUpdate()
                ->get();

            if ($ownershipRecords->isEmpty()) {
                throw new InvalidRentalDistributionException(
                    "Property [{$lockedProperty->title}] has no legally confirmed fractional titleholders eligible for dividend distribution."
                );
            }

            $totalOwnershipPercent = round((float) $ownershipRecords->sum('ownership_percentage'), 6);

            // 6. Create Staged Rental Distribution
            $distribution = PropertyRentalDistribution::create([
                'uuid'                        => (string) Str::uuid(),
                'property_id'                 => $lockedProperty->id,
                'period_start_date'           => $startDate,
                'period_end_date'             => $endDate,
                'distribution_date'           => $distributionDate,
                'currency'                    => $lockedProperty->currency,
                'gross_rental_revenue'        => $grossRevenue,
                'operating_expenses'          => $expenses,
                'management_fees'             => $managementFees,
                'net_operating_income'        => $noi,
                'statutory_tax_rate'          => $taxRate,
                'total_tax_withheld'          => 0.00, // Calculated below
                'net_distributable_dividends' => 0.00, // Calculated below
                'status'                      => RentalDistributionStatus::CALCULATED,
                'notes'                       => $data['notes'] ?? null,
            ]);

            // 7. Calculate Per-Investor Settlements
            $totalGrossDistributed = 0.00;
            $totalTaxWithheld = 0.00;
            $totalNetPayable = 0.00;

            $stagedSettlements = [];

            foreach ($ownershipRecords as $record) {
                $percent = (float) $record->ownership_percentage;
                // Gross Dividend = NOI * (Percentage / 100)
                $grossDividend = round(($noi * $percent) / 100, 2);
                $wht = round($grossDividend * $taxRate, 2);
                $netDividend = round($grossDividend - $wht, 2);

                $totalGrossDistributed = round($totalGrossDistributed + $grossDividend, 2);
                $totalTaxWithheld = round($totalTaxWithheld + $wht, 2);
                $totalNetPayable = round($totalNetPayable + $netDividend, 2);

                $stagedSettlements[] = [
                    'uuid'                   => (string) Str::uuid(),
                    'rental_distribution_id' => $distribution->id,
                    'ownership_record_id'    => $record->id,
                    'user_id'                => $record->user_id,
                    'ownership_percentage'   => $percent,
                    'gross_dividend'         => $grossDividend,
                    'withholding_tax'        => $wht,
                    'net_dividend_payable'   => $netDividend,
                    'status'                 => RentalSettlementStatus::PENDING->value,
                    'created_at'             => now(),
                    'updated_at'             => now(),
                ];
            }

            // Invariant adjustment: reconcile any 1-kobo roundoff discrepancy on 100% allocated pools
            $expectedAllocableNoi = round(($noi * $totalOwnershipPercent) / 100, 2);
            $discrepancy = round($expectedAllocableNoi - $totalGrossDistributed, 2);

            if (abs($discrepancy) > 0 && abs($discrepancy) <= 0.05 && count($stagedSettlements) > 0) {
                // Adjust onto the first settlement and keep gross - wht === net invariant exact
                $oldGross = $stagedSettlements[0]['gross_dividend'];
                $oldWht = $stagedSettlements[0]['withholding_tax'];
                $oldNet = $stagedSettlements[0]['net_dividend_payable'];

                $newGross = round($oldGross + $discrepancy, 2);
                $newWht = round(($newGross * $whtRate) / 100, 2);
                $newNet = round($newGross - $newWht, 2);

                $stagedSettlements[0]['gross_dividend'] = $newGross;
                $stagedSettlements[0]['withholding_tax'] = $newWht;
                $stagedSettlements[0]['net_dividend_payable'] = $newNet;

                $totalGrossDistributed = round($totalGrossDistributed + ($newGross - $oldGross), 2);
                $totalTaxWithheld = round($totalTaxWithheld + ($newWht - $oldWht), 2);
                $totalNetPayable = round($totalNetPayable + ($newNet - $oldNet), 2);
            }

            // Insert settlements
            PropertyRentalSettlement::insert($stagedSettlements);

            // Update distribution totals
            $distribution->update([
                'total_tax_withheld'          => $totalTaxWithheld,
                'net_distributable_dividends' => $totalNetPayable,
            ]);

            // 8. Log Audit Record
            AuditLog::create([
                'actor_id'    => $creator->id,
                'action'      => 'rental_distribution.calculated',
                'entity_type' => PropertyRentalDistribution::class,
                'entity_id'   => $distribution->id,
                'old_values'  => null,
                'new_values'  => [
                    'property_id'          => $lockedProperty->id,
                    'period'               => "{$startDate} to {$endDate}",
                    'gross_rental_revenue' => $grossRevenue,
                    'net_operating_income' => $noi,
                    'total_gross'          => $totalGrossDistributed,
                    'total_tax_withheld'   => $totalTaxWithheld,
                    'total_net_payable'    => $totalNetPayable,
                    'titleholders_count'   => count($stagedSettlements),
                ],
                'ip_address'  => request()?->ip(),
                'user_agent'  => request()?->userAgent(),
                'created_at'  => now(),
            ]);

            return $distribution->fresh(['settlements.user', 'settlements.ownershipRecord', 'property']);
        });
    }
}
