<?php

namespace App\Http\Controllers\Agent;

use App\Domains\Commission\Enums\CommissionStatus;
use App\Domains\Commission\Models\Commission;
use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Models\LedgerAccount;
use App\Domains\Referral\Models\ReferralRelationship;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgentEarningsController extends Controller
{
    /**
     * Display agent affiliate earnings dashboard with 3-generation genealogy metrics and commissions.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        // 1. 3-Generation Downline Counts
        $gen1Count = ReferralRelationship::where('ancestor_id', $user->id)->where('depth', 1)->count();
        $gen2Count = ReferralRelationship::where('ancestor_id', $user->id)->where('depth', 2)->count();
        $gen3Count = ReferralRelationship::where('ancestor_id', $user->id)->where('depth', 3)->count();

        // 2. Commissions Breakdown
        $commissions = Commission::with(['investment.property', 'investor'])
            ->where('beneficiary_id', $user->id)
            ->latest()
            ->paginate(15);

        // 3. Multi-Currency Wallet Balances
        $currencies = Currency::where('is_enabled', true)->get();
        $earningsSummary = $currencies->map(function ($curr) use ($user) {
            $accountNumber = "WALLET-U{$user->id}-{$curr->code}";
            $account = LedgerAccount::where('account_number', $accountNumber)->first();

            $pendingAmount = (float) Commission::where('beneficiary_id', $user->id)
                ->where('currency', $curr->code)
                ->where('status', CommissionStatus::PENDING_HOLD)
                ->sum('commission_amount');

            return [
                'currency'        => $curr->code,
                'symbol'          => $curr->symbol,
                'withdrawable'    => $account ? $account->getBalance() : 0.00,
                'pending_hold'    => $pendingAmount,
            ];
        });

        return Inertia::render('Agent/Earnings', [
            'downlineCounts'  => [
                'gen1' => $gen1Count,
                'gen2' => $gen2Count,
                'gen3' => $gen3Count,
                'total'=> $gen1Count + $gen2Count + $gen3Count,
            ],
            'commissions'     => $commissions,
            'earningsSummary' => $earningsSummary,
        ]);
    }
}
