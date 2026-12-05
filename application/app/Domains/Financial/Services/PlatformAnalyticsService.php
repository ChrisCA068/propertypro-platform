<?php

namespace App\Domains\Financial\Services;

use App\Domains\Commission\Enums\CommissionStatus;
use App\Domains\Commission\Models\Commission;
use App\Domains\Financial\Models\LedgerPosting;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Models\Investment;
use App\Domains\Investment\Services\InstalmentScheduleService;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\Property\Models\Property;
use App\Domains\RentalYield\Models\PropertyRentalDistribution;
use App\Domains\Withdrawal\Enums\WithdrawalStatus;
use App\Domains\Withdrawal\Models\WithdrawalRequest;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class PlatformAnalyticsService
{
    public function __construct(
        protected ?InstalmentScheduleService $instalmentScheduleService = null
    ) {
        $this->instalmentScheduleService ??= new InstalmentScheduleService();
    }

    /**
     * Build comprehensive executive financial and operational analytics for the given date window.
     *
     * @return array<string, mixed>
     */
    public function buildReportData(?string $fromDate = null, ?string $toDate = null): array
    {
        $allottedInvestments = Investment::with('property')
            ->whereIn('status', [InvestmentStatus::ALLOTTED->value, InvestmentStatus::ACTIVE->value, InvestmentStatus::EXITED->value]);

        $this->applyDateRange($allottedInvestments, 'allotted_at', $fromDate, $toDate);
        $allottedCollection = $allottedInvestments->get();

        $escrowInvestments = Investment::where('status', InvestmentStatus::ESCROW_HELD->value);
        $this->applyDateRange($escrowInvestments, 'created_at', $fromDate, $toDate);

        // Instalment analytics
        $instalmentsQuery = Instalment::with('investment.property')->notCancelled();
        $this->applyDateRange($instalmentsQuery, 'due_date', $fromDate, $toDate);
        $instalmentSummary = $this->instalmentScheduleService->summarize($instalmentsQuery->get());

        // Rental distributions
        $distributionsQuery = PropertyRentalDistribution::where('status', 'distributed');
        $this->applyDateRange($distributionsQuery, 'distribution_date', $fromDate, $toDate);
        $distributions = $distributionsQuery->get();

        $grossDividends = round((float) $distributions->sum('gross_rental_income'), 2);
        $whtRemitted = round((float) $distributions->sum('statutory_tax_deducted'), 2);
        $netDividends = round((float) $distributions->sum('net_distributable_dividends'), 2);

        // Commissions
        $commPendingQuery = Commission::where('status', CommissionStatus::PENDING_HOLD->value);
        $this->applyDateRange($commPendingQuery, 'created_at', $fromDate, $toDate);

        $commCreditedQuery = Commission::where('status', CommissionStatus::CREDITED_TO_LEDGER->value);
        $this->applyDateRange($commCreditedQuery, 'credited_at', $fromDate, $toDate);

        // Withdrawals
        $withdrawalsPaidQuery = WithdrawalRequest::where('status', WithdrawalStatus::COMPLETED->value);
        $this->applyDateRange($withdrawalsPaidQuery, 'processed_at', $fromDate, $toDate);

        $withdrawalsPendingQuery = WithdrawalRequest::whereIn('status', [
            WithdrawalStatus::PENDING_REVIEW->value,
            WithdrawalStatus::COMPLIANCE_APPROVED->value,
            WithdrawalStatus::PROCESSING->value,
        ]);

        // Verified payments in window
        $verifiedPaymentsQuery = Payment::where('status', PaymentStatus::VERIFIED->value);
        $this->applyDateRange($verifiedPaymentsQuery, 'created_at', $fromDate, $toDate);
        $verifiedPayments = $verifiedPaymentsQuery->get();

        // Property performance breakdown
        $propertyBreakdown = Property::all()->map(function (Property $property) use ($allottedCollection) {
            $propInvestments = $allottedCollection->where('property_id', $property->id);
            $capitalRaised = round((float) $propInvestments->sum('total_amount'), 2);
            $unitsSold = (int) $propInvestments->sum('units_count');

            return [
                'uuid'            => $property->uuid,
                'title'           => $property->title,
                'status'          => $property->status?->value ?? (string) $property->status,
                'total_units'     => (int) ($property->total_units ?? 0),
                'available_units' => (int) ($property->available_units ?? 0),
                'units_sold'      => $unitsSold,
                'capital_raised'  => $capitalRaised,
                'currency'        => $property->currency,
            ];
        })->sortByDesc('capital_raised')->values();

        // Monthly collections & distributions trend (DB-agnostic grouping)
        $monthlyTrend = $this->buildMonthlyTrend($allottedCollection, $verifiedPayments, $distributions);

        return [
            'kpis' => [
                'allotted_capital'     => round((float) $allottedCollection->sum('total_amount'), 2),
                'allotted_count'       => $allottedCollection->count(),
                'escrow_capital'       => round((float) $escrowInvestments->sum('total_amount'), 2),
                'verified_collections' => round((float) $verifiedPayments->sum('amount'), 2),
                'instalment_collected' => $instalmentSummary['total_paid'],
                'instalment_overdue'   => $instalmentSummary['overdue_amount'],
                'instalment_overdue_count' => $instalmentSummary['overdue_count'],
                'gross_dividends'      => $grossDividends,
                'wht_remitted'         => $whtRemitted,
                'net_dividends'        => $netDividends,
                'commissions_pending'  => round((float) $commPendingQuery->sum('commission_amount'), 2),
                'commissions_credited' => round((float) $commCreditedQuery->sum('commission_amount'), 2),
                'withdrawals_paid'     => round((float) $withdrawalsPaidQuery->sum('net_payout_amount'), 2),
                'withdrawals_pending'  => round((float) $withdrawalsPendingQuery->sum('requested_amount'), 2),
            ],
            'propertyBreakdown' => $propertyBreakdown,
            'monthlyTrend'      => $monthlyTrend,
        ];
    }

    public function buildExportQuery(string $dataset, ?string $fromDate = null, ?string $toDate = null): Builder
    {
        return match ($dataset) {
            'investments' => $this->applyDateRange(
                Investment::with(['user', 'property'])->latest('id'),
                'created_at',
                $fromDate,
                $toDate
            ),
            'instalments' => $this->applyDateRange(
                Instalment::with(['investment.user', 'investment.property'])->notCancelled()->orderBy('due_date'),
                'due_date',
                $fromDate,
                $toDate
            ),
            'commissions' => $this->applyDateRange(
                Commission::with(['beneficiary', 'investor', 'investment.property'])->latest('id'),
                'created_at',
                $fromDate,
                $toDate
            ),
            'withdrawals' => $this->applyDateRange(
                WithdrawalRequest::with(['user'])->latest('id'),
                'created_at',
                $fromDate,
                $toDate
            ),
            'ledger' => $this->applyDateRange(
                LedgerPosting::with(['journalEntry', 'account'])
                    ->join('ledger_journal_entries', 'ledger_postings.journal_entry_id', '=', 'ledger_journal_entries.id')
                    ->select('ledger_postings.*')
                    ->orderByDesc('ledger_journal_entries.posted_at')
                    ->orderByDesc('ledger_postings.id'),
                'ledger_journal_entries.posted_at',
                $fromDate,
                $toDate
            ),
            default => throw new \InvalidArgumentException("Unsupported export dataset [{$dataset}]."),
        };
    }

    protected function applyDateRange(Builder $query, string $column, ?string $fromDate, ?string $toDate): Builder
    {
        if ($fromDate !== null && $fromDate !== '') {
            $query->whereDate($column, '>=', $fromDate);
        }
        if ($toDate !== null && $toDate !== '') {
            $query->whereDate($column, '<=', $toDate);
        }

        return $query;
    }

    protected function buildMonthlyTrend($allottedInvestments, $verifiedPayments, $distributions): array
    {
        $buckets = [];

        $ensureBucket = function (string $ym) use (&$buckets): void {
            if (! isset($buckets[$ym])) {
                $buckets[$ym] = [
                    'month'              => $ym,
                    'month_label'        => Carbon::createFromFormat('Y-m', $ym)->format('M Y'),
                    'allotted_capital'   => 0.0,
                    'verified_payments'  => 0.0,
                    'dividends_net'      => 0.0,
                ];
            }
        };

        foreach ($allottedInvestments as $inv) {
            $dt = $inv->allotted_at ?? $inv->created_at;
            if (! $dt) continue;
            $ym = $dt->format('Y-m');
            $ensureBucket($ym);
            $buckets[$ym]['allotted_capital'] = round($buckets[$ym]['allotted_capital'] + (float) $inv->total_amount, 2);
        }

        foreach ($verifiedPayments as $pay) {
            $dt = $pay->created_at;
            if (! $dt) continue;
            $ym = $dt->format('Y-m');
            $ensureBucket($ym);
            $buckets[$ym]['verified_payments'] = round($buckets[$ym]['verified_payments'] + (float) $pay->amount, 2);
        }

        foreach ($distributions as $dist) {
            $dt = $dist->distribution_date ?? $dist->created_at;
            if (! $dt) continue;
            $ym = $dt->format('Y-m');
            $ensureBucket($ym);
            $buckets[$ym]['dividends_net'] = round($buckets[$ym]['dividends_net'] + (float) $dist->net_distributable_dividends, 2);
        }

        krsort($buckets);

        return array_values($buckets);
    }
}
