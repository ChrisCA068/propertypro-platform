<script setup>
import { computed, reactive } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import KpiStat from '@/Components/KpiStat.vue';
import DataTable from '@/Components/DataTable.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { resolveMediaUrl } from '@/Utils/formatters';
import { Head, Link, router } from '@inertiajs/vue3';

const props = defineProps({
    investments: {
        type: Array,
        default: () => [],
    },
    wallets: {
        type: Array,
        default: () => [],
    },
    exitSettlements: {
        type: Array,
        default: () => [],
    },
    transactions: {
        type: Object,
        default: () => ({ data: [], links: [] }),
    },
    txFilters: {
        type: Object,
        default: () => ({ tx_direction: 'all', tx_search: '' }),
    },
});

const txFilterForm = reactive({
    tx_direction: props.txFilters?.tx_direction || 'all',
    tx_search: props.txFilters?.tx_search || '',
});

const applyTxFilters = () => {
    const query = {};
    if (txFilterForm.tx_direction && txFilterForm.tx_direction !== 'all') {
        query.tx_direction = txFilterForm.tx_direction;
    }
    if (txFilterForm.tx_search) {
        query.tx_search = txFilterForm.tx_search;
    }
    router.get(route('investor.portfolio'), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const txTableColumns = [
    { label: 'Date', align: 'left' },
    { label: 'Journal #', align: 'left' },
    { label: 'Account', align: 'left' },
    { label: 'Category', align: 'left' },
    { label: 'Description', align: 'left' },
    { label: 'Direction', align: 'center' },
    { label: 'Amount', align: 'right' },
];

const formatMoney = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: curr || 'NGN',
        maximumFractionDigits: 2,
    }).format(val || 0);
};

const formatDate = (dateStr) => {
    if (!dateStr) return 'Pending Clearance';
    return new Date(dateStr).toLocaleDateString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
};

const totalInvested = computed(() => {
    return props.investments
        .filter(inv => ['allotted', 'active'].includes(inv.status))
        .reduce((sum, inv) => sum + Number(inv.total_amount || 0), 0);
});

const totalUnits = computed(() => {
    return props.investments
        .filter(inv => ['allotted', 'active'].includes(inv.status))
        .reduce((sum, inv) => sum + Number(inv.units_count || 0), 0);
});

const totalExitProceeds = computed(() => {
    return props.exitSettlements.reduce((sum, s) => sum + Number(s.net_proceeds_payable || 0), 0);
});

const tableColumns = [
    { label: 'Property Asset', align: 'left' },
    { label: 'Units Held', align: 'center' },
    { label: 'Unit Price', align: 'right' },
    { label: 'Total Investment', align: 'right' },
    { label: 'Status', align: 'center' },
    { label: 'Allotted Date', align: 'left' },
    { label: 'Actions', align: 'right' },
];

const exitTableColumns = [
    { label: 'Liquidated Property Asset', align: 'left' },
    { label: 'Acquisition Cost', align: 'right' },
    { label: 'Ownership Share', align: 'center' },
    { label: 'Net Proceeds Credited', align: 'right' },
    { label: 'Settlement Date', align: 'right' },
];
</script>

<template>
    <Head title="Investor Portfolio & Holdings" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">My Investment Portfolio</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Track verified property positions, multi-currency ledger balances, and realized capital exits.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <Link
                        :href="route('investor.instalments')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-800 border border-slate-200 text-xs font-bold transition shadow-sm"
                    >
                        Instalment Plans
                    </Link>
                    <Link
                        :href="route('investor.statements.index')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-800 border border-slate-200 text-xs font-bold transition shadow-sm"
                    >
                        Statements
                    </Link>
                    <Link
                        :href="route('investor.ownership.index')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition shadow-sm"
                    >
                        <svg class="h-4 w-4 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        Legal Ownership Register
                    </Link>
                    <Link
                        :href="route('properties.index')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition shadow-sm shadow-blue-500/20"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Explore Marketplace
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- Top Summary KPI Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                    <KpiStat
                        label="Active Invested Capital"
                        :value="totalInvested"
                        currency="₦"
                        subtext="Allotted Assets"
                        :subtextValue="`${investments.length} Positions`"
                        icon="💼"
                        variant="default"
                    />

                    <KpiStat
                        label="Total Units Owned"
                        :value="totalUnits"
                        subtext="Fractional Units"
                        subtextValue="Direct Title Share"
                        icon="🏢"
                        variant="blue"
                    />

                    <KpiStat
                        label="Operating Currency"
                        value="NGN (₦)"
                        subtext="Nigerian Naira"
                        subtextValue="Ledger-Backed"
                        icon="🌐"
                        variant="emerald"
                        actionLabel="Withdraw Desk"
                        :actionHref="route('withdrawals.index')"
                    />

                    <KpiStat
                        label="Realized Exit Proceeds"
                        :value="totalExitProceeds"
                        currency="₦"
                        subtext="Liquidated Positions"
                        :subtextValue="`${exitSettlements.length} Exits`"
                        icon="💰"
                        variant="amber"
                    />
                </div>

                <!-- NGN Wallet Balances Cards -->
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">NGN Wallet Reserve</span>
                        <Link :href="route('withdrawals.index')" class="text-xs font-bold text-blue-600 hover:text-blue-500">
                            Withdraw Funds &rarr;
                        </Link>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div
                            v-for="wallet in wallets"
                            :key="wallet.currency"
                            class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex items-center justify-between hover:border-slate-300 transition"
                        >
                            <div class="space-y-1">
                                <span class="text-xs font-bold text-slate-500 block">{{ wallet.name }}</span>
                                <span class="text-xl font-black text-slate-900 font-mono">
                                    {{ wallet.symbol }} {{ Number(wallet.balance || 0).toLocaleString(undefined, { minimumFractionDigits: 2 }) }}
                                </span>
                                <div class="pt-1">
                                    <Link :href="route('withdrawals.index')" class="text-[11px] font-semibold text-blue-600 hover:text-blue-700">
                                        Request Payout &rarr;
                                    </Link>
                                </div>
                            </div>
                            <span class="text-xs font-mono font-bold px-2.5 py-1 bg-slate-100 text-slate-700 rounded-lg border border-slate-200">
                                {{ wallet.currency }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Active Investments Data Table -->
                <FinCard noPadding>
                    <template #header>
                        <div>
                            <h3 class="font-bold text-base text-slate-900">Property Investments & Holdings</h3>
                            <p class="text-xs text-slate-500 mt-0.5">Your documented fractional units and whole property holdings</p>
                        </div>
                    </template>
                    <template #actions>
                        <Link
                            :href="route('properties.index')"
                            class="text-xs font-bold text-blue-600 hover:text-blue-500"
                        >
                            Add Position &rarr;
                        </Link>
                    </template>

                    <DataTable
                        :columns="tableColumns"
                        :itemsCount="investments.length"
                        emptyTitle="No property investments recorded yet"
                        emptyMessage="Browse cleared real estate assets and purchase fractional units to start building your portfolio."
                        emptyIcon="🏢"
                    >
                        <tr
                            v-for="inv in investments"
                            :key="inv.id"
                            class="hover:bg-slate-50/70 transition"
                        >
                            <!-- Property -->
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="h-12 w-12 rounded-xl bg-slate-100 overflow-hidden shrink-0 border border-slate-200">
                                        <img
                                            v-if="resolveMediaUrl(inv.property?.media?.[0])"
                                            :src="resolveMediaUrl(inv.property.media[0])"
                                            :alt="inv.property.title"
                                            class="h-full w-full object-cover"
                                        />
                                        <div v-else class="h-full w-full flex items-center justify-center text-slate-400">
                                            🏢
                                        </div>
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-2">
                                            <span class="font-bold text-slate-900 text-xs">{{ inv.property?.title || 'Property Asset' }}</span>
                                            <StatusBadge :status="inv.investment_model || 'fractional'" size="sm" />
                                        </div>
                                        <span class="block text-slate-400 text-[11px] mt-0.5">
                                            {{ inv.property?.location_city }}, {{ inv.property?.location_country }}
                                        </span>
                                    </div>
                                </div>
                            </td>

                            <!-- Units Held -->
                            <td class="px-6 py-4 text-center font-mono font-bold text-slate-900">
                                {{ inv.units_count }}
                            </td>

                            <!-- Unit Price -->
                            <td class="px-6 py-4 text-right font-mono text-slate-600">
                                {{ formatMoney(inv.unit_price, inv.currency) }}
                            </td>

                            <!-- Total Investment -->
                            <td class="px-6 py-4 text-right font-mono font-black text-slate-900">
                                {{ formatMoney(inv.total_amount, inv.currency) }}
                            </td>

                            <!-- Status -->
                            <td class="px-6 py-4 text-center">
                                <StatusBadge :status="inv.status" size="sm" />
                            </td>

                            <!-- Allotted Date -->
                            <td class="px-6 py-4 text-slate-500 font-mono text-xs">
                                {{ formatDate(inv.allotted_at || inv.created_at) }}
                            </td>

                            <!-- Actions -->
                            <td class="px-6 py-4 text-right">
                                <Link
                                    v-if="inv.property?.slug"
                                    :href="route('properties.show', inv.property.slug)"
                                    class="text-xs font-bold text-blue-600 hover:text-blue-500"
                                >
                                    Asset Details &rarr;
                                </Link>
                                <span v-else class="text-slate-400 text-xs">—</span>
                            </td>
                        </tr>

                        <template #empty>
                            <div class="py-12 px-6 text-center space-y-3">
                                <div class="h-12 w-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto text-xl">
                                    🏢
                                </div>
                                <h4 class="text-sm font-bold text-slate-800">No property investments recorded yet</h4>
                                <p class="text-xs text-slate-500 max-w-sm mx-auto">
                                    Explore legally cleared real estate assets and purchase fractional units to start earning periodic rental income.
                                </p>
                                <Link
                                    :href="route('properties.index')"
                                    class="inline-flex px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-500 shadow-sm"
                                >
                                    Explore Opportunities
                                </Link>
                            </div>
                        </template>
                    </DataTable>
                </FinCard>

                <!-- Capital Gain Exit Proceeds History -->
                <div v-if="exitSettlements?.length > 0">
                    <FinCard noPadding>
                        <template #header>
                            <div>
                                <h3 class="font-bold text-base text-slate-900">Realized Capital Gain Exit Proceeds</h3>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    Net proceeds realized from liquidated property positions credited to your wallets
                                </p>
                            </div>
                        </template>

                        <DataTable
                            :columns="exitTableColumns"
                            :itemsCount="exitSettlements.length"
                            emptyTitle="No liquidated exits"
                            emptyIcon="💰"
                        >
                            <tr
                                v-for="settle in exitSettlements"
                                :key="settle.id"
                                class="hover:bg-slate-50/70 transition"
                            >
                                <td class="px-6 py-4 font-bold text-slate-900">
                                    {{ settle.property_exit?.property?.title || 'Property Asset' }}
                                </td>
                                <td class="px-6 py-4 text-right font-mono text-slate-600">
                                    {{ formatMoney(settle.acquisition_amount, settle.currency) }}
                                </td>
                                <td class="px-6 py-4 text-center font-mono font-bold text-slate-800">
                                    {{ Number(settle.ownership_percentage || 0).toFixed(4) }}%
                                </td>
                                <td class="px-6 py-4 text-right font-mono font-black text-emerald-600">
                                    +{{ formatMoney(settle.net_proceeds_payable, settle.currency) }}
                                </td>
                                <td class="px-6 py-4 text-right font-mono text-slate-500">
                                    {{ formatDate(settle.settled_at) }}
                                </td>
                            </tr>
                        </DataTable>
                    </FinCard>
                </div>

                <!-- Transaction Explorer (Double-Entry Ledger Postings) -->
                <FinCard noPadding>
                    <template #header>
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 w-full">
                            <div>
                                <h3 class="font-bold text-base text-slate-900">Transaction Explorer</h3>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    Chronological double-entry ledger postings across your wallet and investment capital accounts
                                </p>
                            </div>
                            <form @submit.prevent="applyTxFilters" class="flex flex-wrap items-center gap-2 text-xs">
                                <input
                                    v-model="txFilterForm.tx_search"
                                    type="text"
                                    placeholder="Search journal # or description..."
                                    class="rounded-xl border-slate-300 text-xs focus:border-blue-500 focus:ring-blue-500"
                                />
                                <select
                                    v-model="txFilterForm.tx_direction"
                                    @change="applyTxFilters"
                                    class="rounded-xl border-slate-300 text-xs focus:border-blue-500 focus:ring-blue-500"
                                >
                                    <option value="all">All Entries</option>
                                    <option value="credit">Credits (+)</option>
                                    <option value="debit">Debits (-)</option>
                                </select>
                                <button
                                    type="submit"
                                    class="px-3 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold transition"
                                >
                                    Filter
                                </button>
                                <Link
                                    :href="route('investor.statements.index')"
                                    class="px-3 py-2 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 font-bold transition"
                                >
                                    Full Statement &rarr;
                                </Link>
                            </form>
                        </div>
                    </template>

                    <DataTable
                        :columns="txTableColumns"
                        :itemsCount="transactions?.data?.length || 0"
                        emptyTitle="No matching transactions"
                        emptyMessage="Your verified double-entry ledger postings will appear here."
                    >
                        <tr
                            v-for="tx in transactions.data"
                            :key="tx.id"
                            class="hover:bg-slate-50/70 transition"
                        >
                            <td class="px-6 py-4 whitespace-nowrap text-slate-600">
                                {{ tx.posted_date }}
                            </td>
                            <td class="px-6 py-4 font-mono font-bold text-slate-800 whitespace-nowrap">
                                {{ tx.entry_number }}
                            </td>
                            <td class="px-6 py-4 font-mono text-[11px] text-slate-500 whitespace-nowrap">
                                {{ tx.account_number }}
                            </td>
                            <td class="px-6 py-4 font-semibold text-slate-700 whitespace-nowrap">
                                {{ tx.category }}
                            </td>
                            <td class="px-6 py-4 text-slate-700">
                                {{ tx.description }}
                            </td>
                            <td class="px-6 py-4 text-center">
                                <StatusBadge :status="tx.direction === 'credit' ? 'credited' : 'rejected'" :label="tx.direction.toUpperCase()" size="sm" />
                            </td>
                            <td class="px-6 py-4 text-right font-mono font-extrabold whitespace-nowrap" :class="tx.direction === 'credit' ? 'text-emerald-700' : 'text-rose-700'">
                                {{ tx.direction === 'credit' ? '+' : '-' }}{{ formatMoney(tx.amount, tx.currency) }}
                            </td>
                        </tr>

                        <template v-if="transactions?.links?.length > 3" #footer>
                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <span class="text-slate-500">
                                    Page {{ transactions.current_page }} of {{ transactions.last_page }}
                                </span>
                                <div class="flex flex-wrap gap-1">
                                    <Link
                                        v-for="(link, idx) in transactions.links"
                                        :key="idx"
                                        :href="link.url || '#'"
                                        :class="[
                                            link.active ? 'bg-blue-600 text-white' : 'bg-white text-slate-700 hover:bg-slate-100',
                                            !link.url ? 'opacity-40 pointer-events-none' : '',
                                            'px-2.5 py-1 rounded-lg border border-slate-200 font-semibold transition'
                                        ]"
                                    ><span v-html="link.label" /></Link>
                                </div>
                            </div>
                        </template>
                    </DataTable>
                </FinCard>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
