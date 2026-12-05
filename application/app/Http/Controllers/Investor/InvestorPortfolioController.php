<?php

namespace App\Http\Controllers\Investor;

use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Models\LedgerAccount;
use App\Domains\Financial\Models\LedgerPosting;
use App\Domains\Financial\Services\InvestorStatementService;
use App\Domains\Investment\Models\Investment;
use App\Domains\Investment\Models\InvestmentExitSettlement;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorPortfolioController extends Controller
{
    public function __construct(
        protected ?InvestorStatementService $statementService = null
    ) {
        $this->statementService ??= new InvestorStatementService();
    }

    /**
     * Display investor portfolio, holdings, multi-currency wallets, and capital gain exits.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        // 1. Investments
        $investments = Investment::with(['property.media' => fn ($q) => $q->where('is_featured', true)])
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        // 2. NGN Wallet Balance
        $currencies = Currency::where('is_enabled', true)->where('code', 'NGN')->get();
        $wallets = $currencies->map(function ($curr) use ($user) {
            $accountNumber = "WALLET-U{$user->id}-{$curr->code}";
            $account = LedgerAccount::where('account_number', $accountNumber)->first();
            return [
                'currency'      => $curr->code,
                'symbol'        => $curr->symbol,
                'name'          => $curr->name,
                'balance'       => $account ? $account->getBalance() : 0.00,
            ];
        });

        // 3. Exit Settlements (Realized Capital Gains)
        $exitSettlements = InvestmentExitSettlement::with('propertyExit.property')
            ->where('user_id', $user->id)
            ->latest('settled_at')
            ->get();

        // 4. Paginated Transaction Explorer (Double-Entry Ledger Postings)
        $txDirection = (string) $request->query('tx_direction', 'all');
        if (! in_array($txDirection, ['all', 'credit', 'debit'], true)) {
            $txDirection = 'all';
        }
        $txSearch = trim((string) $request->query('tx_search', ''));

        $txQuery = $this->statementService->buildPostingsQuery($user);
        if ($txDirection !== 'all') {
            $txQuery->where('ledger_postings.direction', $txDirection);
        }
        if ($txSearch !== '') {
            $txQuery->where(function ($q) use ($txSearch) {
                $q->where('ledger_journal_entries.description', 'like', "%{$txSearch}%")
                    ->orWhere('ledger_journal_entries.entry_number', 'like', "%{$txSearch}%");
            });
        }

        $transactions = $txQuery
            ->paginate(15, ['*'], 'tx_page')
            ->withQueryString()
            ->through(fn (LedgerPosting $posting) => [
                'id'             => $posting->id,
                'posted_date'    => $posting->journalEntry?->posted_at?->format('Y-m-d H:i') ?? '',
                'entry_number'   => $posting->journalEntry?->entry_number ?? '—',
                'account_number' => $posting->account?->account_number ?? '—',
                'category'       => $this->statementService->formatReferenceCategory($posting->journalEntry?->reference_type),
                'description'    => $posting->journalEntry?->description ?? 'Ledger Posting',
                'direction'      => $posting->direction instanceof PostingDirection ? $posting->direction->value : (string) $posting->direction,
                'amount'         => (float) $posting->amount,
                'currency'       => $posting->currency,
            ]);

        return Inertia::render('Investor/Portfolio', [
            'investments'     => $investments,
            'wallets'         => $wallets,
            'exitSettlements' => $exitSettlements,
            'transactions'    => $transactions,
            'txFilters'       => [
                'tx_direction' => $txDirection,
                'tx_search'    => $txSearch,
            ],
        ]);
    }
}
