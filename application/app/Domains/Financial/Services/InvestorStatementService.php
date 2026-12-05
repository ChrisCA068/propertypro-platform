<?php

namespace App\Domains\Financial\Services;

use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Models\LedgerAccount;
use App\Domains\Financial\Models\LedgerPosting;
use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Models\Investment;
use App\Domains\Investment\Models\InvestmentExitSettlement;
use App\Domains\RentalYield\Models\PropertyRentalSettlement;
use App\Domains\Withdrawal\Models\WithdrawalRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class InvestorStatementService
{
    /**
     * Resolve all ledger account IDs owned by or dedicated to the investor.
     *
     * @return Collection<int, LedgerAccount>
     */
    public function getInvestorAccounts(User $user, string $scope = 'all'): Collection
    {
        $walletNumber = "WALLET-U{$user->id}-NGN";
        $capitalNumber = "INV-CAPITAL-U{$user->id}-NGN";

        $query = LedgerAccount::query()->where(function (Builder $q) use ($user, $walletNumber, $capitalNumber, $scope) {
            if ($scope === 'wallet') {
                $q->where('account_number', $walletNumber);
            } elseif ($scope === 'capital') {
                $q->where('account_number', $capitalNumber);
            } else {
                $q->where('user_id', $user->id)
                    ->orWhereIn('account_number', [$walletNumber, $capitalNumber]);
            }
        });

        return $query->orderBy('account_number')->get();
    }

    /**
     * Build the base LedgerPosting query for statement display and CSV streaming.
     */
    public function buildPostingsQuery(
        User $user,
        ?string $fromDate = null,
        ?string $toDate = null,
        string $scope = 'all'
    ): Builder {
        $accountIds = $this->getInvestorAccounts($user, $scope)->pluck('id')->all();

        $query = LedgerPosting::query()
            ->with(['journalEntry', 'account'])
            ->join('ledger_journal_entries', 'ledger_postings.journal_entry_id', '=', 'ledger_journal_entries.id')
            ->select('ledger_postings.*')
            ->whereIn('ledger_postings.ledger_account_id', empty($accountIds) ? [-1] : $accountIds);

        if ($fromDate !== null && $fromDate !== '') {
            $query->whereDate('ledger_journal_entries.posted_at', '>=', $fromDate);
        }

        if ($toDate !== null && $toDate !== '') {
            $query->whereDate('ledger_journal_entries.posted_at', '<=', $toDate);
        }

        return $query
            ->orderBy('ledger_journal_entries.posted_at')
            ->orderBy('ledger_postings.id');
    }

    /**
     * Generate structured statement lines and opening/credits/debits/closing summary.
     *
     * @return array<string, mixed>
     */
    public function buildStatementData(
        User $user,
        ?string $fromDate = null,
        ?string $toDate = null,
        string $scope = 'all'
    ): array {
        $accounts = $this->getInvestorAccounts($user, $scope);
        $accountIds = $accounts->pluck('id')->all();

        $openingBalance = 0.0;
        if ($fromDate !== null && $fromDate !== '' && ! empty($accountIds)) {
            $priorPostings = LedgerPosting::query()
                ->join('ledger_journal_entries', 'ledger_postings.journal_entry_id', '=', 'ledger_journal_entries.id')
                ->whereIn('ledger_postings.ledger_account_id', $accountIds)
                ->whereDate('ledger_journal_entries.posted_at', '<', $fromDate)
                ->get(['ledger_postings.direction', 'ledger_postings.amount']);

            $openingBalance = $this->netLiabilityDelta($priorPostings);
        }

        $postings = $this->buildPostingsQuery($user, $fromDate, $toDate, $scope)->get();

        $running = $openingBalance;
        $totalCredits = 0.0;
        $totalDebits = 0.0;

        $entries = $postings->map(function (LedgerPosting $posting) use (&$running, &$totalCredits, &$totalDebits) {
            $amount = round((float) $posting->amount, 2);
            $isCredit = $posting->direction === PostingDirection::CREDIT;

            if ($isCredit) {
                $totalCredits = round($totalCredits + $amount, 2);
                $running = round($running + $amount, 2);
            } else {
                $totalDebits = round($totalDebits + $amount, 2);
                $running = round($running - $amount, 2);
            }

            $journal = $posting->journalEntry;
            $account = $posting->account;

            return [
                'id'              => $posting->id,
                'posted_at'       => $journal?->posted_at?->toIso8601String(),
                'posted_date'     => $journal?->posted_at?->format('Y-m-d H:i') ?? '',
                'entry_number'    => $journal?->entry_number ?? '—',
                'account_number'  => $account?->account_number ?? '—',
                'account_name'    => $account?->name ?? '—',
                'category'        => $this->formatReferenceCategory($journal?->reference_type),
                'description'     => $journal?->description ?? 'Ledger Posting',
                'direction'       => $posting->direction->value,
                'credit_amount'   => $isCredit ? $amount : 0.0,
                'debit_amount'    => ! $isCredit ? $amount : 0.0,
                'running_balance' => $running,
                'currency'        => $posting->currency,
            ];
        })->values();

        return [
            'accounts' => $accounts->map(fn (LedgerAccount $acc) => [
                'account_number' => $acc->account_number,
                'name'           => $acc->name,
                'currency'       => $acc->currency,
                'balance'        => $acc->getBalance(),
            ])->values(),
            'entries' => $entries,
            'summary' => [
                'opening_balance' => $openingBalance,
                'total_credits'   => $totalCredits,
                'total_debits'    => $totalDebits,
                'closing_balance' => $running,
                'entry_count'     => $entries->count(),
            ],
        ];
    }

    public function formatReferenceCategory(?string $referenceType): string
    {
        return match ($referenceType) {
            Investment::class               => 'Investment Allotment',
            Instalment::class               => 'Instalment Settlement',
            PropertyRentalSettlement::class => 'Rental Dividend',
            WithdrawalRequest::class        => 'Withdrawal Payout',
            InvestmentExitSettlement::class => 'Capital Exit Settlement',
            User::class                     => 'Wallet Deposit',
            default                         => 'Account Entry',
        };
    }

    protected function netLiabilityDelta(Collection $postings): float
    {
        $credits = 0.0;
        $debits = 0.0;

        foreach ($postings as $posting) {
            $dir = $posting->direction instanceof PostingDirection
                ? $posting->direction
                : PostingDirection::tryFrom((string) $posting->direction);

            if ($dir === PostingDirection::CREDIT) {
                $credits += (float) $posting->amount;
            } else {
                $debits += (float) $posting->amount;
            }
        }

        return round($credits - $debits, 2);
    }
}
