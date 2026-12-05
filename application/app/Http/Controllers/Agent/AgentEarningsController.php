<?php

namespace App\Http\Controllers\Agent;

use App\Domains\Commission\Enums\CommissionStatus;
use App\Domains\Commission\Models\Commission;
use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Models\LedgerAccount;
use App\Domains\Property\Models\PropertyEnquiry;
use App\Domains\Referral\Models\ReferralRelationship;
use App\Http\Controllers\Controller;
use App\Support\CsvExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

        // 2. Dynamic Commission Configuration (Zero Hardcoding)
        $activeConfig = CommissionConfiguration::getActive();
        $commissionConfig = $activeConfig ? [
            'generation_1_percent'   => (float) $activeConfig->generation_1_percent,
            'generation_2_percent'   => (float) $activeConfig->generation_2_percent,
            'generation_3_percent'   => (float) $activeConfig->generation_3_percent,
            'max_total_pool_percent' => (float) $activeConfig->max_total_pool_percent,
            'holding_period_days'    => (int) $activeConfig->holding_period_days,
            'version'                => (int) $activeConfig->version,
            'name'                   => $activeConfig->name,
        ] : null;

        // 3. NGN Wallet Balances
        $currencies = Currency::where('is_enabled', true)->where('code', 'NGN')->get();
        $earningsSummary = $currencies->map(function ($curr) use ($user) {
            $account = LedgerAccount::where('account_number', "WALLET-U{$user->id}-{$curr->code}")->first();

            $pendingAmount = (float) Commission::where('beneficiary_id', $user->id)
                ->where('currency', $curr->code)
                ->where('status', CommissionStatus::PENDING_HOLD)
                ->sum('commission_amount');

            $totalEarned = (float) Commission::where('beneficiary_id', $user->id)
                ->where('currency', $curr->code)
                ->where('status', CommissionStatus::CREDITED_TO_LEDGER)
                ->sum('commission_amount');

            return [
                'currency'     => $curr->code,
                'symbol'       => $curr->symbol,
                'withdrawable' => $account ? $account->getBalance() : 0.00,
                'pending_hold' => $pendingAmount,
                'total_earned' => $totalEarned,
            ];
        });

        // 4. Commissions Breakdown
        $commissions = Commission::with(['investment.property', 'investor'])
            ->where('beneficiary_id', $user->id)
            ->latest()
            ->paginate(15, ['*'], 'commissions_page')
            ->withQueryString();

        // 5. 3-Generation Downline Network Members (Strict Tenant Isolation & Masked Privacy)
        $networkMembers = ReferralRelationship::with(['descendant.agentProfile', 'descendant.roles'])
            ->where('ancestor_id', $user->id)
            ->whereIn('depth', [1, 2, 3])
            ->orderBy('depth')
            ->latest('created_at')
            ->paginate(15, ['*'], 'network_page')
            ->withQueryString()
            ->through(function ($rel) {
                $desc = $rel->descendant;
                $maskedEmail = '—';
                if ($desc && $desc->email) {
                    $parts = explode('@', $desc->email);
                    $name = $parts[0];
                    $domain = $parts[1] ?? '';
                    $maskedName = strlen($name) <= 2
                        ? substr($name, 0, 1) . '***'
                        : substr($name, 0, 2) . str_repeat('*', max(1, strlen($name) - 3)) . substr($name, -1);
                    $maskedEmail = $maskedName . '@' . $domain;
                }

                return [
                    'id'             => $rel->id,
                    'depth'          => $rel->depth,
                    'created_at'     => $rel->created_at?->toIso8601String(),
                    'name'           => $desc ? $desc->name : 'Downline Member',
                    'email_masked'   => $maskedEmail,
                    'role'           => $desc && $desc->hasRole('agent') ? 'Agent Partner' : 'Investor',
                    'account_status' => $desc ? ($desc->account_status?->value ?? 'active') : 'inactive',
                    'agency_name'    => $desc?->agentProfile?->agency_name ?? null,
                ];
            });

        // 6. Assigned Client Leads (Strict Tenant Isolation: assigned_agent_id === user->id)
        $assignedLeads = PropertyEnquiry::with('property')
            ->where('assigned_agent_id', $user->id)
            ->latest()
            ->paginate(10, ['*'], 'leads_page')
            ->withQueryString();

        return Inertia::render('Agent/Earnings', [
            'downlineCounts'   => [
                'gen1'  => $gen1Count,
                'gen2'  => $gen2Count,
                'gen3'  => $gen3Count,
                'total' => $gen1Count + $gen2Count + $gen3Count,
            ],
            'commissionConfig' => $commissionConfig,
            'earningsSummary'  => $earningsSummary,
            'commissions'      => $commissions,
            'networkMembers'   => $networkMembers,
            'assignedLeads'    => $assignedLeads,
            'referralCode'     => $user->referral_code,
        ]);
    }

    /**
     * Stream a formula-safe CSV statement of the authenticated agent's commissions.
     */
    public function exportCsv(Request $request, CsvExportService $csvExport): StreamedResponse
    {
        $user = $request->user();
        $query = Commission::with(['investment.property', 'investor'])
            ->where('beneficiary_id', $user->id)
            ->latest('id');

        $filename = 'propertypro-agent-commissions-' . now()->format('Y-m-d') . '.csv';

        return $csvExport->streamQuery(
            $query,
            $filename,
            ['UUID', 'Property', 'Investor', 'Generation', 'Rate (%)', 'Commission Amount', 'Currency', 'Status', 'Credited At', 'Created At'],
            static fn (Commission $comm): array => [
                $comm->uuid,
                $comm->investment?->property?->title ?? '',
                $comm->investor?->name ?? '',
                'Gen ' . (string) $comm->generation_depth,
                number_format((float) $comm->commission_rate_percent, 2, '.', ''),
                number_format((float) $comm->commission_amount, 2, '.', ''),
                $comm->currency,
                $comm->status?->value ?? (string) $comm->status,
                $comm->credited_at?->toDateTimeString() ?? '',
                $comm->created_at?->toDateTimeString() ?? '',
            ]
        );
    }
}
