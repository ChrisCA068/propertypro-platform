<?php

namespace App\Http\Controllers;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Audit\Models\AuditLog;
use App\Domains\Commission\Enums\CommissionStatus;
use App\Domains\Commission\Models\Commission;
use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Models\LedgerAccount;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\Withdrawal\Enums\WithdrawalStatus;
use App\Domains\Withdrawal\Models\WithdrawalRequest;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Models\Instalment;
use App\Domains\Investment\Models\Investment;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyEnquiry;
use App\Domains\Property\Models\PropertyInspection;
use App\Domains\Referral\Models\ReferralRelationship;
use App\Domains\RentalYield\Enums\RentalSettlementStatus;
use App\Domains\RentalYield\Models\PropertyRentalDistribution;
use App\Domains\RentalYield\Models\PropertyRentalSettlement;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Route authenticated user to their role-tailored dashboard.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $activeRole = $request->session()->get('active_role');

        // 0. Hybrid Agent / Investor Explicit Workspace Switch
        if ($activeRole === 'investor' && $user->hasRole('investor')) {
            return $this->investorDashboard($user);
        }
        if ($activeRole === 'agent' && $user->hasRole('agent')) {
            if ($user->agentProfile?->agent_status !== AgentStatus::APPROVED) {
                return redirect()->route('agent.onboarding');
            }

            return $this->agentDashboard($user);
        }

        // 1. Super Admin & Operational Admins
        if ($user->hasRole('super_admin') || $user->hasRole('admin') || $user->hasRole('compliance_officer')) {
            return $this->adminDashboard($user);
        }

        // 2. Real Estate Agent
        if ($user->hasRole('agent')) {
            if ($user->agentProfile?->agent_status !== AgentStatus::APPROVED) {
                return redirect()->route('agent.onboarding');
            }

            return $this->agentDashboard($user);
        }

        // 3. Investor (Default)
        return $this->investorDashboard($user);
    }

    /**
     * Investor Wealth & Portfolio Dashboard.
     */
    protected function investorDashboard(User $user): Response
    {
        // 1. Portfolio Totals
        $portfolioValue = (float) Investment::where('user_id', $user->id)
            ->where('status', InvestmentStatus::ALLOTTED)
            ->sum('total_amount');

        $unitsHeld = (int) Investment::where('user_id', $user->id)
            ->where('status', InvestmentStatus::ALLOTTED)
            ->sum('units_count');

        // 2. NGN Operating Wallet
        $currencies = Currency::where('is_enabled', true)->where('code', 'NGN')->get();
        $wallets = $currencies->map(function ($curr) use ($user) {
            $account = LedgerAccount::where('account_number', "WALLET-U{$user->id}-{$curr->code}")->first();

            return [
                'currency' => $curr->code,
                'symbol'   => $curr->symbol,
                'name'     => $curr->name,
                'balance'  => $account ? $account->getBalance() : 0.00,
            ];
        });

        // 3. Rental Yields & Dividends
        $rentalYieldEarned = (float) PropertyRentalSettlement::where('user_id', $user->id)
            ->where('status', RentalSettlementStatus::CREDITED)
            ->sum('net_dividend_payable');

        $taxWithheld = (float) PropertyRentalSettlement::where('user_id', $user->id)
            ->where('status', RentalSettlementStatus::CREDITED)
            ->sum('withholding_tax');

        $pendingDividends = (float) PropertyRentalSettlement::where('user_id', $user->id)
            ->where('status', RentalSettlementStatus::PENDING)
            ->sum('net_dividend_payable');

        // 4. Active Property Ownership Holdings
        $holdings = PropertyOwnershipRecord::with(['property.media' => fn ($q) => $q->where('is_featured', true)])
            ->where('user_id', $user->id)
            ->where('status', OwnershipStatus::LEGALLY_CONFIRMED)
            ->latest('acquisition_date')
            ->take(6)
            ->get();

        // 5. Recent Dividend Settlements
        $recentSettlements = PropertyRentalSettlement::with('rentalDistribution.property')
            ->where('user_id', $user->id)
            ->latest()
            ->take(5)
            ->get();

        // 6. Recent Site Inspections
        $recentInspections = PropertyInspection::with('property')
            ->where('user_id', $user->id)
            ->latest()
            ->take(3)
            ->get();

        // 7. Recommended Investment Opportunities
        $recommendedProperties = Property::with(['media' => fn ($q) => $q->where('is_featured', true)])
            ->where('status', PropertyStatus::ACTIVE)
            ->where('legal_clearance_status', LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE)
            ->latest('published_at')
            ->take(3)
            ->get();

        return Inertia::render('Investor/Dashboard', [
            'metrics' => [
                'portfolio_value'     => $portfolioValue,
                'units_held'          => $unitsHeld,
                'rental_yield_earned' => $rentalYieldEarned,
                'tax_withheld'        => $taxWithheld,
                'pending_dividends'   => $pendingDividends,
            ],
            'wallets'               => $wallets,
            'holdings'              => $holdings,
            'recentSettlements'     => $recentSettlements,
            'charts'                => [
                'allocation' => [
                    'labels' => $holdings->pluck('property.title')->filter()->values(),
                    'data'   => $holdings->pluck('total_amount')->map(fn ($v) => (float) $v)->values(),
                ],
                'yieldBreakdown' => [
                    'labels' => ['Net Dividends', 'Tax Withheld', 'Pending Dividends'],
                    'data'   => [(float) $rentalYieldEarned, (float) $taxWithheld, (float) $pendingDividends],
                ],
            ],
            'recentInspections'     => $recentInspections,
            'recommendedProperties' => $recommendedProperties,
            'kycStatus'             => $user->kycProfile?->kyc_status?->value ?? 'unsubmitted',
        ]);
    }

    /**
     * Super Admin & Operational Governance Dashboard.
     */
    protected function adminDashboard(User $user): Response
    {
        $totalAum = (float) Property::sum('price_total');
        $propertiesCount = Property::count();
        $activePropertiesCount = Property::where('status', PropertyStatus::ACTIVE)->count();
        $investorsCount = User::role('investor')->count();
        $agentsCount = User::role('agent')->count();

        $totalDividendsDisbursed = (float) PropertyRentalDistribution::where('status', 'distributed')
            ->sum('net_distributable_dividends');

        // Action Queue Counts
        $actionQueue = [
            'pending_payments'        => Payment::where('status', PaymentStatus::PENDING_VERIFICATION)->count(),
            'pending_withdrawals'     => WithdrawalRequest::where('status', WithdrawalStatus::PENDING_REVIEW)->count(),
            'pending_legal_clearance' => Property::where('legal_clearance_status', LegalClearanceStatus::PENDING_DUE_DILIGENCE)->count(),
            'pending_agent_reviews'   => AgentProfile::where('agent_status', AgentStatus::PENDING_REVIEW)->count(),
            'pending_kyc_reviews'     => KycProfile::where('kyc_status', KycStatus::PENDING_REVIEW)->count(),
            'staged_distributions'    => PropertyRentalDistribution::where('status', 'calculated')->count(),
            'pending_inspections'     => PropertyInspection::where('status', InspectionStatus::PENDING)->count(),
            'overdue_instalments'     => Instalment::overdue()->count(),
        ];

        $recentProperties = Property::with(['media' => fn ($q) => $q->where('is_featured', true)])
            ->latest()
            ->take(5)
            ->get();

        $recentAuditLogs = AuditLog::with('user')
            ->latest()
            ->take(8)
            ->get();

        return Inertia::render('Admin/Dashboard', [
            'metrics' => [
                'total_aum'                 => $totalAum,
                'properties_count'          => $propertiesCount,
                'active_properties_count'   => $activePropertiesCount,
                'investors_count'           => $investorsCount,
                'agents_count'              => $agentsCount,
                'total_dividends_disbursed' => $totalDividendsDisbursed,
            ],
            'actionQueue'      => $actionQueue,
            'recentProperties' => $recentProperties,
            'recentAuditLogs'  => $recentAuditLogs,
            'isSuperAdmin'     => $user->hasRole('super_admin'),
            'charts'           => [
                'platformMix' => [
                    'labels' => ['Investors', 'Agents', 'Active Properties'],
                    'data'   => [(int) $investorsCount, (int) $agentsCount, (int) $activePropertiesCount],
                ],
                'actionQueue' => [
                    'labels' => ['KYC Queue', 'Agent Approvals', 'Withdrawals', 'Properties'],
                    'data'   => [
                        (int) ($actionQueue['kyc_pending'] ?? 0),
                        (int) ($actionQueue['agents_pending'] ?? 0),
                        (int) ($actionQueue['withdrawals_pending'] ?? 0),
                        (int) ($actionQueue['properties_pending'] ?? 0),
                    ],
                ],
            ],
        ]);
    }

    /**
     * Agent Partner & Affiliate Dashboard.
     */
    protected function agentDashboard(User $user): Response
    {
        $gen1Count = ReferralRelationship::where('ancestor_id', $user->id)->where('depth', 1)->count();
        $gen2Count = ReferralRelationship::where('ancestor_id', $user->id)->where('depth', 2)->count();
        $gen3Count = ReferralRelationship::where('ancestor_id', $user->id)->where('depth', 3)->count();

        // 1. Dynamic Commission Configuration (Source of Truth - Zero Hardcoding)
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

        // 2. NGN Commission Earnings & Ledger Balance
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

        // 3. Recent Commission Pipeline
        $recentCommissions = Commission::with(['investment.property', 'investor'])
            ->where('beneficiary_id', $user->id)
            ->latest()
            ->take(6)
            ->get();

        // 4. Assigned Client Leads & Regional Inspections (Strict Tenant Isolation)
        $assignedLeadsCount = PropertyEnquiry::where('assigned_agent_id', $user->id)->count();
        $recentLeads = PropertyEnquiry::with('property')
            ->where('assigned_agent_id', $user->id)
            ->latest()
            ->take(5)
            ->get();

        $assignedInspectionsCount = \App\Domains\Property\Models\PropertyInspection::where('assigned_guide_id', $user->id)->count();
        $recentInspections = \App\Domains\Property\Models\PropertyInspection::with(['property:id,uuid,title,slug', 'user:id,name,email'])
            ->where('assigned_guide_id', $user->id)
            ->orderByDesc('inspection_date')
            ->take(5)
            ->get();

        return Inertia::render('Agent/Dashboard', [
            'downlineCounts' => [
                'gen1'  => $gen1Count,
                'gen2'  => $gen2Count,
                'gen3'  => $gen3Count,
                'total' => $gen1Count + $gen2Count + $gen3Count,
            ],
            'earningsSummary'          => $earningsSummary,
            'recentCommissions'        => $recentCommissions,
            'agentProfile'             => $user->agentProfile,
            'referralCode'             => $user->referral_code,
            'charts'                   => [
                'genealogy' => [
                    'labels' => ['Gen 1', 'Gen 2', 'Gen 3'],
                    'data'   => [(int) $gen1Count, (int) $gen2Count, (int) $gen3Count],
                ],
                'commissions' => [
                    'labels' => ['Withdrawable', 'Pending Hold', 'Total Earned'],
                    'data'   => [
                        (float) ($earningsSummary->first()['withdrawable'] ?? 0),
                        (float) ($earningsSummary->first()['pending_hold'] ?? 0),
                        (float) ($earningsSummary->first()['total_earned'] ?? 0),
                    ],
                ],
            ],
            'commissionConfig'         => $commissionConfig,
            'assignedLeadsCount'       => $assignedLeadsCount,
            'recentLeads'              => $recentLeads,
            'assignedInspectionsCount' => $assignedInspectionsCount,
            'recentInspections'        => $recentInspections,
        ]);
    }
}
