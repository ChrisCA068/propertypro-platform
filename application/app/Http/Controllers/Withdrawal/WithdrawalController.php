<?php

namespace App\Http\Controllers\Withdrawal;

use App\Domains\Financial\Exceptions\CurrencyMismatchException;
use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Models\LedgerAccount;
use App\Domains\Financial\Models\WithdrawalConfiguration;
use App\Domains\Withdrawal\Actions\RequestWithdrawalAction;
use App\Domains\Withdrawal\Enums\PayoutMethod;
use App\Domains\Withdrawal\Enums\WithdrawalStatus;
use App\Domains\Withdrawal\Exceptions\InsufficientAvailableBalanceException;
use App\Domains\Withdrawal\Exceptions\MinimumWithdrawalThresholdException;
use App\Domains\Withdrawal\Exceptions\MonthlyWithdrawalLimitExceededException;
use App\Domains\Withdrawal\Models\WithdrawalRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WithdrawalController extends Controller
{
    public function __construct(
        protected RequestWithdrawalAction $requestAction
    ) {}

    /**
     * Display user withdrawal portal, balance overview, and request history.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        // 1. Withdrawal History
        $withdrawals = WithdrawalRequest::where('user_id', $user->id)
            ->latest()
            ->paginate(10);

        // 2. NGN Operating Configuration & Balance
        $currencies = Currency::where('is_enabled', true)->where('code', 'NGN')->get();
        $currencyPolicies = $currencies->map(function ($curr) use ($user) {
            $accountNumber = "WALLET-U{$user->id}-{$curr->code}";
            $account = LedgerAccount::where('account_number', $accountNumber)->first();
            $config = WithdrawalConfiguration::getActiveForCurrency($curr->code);

            $currentMonthUsed = (float) WithdrawalRequest::where('user_id', $user->id)
                ->where('currency', $curr->code)
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->whereNotIn('status', [WithdrawalStatus::REJECTED, WithdrawalStatus::CANCELLED])
                ->sum('requested_amount');

            return [
                'currency'             => $curr->code,
                'symbol'               => $curr->symbol,
                'available_balance'    => $account ? $account->getBalance() : 0.00,
                'min_amount'           => $config ? (float) $config->min_withdrawal_amount : 0.00,
                'monthly_limit'        => $config ? (float) $config->monthly_withdrawal_limit : 0.00,
                'monthly_used'         => $currentMonthUsed,
                'monthly_remaining'    => $config ? max(0, (float) $config->monthly_withdrawal_limit - $currentMonthUsed) : 0.00,
                'flat_fee'             => $config ? (float) $config->flat_fee : 0.00,
                'percentage_fee_rate'  => $config ? (float) $config->percentage_fee_rate : 0.00,
            ];
        });

        return Inertia::render('Withdrawals/Index', [
            'withdrawals'      => $withdrawals,
            'currencyPolicies' => $currencyPolicies,
        ]);
    }

    /**
     * Submit a new withdrawal request.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'currency'       => ['required', 'string', 'in:NGN', 'exists:currencies,code'],
            'amount'         => ['required', 'numeric', 'min:0.01'],
            'payout_method'  => ['required', 'string', 'in:bank_wire,paystack_transfer,ach'],
            'payout_details' => ['required', 'array'],
        ]);

        try {
            $this->requestAction->execute(
                $request->user(),
                $validated['currency'],
                (float) $validated['amount'],
                PayoutMethod::from($validated['payout_method']),
                $validated['payout_details']
            );

            return back()->with('success', 'Your withdrawal request has been submitted and balance reserved pending review.');
        } catch (MinimumWithdrawalThresholdException|MonthlyWithdrawalLimitExceededException|InsufficientAvailableBalanceException|CurrencyMismatchException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }
    }
}
