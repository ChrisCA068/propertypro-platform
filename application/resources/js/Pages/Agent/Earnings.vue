<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import KpiStat from '@/Components/KpiStat.vue';
import DataTable from '@/Components/DataTable.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({
    downlineCounts: {
        type: Object,
        default: () => ({ gen1: 0, gen2: 0, gen3: 0, total: 0 }),
    },
    commissionConfig: {
        type: Object,
        default: null,
    },
    earningsSummary: {
        type: Array,
        default: () => [],
    },
    commissions: {
        type: Object,
        default: () => ({ data: [], links: [] }),
    },
    networkMembers: {
        type: Object,
        default: () => ({ data: [], links: [] }),
    },
    assignedLeads: {
        type: Object,
        default: () => ({ data: [], links: [] }),
    },
    referralCode: {
        type: String,
        default: '',
    },
});

const activeTab = ref('commissions'); // 'commissions', 'network', 'leads'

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
    { label: 'Property & Asset Ref', class: 'min-w-[220px]' },
    { label: 'Purchaser / Downline', class: 'min-w-[150px]' },
    { label: 'Tier', class: 'min-w-[90px]' },
    { label: 'Rate', class: 'min-w-[80px]' },
    { label: 'Base Amount', align: 'right', class: 'min-w-[120px]' },
    { label: 'Commission', align: 'right', class: 'min-w-[130px]' },
    { label: 'Status', class: 'min-w-[120px]' },
    { label: 'Hold Maturity', class: 'min-w-[120px]' },
    { label: 'Recorded Date', class: 'min-w-[110px]' },
];

const networkColumns = [
    { label: 'Downline Member', class: 'min-w-[180px]' },
    { label: 'Masked Identity', class: 'min-w-[160px]' },
    { label: 'Genealogy Tier', class: 'min-w-[130px]' },
    { label: 'Member Role', class: 'min-w-[110px]' },
    { label: 'Agency / Firm', class: 'min-w-[150px]' },
    { label: 'Account Status', class: 'min-w-[110px]' },
    { label: 'Affiliated Date', class: 'min-w-[110px]' },
];

const leadColumns = [
    { label: 'Prospective Client', class: 'min-w-[180px]' },
    { label: 'Target Property', class: 'min-w-[200px]' },
    { label: 'Client Inquiry', class: 'min-w-[240px]' },
    { label: 'Date', class: 'min-w-[110px]' },
    { label: 'Status', class: 'min-w-[110px]' },
];
</script>

<template>
    <Head title="Affiliate Earnings & Network Genealogy — PropertyPro" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2.5">
                        <Link
                            :href="route('agent.dashboard')"
                            class="text-xs font-semibold text-slate-400 hover:text-slate-600 flex items-center gap-1 transition-colors"
                        >
                            <span>&larr;</span>
                            <span>Agent Console</span>
                        </Link>
                        <span class="text-slate-300">/</span>
                        <h1 class="text-2xl font-black text-slate-900 tracking-tight">Affiliate Earnings & Genealogy</h1>
                    </div>
                    <p class="text-xs text-slate-500 mt-1.5">
                        Multi-generation affiliate compensation ledger, downline tree hierarchy, and administrative lead tracking.
                    </p>
                </div>

                <div class="flex items-center gap-3">
                    <a
                        :href="route('agent.earnings.export')"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-sm transition-all"
                    >
                        <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        Export CSV
                    </a>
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
                <!-- 1. 3-Generation Referral Genealogy Metrics -->
                <div class="space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-bold text-slate-900 tracking-tight">Genealogy Network Distribution</h2>
                            <p class="text-xs text-slate-500">Live investor network hierarchy established through your referral lineage.</p>
                        </div>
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
                            subtext="Active Network Investors"
                            variant="emerald"
                            icon="⭐"
                        />
                    </div>
                </div>

                <!-- 2. NGN Commission Ledger -->
                <div class="space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-bold text-slate-900 tracking-tight">NGN Commission Ledger</h2>
                            <p class="text-xs text-slate-500">Segregated NGN wallet balance verified against double-entry journal entries.</p>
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
                </div>

                <!-- 3. Tabbed Multi-Function Ledger Console -->
                <div class="space-y-4">
                    <!-- Tab Navigation -->
                    <div class="border-b border-slate-200 flex items-center gap-2 sm:gap-6 overflow-x-auto pb-px">
                        <button
                            type="button"
                            @click="activeTab = 'commissions'"
                            :class="[
                                'pb-3 px-1 text-sm font-bold flex items-center gap-2 border-b-2 transition-all whitespace-nowrap',
                                activeTab === 'commissions'
                                    ? 'border-blue-600 text-blue-600'
                                    : 'border-transparent text-slate-500 hover:text-slate-800 hover:border-slate-300'
                            ]"
                        >
                            <span>Commission History & Pipeline</span>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-full text-xs font-mono font-semibold',
                                    activeTab === 'commissions' ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-600'
                                ]"
                            >
                                {{ commissions.total ?? commissions.data?.length ?? 0 }}
                            </span>
                        </button>

                        <button
                            type="button"
                            @click="activeTab = 'network'"
                            :class="[
                                'pb-3 px-1 text-sm font-bold flex items-center gap-2 border-b-2 transition-all whitespace-nowrap',
                                activeTab === 'network'
                                    ? 'border-blue-600 text-blue-600'
                                    : 'border-transparent text-slate-500 hover:text-slate-800 hover:border-slate-300'
                            ]"
                        >
                            <span>3-Generation Referral Network</span>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-full text-xs font-mono font-semibold',
                                    activeTab === 'network' ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-600'
                                ]"
                            >
                                {{ downlineCounts.total }}
                            </span>
                        </button>

                        <button
                            type="button"
                            @click="activeTab = 'leads'"
                            :class="[
                                'pb-3 px-1 text-sm font-bold flex items-center gap-2 border-b-2 transition-all whitespace-nowrap',
                                activeTab === 'leads'
                                    ? 'border-blue-600 text-blue-600'
                                    : 'border-transparent text-slate-500 hover:text-slate-800 hover:border-slate-300'
                            ]"
                        >
                            <span>Assigned Client Leads</span>
                            <span
                                :class="[
                                    'px-2 py-0.5 rounded-full text-xs font-mono font-semibold',
                                    activeTab === 'leads' ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-600'
                                ]"
                            >
                                {{ assignedLeads.total ?? assignedLeads.data?.length ?? 0 }}
                            </span>
                        </button>
                    </div>

                    <!-- TAB 1: Commissions -->
                    <div v-show="activeTab === 'commissions'" class="space-y-4">
                        <FinCard noPadding>
                            <DataTable
                                :columns="commissionColumns"
                                :itemsCount="commissions.data?.length || 0"
                                emptyTitle="No commission allocations recorded"
                                emptyMessage="When investors in your 3-generation network acquire fractional property units, your commissions will appear here."
                                emptyIcon="💰"
                            >
                                <tr
                                    v-for="comm in commissions.data"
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
                                    <td class="px-6 py-4 text-right whitespace-nowrap font-mono text-slate-600">
                                        {{ formatPrice(comm.base_amount, comm.currency) }}
                                    </td>
                                    <td class="px-6 py-4 text-right whitespace-nowrap">
                                        <span class="font-extrabold text-sm text-emerald-600 font-mono">
                                            +{{ formatPrice(comm.commission_amount, comm.currency) }}
                                        </span>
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
                                    <td class="px-6 py-4 whitespace-nowrap text-slate-500 font-medium">
                                        {{ formatDate(comm.created_at) }}
                                    </td>
                                </tr>
                            </DataTable>

                            <!-- Commissions Pagination -->
                            <div
                                v-if="commissions.links && commissions.links.length > 3"
                                class="p-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500"
                            >
                                <div>
                                    Showing {{ commissions.from || 0 }} to {{ commissions.to || 0 }} of {{ commissions.total || 0 }} records
                                </div>
                                <div class="flex items-center gap-1 flex-wrap">
                                    <Component
                                        :is="link.url ? Link : 'span'"
                                        v-for="(link, idx) in commissions.links"
                                        :key="idx"
                                        :href="link.url"
                                        :class="[
                                            'px-3 py-1.5 rounded-lg text-xs font-semibold transition-all',
                                            link.active
                                                ? 'bg-blue-600 text-white shadow-sm'
                                                : link.url
                                                    ? 'text-slate-700 hover:bg-slate-100 border border-slate-200'
                                                    : 'text-slate-300 pointer-events-none'
                                        ]"
                                    ><span v-html="link.label" /></Component>
                                </div>
                            </div>
                        </FinCard>
                    </div>

                    <!-- TAB 2: 3-Generation Referral Network -->
                    <div v-show="activeTab === 'network'" class="space-y-4">
                        <FinCard noPadding>
                            <DataTable
                                :columns="networkColumns"
                                :itemsCount="networkMembers.data?.length || 0"
                                emptyTitle="No downline members in your referral genealogy"
                                emptyMessage="Share your institutional referral invitation link to build your 3-generation affiliate network."
                                emptyIcon="👥"
                            >
                                <tr
                                    v-for="member in networkMembers.data"
                                    :key="member.id"
                                    class="hover:bg-slate-50/70 transition-colors"
                                >
                                    <td class="px-6 py-4">
                                        <div class="font-bold text-slate-900">{{ member.name }}</div>
                                    </td>
                                    <td class="px-6 py-4 font-mono text-slate-600">
                                        {{ member.email_masked }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span
                                            :class="[
                                                'px-2.5 py-1 rounded-full text-[10px] font-bold border',
                                                member.depth === 1
                                                    ? 'bg-blue-50 text-blue-700 border-blue-200'
                                                    : member.depth === 2
                                                        ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                                        : 'bg-purple-50 text-purple-700 border-purple-200'
                                            ]"
                                        >
                                            Generation {{ member.depth }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap font-medium text-slate-700">
                                        {{ member.role }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-slate-500">
                                        {{ member.agency_name || 'Individual' }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span
                                            :class="[
                                                'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold border',
                                                member.account_status === 'active'
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                    : 'bg-slate-100 text-slate-600 border-slate-200'
                                            ]"
                                        >
                                            <span
                                                :class="[
                                                    'h-1.5 w-1.5 rounded-full',
                                                    member.account_status === 'active' ? 'bg-emerald-500' : 'bg-slate-400'
                                                ]"
                                            ></span>
                                            <span class="capitalize">{{ member.account_status }}</span>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-slate-500 font-medium">
                                        {{ formatDate(member.created_at) }}
                                    </td>
                                </tr>
                            </DataTable>

                            <!-- Network Pagination -->
                            <div
                                v-if="networkMembers.links && networkMembers.links.length > 3"
                                class="p-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500"
                            >
                                <div>
                                    Showing {{ networkMembers.from || 0 }} to {{ networkMembers.to || 0 }} of {{ networkMembers.total || 0 }} downline members
                                </div>
                                <div class="flex items-center gap-1 flex-wrap">
                                    <Component
                                        :is="link.url ? Link : 'span'"
                                        v-for="(link, idx) in networkMembers.links"
                                        :key="idx"
                                        :href="link.url"
                                        :class="[
                                            'px-3 py-1.5 rounded-lg text-xs font-semibold transition-all',
                                            link.active
                                                ? 'bg-blue-600 text-white shadow-sm'
                                                : link.url
                                                    ? 'text-slate-700 hover:bg-slate-100 border border-slate-200'
                                                    : 'text-slate-300 pointer-events-none'
                                        ]"
                                    ><span v-html="link.label" /></Component>
                                </div>
                            </div>
                        </FinCard>
                    </div>

                    <!-- TAB 3: Assigned Client Leads -->
                    <div v-show="activeTab === 'leads'" class="space-y-4">
                        <FinCard noPadding>
                            <DataTable
                                :columns="leadColumns"
                                :itemsCount="assignedLeads.data?.length || 0"
                                emptyTitle="No client leads assigned"
                                emptyMessage="Administrative lead assignments for high-net-worth real estate prospects will appear here."
                                emptyIcon="📋"
                            >
                                <tr
                                    v-for="lead in assignedLeads.data"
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
                                    <td class="px-6 py-4 text-slate-600 text-xs">
                                        <p class="line-clamp-2 max-w-md">{{ lead.message || 'No additional notes provided.' }}</p>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-slate-500 font-medium">
                                        {{ formatDate(lead.created_at) }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <StatusBadge :status="lead.status" />
                                    </td>
                                </tr>
                            </DataTable>

                            <!-- Leads Pagination -->
                            <div
                                v-if="assignedLeads.links && assignedLeads.links.length > 3"
                                class="p-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500"
                            >
                                <div>
                                    Showing {{ assignedLeads.from || 0 }} to {{ assignedLeads.to || 0 }} of {{ assignedLeads.total || 0 }} inquiries
                                </div>
                                <div class="flex items-center gap-1 flex-wrap">
                                    <Component
                                        :is="link.url ? Link : 'span'"
                                        v-for="(link, idx) in assignedLeads.links"
                                        :key="idx"
                                        :href="link.url"
                                        :class="[
                                            'px-3 py-1.5 rounded-lg text-xs font-semibold transition-all',
                                            link.active
                                                ? 'bg-blue-600 text-white shadow-sm'
                                                : link.url
                                                    ? 'text-slate-700 hover:bg-slate-100 border border-slate-200'
                                                    : 'text-slate-300 pointer-events-none'
                                        ]"
                                    ><span v-html="link.label" /></Component>
                                </div>
                            </div>
                        </FinCard>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
