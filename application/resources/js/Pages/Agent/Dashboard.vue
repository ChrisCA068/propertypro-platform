<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import KpiStat from '@/Components/KpiStat.vue';
import DataTable from '@/Components/DataTable.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import GlassChart from '@/Components/Charts/GlassChart.vue';

const props = defineProps({
    charts: {
        type: Object,
        default: () => ({}),
    },
    downlineCounts: {
        type: Object,
        default: () => ({ gen1: 0, gen2: 0, gen3: 0, total: 0 }),
    },
    earningsSummary: {
        type: Array,
        default: () => [],
    },
    recentCommissions: {
        type: Array,
        default: () => [],
    },
    agentProfile: {
        type: Object,
        default: null,
    },
    referralCode: {
        type: String,
        default: '',
    },
    commissionConfig: {
        type: Object,
        default: null,
    },
    assignedLeadsCount: {
        type: Number,
        default: 0,
    },
    recentLeads: {
        type: Array,
        default: () => [],
    },
    assignedInspectionsCount: {
        type: Number,
        default: 0,
    },
    recentInspections: {
        type: Array,
        default: () => [],
    },
});

const linkCopied = ref(false);
const codeCopied = ref(false);

const fullReferralLink = computed(() => {
    if (!props.referralCode) return '';
    if (typeof window !== 'undefined') {
        return `${window.location.origin}/register?ref=${props.referralCode}`;
    }
    return `/register?ref=${props.referralCode}`;
});

const copyReferralLink = () => {
    if (!fullReferralLink.value) return;
    navigator.clipboard.writeText(fullReferralLink.value).then(() => {
        linkCopied.value = true;
        setTimeout(() => (linkCopied.value = false), 2500);
    });
};

const copyReferralCode = () => {
    if (!props.referralCode) return;
    navigator.clipboard.writeText(props.referralCode).then(() => {
        codeCopied.value = true;
        setTimeout(() => (codeCopied.value = false), 2500);
    });
};

const formatPrice = (val, curr = 'NGN') => {
    const num = Number(val) || 0;
    try {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: curr || 'NGN',
            maximumFractionDigits: 2,
        }).format(num);
    } catch {
        return `${curr} ${num.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    return new Date(dateStr).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
};

// Dynamic commission percentage presentation (Zero Hardcoding)
const gen1RateText = computed(() => {
    if (!props.commissionConfig?.generation_1_percent) return null;
    return `${(Number(props.commissionConfig.generation_1_percent) * 100).toFixed(1)}%`;
});

const gen2RateText = computed(() => {
    if (!props.commissionConfig?.generation_2_percent) return null;
    return `${(Number(props.commissionConfig.generation_2_percent) * 100).toFixed(1)}%`;
});

const gen3RateText = computed(() => {
    if (!props.commissionConfig?.generation_3_percent) return null;
    return `${(Number(props.commissionConfig.generation_3_percent) * 100).toFixed(1)}%`;
});

const holdingDays = computed(() => {
    return props.commissionConfig?.holding_period_days ? Number(props.commissionConfig.holding_period_days) : null;
});

const holdingPeriodLabel = computed(() => {
    return holdingDays.value ? `In ${holdingDays.value}-Day Hold` : 'In Compliance Hold';
});

const commissionColumns = [
    { label: 'Property & Investment', class: 'min-w-[220px]' },
    { label: 'Investor', class: 'min-w-[140px]' },
    { label: 'Tier', class: 'min-w-[90px]' },
    { label: 'Rate', class: 'min-w-[80px]' },
    { label: 'Commission Amount', align: 'right', class: 'min-w-[140px]' },
    { label: 'Status', class: 'min-w-[120px]' },
    { label: 'Hold Maturity', class: 'min-w-[120px]' },
];

const leadColumns = [
    { label: 'Prospective Client', class: 'min-w-[180px]' },
    { label: 'Inquired Property', class: 'min-w-[200px]' },
    { label: 'Date', class: 'min-w-[110px]' },
    { label: 'Status', class: 'min-w-[110px]' },
];
</script>

<template>
    <Head title="Agent Partner Console — PropertyPro" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h1 class="text-2xl font-black text-slate-900 tracking-tight">Agent Partner Console</h1>
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 shadow-sm">
                            <svg class="h-3.5 w-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                            </svg>
                            <span>{{ agentProfile?.agency_name || 'Licensed Agency Partner' }}</span>
                        </span>
                        <span v-if="agentProfile?.license_number" class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-2.5 py-0.5 rounded-lg border border-slate-200">
                            Lic: {{ agentProfile.license_number }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 mt-1.5">
                        Multi-generation affiliate network, commission distribution pipeline, and institutional real estate referrals.
                    </p>
                </div>

                <div class="flex items-center gap-3">
                    <Link
                        :href="route('agent.earnings')"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 text-xs font-bold shadow-sm transition-all"
                    >
                        <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                        Full Earnings Ledger
                    </Link>

                    <Link
                        :href="route('withdrawals.index')"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-sm shadow-emerald-600/20 transition-all"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        Withdrawal Desk
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- 1. Luxury Affiliate Invitation Banner -->
                <div class="bg-gradient-to-br from-brand-950 via-slate-900 to-blue-950 rounded-3xl p-6 sm:p-8 text-white shadow-xl border border-slate-800 relative overflow-hidden">
                    <div class="absolute -right-16 -top-16 w-64 h-64 bg-blue-600/10 rounded-full blur-3xl pointer-events-none"></div>

                    <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                        <div class="space-y-3 max-w-2xl">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-500/20 text-blue-300 border border-blue-400/30">
                                    <span class="h-1.5 w-1.5 rounded-full bg-blue-400 animate-pulse"></span>
                                    Affiliate Invitation Engine
                                </span>
                                <span v-if="commissionConfig?.name" class="text-[10px] text-slate-400">
                                    Tier: {{ commissionConfig.name }} (v{{ commissionConfig.version }})
                                </span>
                            </div>

                            <h2 class="text-xl sm:text-2xl font-black tracking-tight text-white">
                                Your Unique Institutional Referral Link
                            </h2>

                            <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                                <template v-if="gen1RateText && gen2RateText && gen3RateText">
                                    Share your link with prospective property investors. Earn dynamic multi-tier commissions:
                                    <span class="font-bold text-blue-400">{{ gen1RateText }}</span> on Generation 1 direct buyers,
                                    <span class="font-bold text-blue-400">{{ gen2RateText }}</span> on Generation 2 sub-affiliates, and
                                    <span class="font-bold text-blue-400">{{ gen3RateText }}</span> on Generation 3 extended network investments.
                                    <template v-if="holdingDays">
                                        Commissions mature after a {{ holdingDays }}-day compliance holding period.
                                    </template>
                                    <template v-else>
                                        Commissions mature following standard compliance holding terms.
                                    </template>
                                </template>
                                <template v-else>
                                    Share your link with prospective property investors to earn dynamic multi-tier commissions across 3 generations of property investment.
                                </template>
                            </p>
                        </div>

                        <div class="space-y-3 shrink-0 lg:w-96">
                            <div class="bg-slate-950/80 p-2 rounded-2xl border border-slate-800 flex items-center gap-2">
                                <input
                                    type="text"
                                    readonly
                                    :value="fullReferralLink"
                                    class="bg-transparent border-0 text-white font-mono text-xs px-3 focus:ring-0 flex-1 truncate select-all"
                                />
                                <button
                                    type="button"
                                    @click="copyReferralLink"
                                    class="px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-all shadow-sm flex items-center gap-1.5 shrink-0"
                                >
                                    <svg v-if="!linkCopied" class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3" />
                                    </svg>
                                    <svg v-else class="h-3.5 w-3.5 text-emerald-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                    </svg>
                                    <span>{{ linkCopied ? 'Link Copied!' : 'Copy Link' }}</span>
                                </button>
                            </div>

                            <div class="flex items-center justify-between text-[11px] text-slate-400 px-1">
                                <span>Referral Code: <strong class="font-mono text-white">{{ referralCode }}</strong></span>
                                <button
                                    type="button"
                                    @click="copyReferralCode"
                                    class="text-blue-400 hover:text-blue-300 font-semibold underline underline-offset-2"
                                >
                                    {{ codeCopied ? 'Code Copied!' : 'Copy Code Only' }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. 3-Generation Genealogy Network Metrics -->
                <div class="space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-bold text-slate-900 tracking-tight">3-Generation Referral Genealogy</h2>
                            <p class="text-xs text-slate-500">Live investor network hierarchy established through your referral lineage.</p>
                        </div>
                        <Link :href="route('agent.earnings')" class="text-xs font-bold text-blue-600 hover:text-blue-700 flex items-center gap-1">
                            <span>Inspect Downlines</span>
                            <span>&rarr;</span>
                        </Link>
                    </div>

                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
                        <KpiStat
                            label="Direct Referrals (Gen 1)"
                            :value="downlineCounts.gen1"
                            :subtext="gen1RateText ? `${gen1RateText} Commission Split` : 'Direct Referrals'"
                            variant="blue"
                            icon="👥"
                        />
                        <KpiStat
                            label="Sub-Affiliates (Gen 2)"
                            :value="downlineCounts.gen2"
                            :subtext="gen2RateText ? `${gen2RateText} Commission Split` : 'Sub-Affiliates'"
                            variant="default"
                            icon="🔗"
                        />
                        <KpiStat
                            label="Network Tier (Gen 3)"
                            :value="downlineCounts.gen3"
                            :subtext="gen3RateText ? `${gen3RateText} Commission Split` : 'Network Tier'"
                            variant="default"
                            icon="🌐"
                        />
                        <KpiStat
                            label="Total Network Team"
                            :value="downlineCounts.total"
                            subtext="Active Downline Members"
                            variant="emerald"
                            icon="⭐"
                        />
                    </div>
                </div>

                <!-- 3. NGN Commission Balances & Holding Pipeline -->
                <div class="space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-bold text-slate-900 tracking-tight">Commission Balances & Holding Pipeline</h2>
                            <p class="text-xs text-slate-500">Isolated double-entry ledger account in Nigerian Naira (NGN).</p>
                        </div>
                    </div>

                    <div v-if="earningsSummary?.length > 0" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
                        <FinCard
                            v-for="curr in earningsSummary"
                            :key="curr.currency"
                            noPadding
                            class="overflow-hidden"
                        >
                            <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <span class="h-2.5 w-2.5 rounded-full bg-blue-600"></span>
                                    <span class="font-bold text-sm text-slate-900">{{ curr.currency }} Wallet</span>
                                </div>
                                <span class="px-2.5 py-0.5 rounded-lg bg-slate-100 text-slate-700 font-mono text-xs font-bold border border-slate-200">
                                    {{ curr.symbol }}
                                </span>
                            </div>

                            <div class="p-5 space-y-4">
                                <div>
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-1">
                                        Liquid Withdrawable
                                    </span>
                                    <span class="text-2xl font-black text-slate-900 font-mono tracking-tight block">
                                        {{ formatPrice(curr.withdrawable, curr.currency) }}
                                    </span>
                                </div>

                                <div class="space-y-2 pt-3 border-t border-slate-100 text-xs">
                                    <div class="flex items-center justify-between">
                                        <span class="text-slate-500">{{ holdingPeriodLabel }}</span>
                                        <span class="font-bold text-amber-600 font-mono">{{ formatPrice(curr.pending_hold, curr.currency) }}</span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-slate-500">Lifetime Credited</span>
                                        <span class="font-bold text-emerald-600 font-mono">{{ formatPrice(curr.total_earned, curr.currency) }}</span>
                                    </div>
                                </div>

                                <div v-if="Number(curr.withdrawable) > 0" class="pt-2">
                                    <Link
                                        :href="route('withdrawals.index')"
                                        class="w-full py-2 px-3 rounded-xl bg-slate-50 hover:bg-emerald-50 text-slate-700 hover:text-emerald-700 border border-slate-200 hover:border-emerald-200 text-xs font-bold transition-all flex items-center justify-center gap-1.5"
                                    >
                                        <span>Withdraw {{ curr.currency }}</span>
                                        <span>&rarr;</span>
                                    </Link>
                                </div>
                            </div>
                        </FinCard>
                    </div>

                    <div v-else class="p-8 text-center bg-white rounded-2xl border border-slate-200">
                        <p class="text-xs text-slate-500">No active operating currencies enabled.</p>
                    </div>
                </div>

                <!-- 4. Assigned Client Leads Quick Strip -->
                <div class="space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-bold text-slate-900 tracking-tight">Assigned Client Leads</h2>
                            <p class="text-xs text-slate-500">Property inquiries routed to you by platform administrators for client management.</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200">
                            {{ assignedLeadsCount }} Assigned {{ assignedLeadsCount === 1 ? 'Lead' : 'Leads' }}
                        </span>
                    </div>

                    <DataTable
                        :columns="leadColumns"
                        :itemsCount="recentLeads.length"
                        emptyTitle="No client inquiries assigned yet"
                        emptyMessage="Administrative lead assignments for luxury fractional assets will appear here."
                        emptyIcon="📋"
                    >
                        <tr
                            v-for="lead in recentLeads"
                            :key="lead.id"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <td class="px-6 py-4">
                                <div class="font-bold text-slate-900">{{ lead.first_name }} {{ lead.last_name }}</div>
                                <div class="text-[11px] text-slate-500">{{ lead.email }} &bull; {{ lead.phone || 'No phone' }}</div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="font-semibold text-slate-800">{{ lead.property?.title || 'General Influx' }}</div>
                                <div class="text-[10px] text-slate-400 font-mono">{{ lead.property?.location_city || 'Nigeria' }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-slate-500 font-medium">
                                {{ formatDate(lead.created_at) }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <StatusBadge :status="lead.status" />
                            </td>
                        </tr>
                    </DataTable>
                </div>

                <!-- 5. Recent Commission Pipeline Feed -->
                <div class="space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-bold text-slate-900 tracking-tight">Recent Commission Pipeline Activity</h2>
                            <p class="text-xs text-slate-500">Real-time commission allocations earned through downline property investment purchases.</p>
                        </div>
                        <Link :href="route('agent.earnings')" class="text-xs font-bold text-blue-600 hover:text-blue-700 flex items-center gap-1">
                            <span>View All Historical Records</span>
                            <span>&rarr;</span>
                        </Link>
                    </div>

                    <DataTable
                        :columns="commissionColumns"
                        :itemsCount="recentCommissions.length"
                        emptyTitle="No commission events recorded yet"
                        emptyMessage="Share your institutional invitation link to earn multi-tier commissions when investors in your downline complete property purchases."
                        emptyIcon="💰"
                    >
                        <tr
                            v-for="comm in recentCommissions"
                            :key="comm.id"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <td class="px-6 py-4">
                                <div class="font-bold text-slate-900">{{ comm.investment?.property?.title || 'Property Investment' }}</div>
                                <div class="text-[10px] font-mono text-slate-400">Ref: {{ comm.uuid ? comm.uuid.substring(0, 8) + '...' : 'COMM-' + comm.id }}</div>
                            </td>
                            <td class="px-6 py-4">
                                <span class="font-medium text-slate-800">{{ comm.investor?.name || 'Referred Buyer' }}</span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                    Gen {{ comm.generation_depth }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap font-mono text-slate-700 font-semibold">
                                {{ (Number(comm.commission_rate_percent) * 100).toFixed(2) }}%
                            </td>
                            <td class="px-6 py-4 text-right whitespace-nowrap">
                                <span class="font-extrabold text-sm text-emerald-600 font-mono">
                                    +{{ formatPrice(comm.commission_amount, comm.currency) }}
                                </span>
                                <div class="text-[10px] text-slate-400">
                                    Base: {{ formatPrice(comm.base_amount, comm.currency) }}
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <StatusBadge :status="comm.status" />
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-slate-500 font-medium">
                                <template v-if="comm.status === 'credited_to_ledger'">
                                    <span class="text-emerald-700 text-[11px] font-semibold">Matured & Credited</span>
                                </template>
                                <template v-else-if="comm.hold_until">
                                    {{ formatDate(comm.hold_until) }}
                                </template>
                                <template v-else>
                                    —
                                </template>
                            </td>
                        </tr>
                    </DataTable>
                </div>

                <!-- Assigned Regional Site Inspections -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Assigned Site Inspections ({{ assignedInspectionsCount }})</h3>
                            <p class="text-[11px] text-slate-500">Regional property inspections routed to you as guide.</p>
                        </div>
                    </div>
                    <div v-if="!recentInspections || recentInspections.length === 0" class="px-6 py-6 text-xs text-slate-400 text-center">
                        No site inspections currently assigned to you.
                    </div>
                    <div v-else class="divide-y divide-slate-100 text-xs">
                        <div v-for="insp in recentInspections" :key="insp.id" class="px-6 py-3 flex items-center justify-between gap-4">
                            <div>
                                <div class="font-bold text-slate-900">{{ insp.property?.title || 'Property Inspection' }}</div>
                                <div class="text-[11px] text-slate-500">{{ insp.user?.name || 'Investor' }} · {{ insp.inspection_date }} ({{ insp.time_slot }})</div>
                            </div>
                            <StatusBadge :status="insp.status" />
                        </div>
                    </div>
                </div>
                <!-- Agent Performance Analytics -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-6">
                    <GlassChart
                        type="pie"
                        title="3-Generation Referral Network"
                        subtitle="Active downline distribution by tier"
                        :labels="charts?.genealogy?.labels || []"
                        :datasets="[{
                            label: 'Members',
                            data: charts?.genealogy?.data || [],
                            backgroundColor: ['#1d4ed8', '#0284c7', '#10b981'],
                            borderWidth: 0,
                        }]"
                    />
                    <GlassChart
                        type="bar"
                        title="Commission Earnings Breakdown (NGN)"
                        subtitle="Withdrawable, pending hold, and total credited"
                        :labels="charts?.commissions?.labels || []"
                        :datasets="[{
                            label: 'NGN',
                            data: charts?.commissions?.data || [],
                            backgroundColor: ['#10b981', '#f59e0b', '#2563eb'],
                            borderRadius: 8,
                        }]"
                    />
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
