<?php

namespace App\Http\Controllers\Investor;

use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Models\LedgerAccount;
use App\Domains\Investment\Models\Investment;
use App\Domains\Investment\Models\InvestmentExitSettlement;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorPortfolioController extends Controller
{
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

        return Inertia::render('Investor/Portfolio', [
            'investments'     => $investments,
            'wallets'         => $wallets,
            'exitSettlements' => $exitSettlements,
        ]);
    }
}
