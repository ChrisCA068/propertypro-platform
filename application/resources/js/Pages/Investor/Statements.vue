<script setup>
import { computed, reactive } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import KpiStat from '@/Components/KpiStat.vue';
import { Head, Link, router } from '@inertiajs/vue3';

const props = defineProps({
    accounts: {
        type: Array,
        default: () => [],
    },
    entries: {
        type: Array,
        default: () => [],
    },
    summary: {
        type: Object,
        default: () => ({
            opening_balance: 0,
            total_credits: 0,
            total_debits: 0,
            closing_balance: 0,
            entry_count: 0,
        }),
    },
    filters: {
        type: Object,
        default: () => ({
            from_date: '',
            to_date: '',
            account_scope: 'all',
        }),
    },
});

const filterForm = reactive({
    from_date: props.filters?.from_date || '',
    to_date: props.filters?.to_date || '',
    account_scope: props.filters?.account_scope || 'all',
});

const activeQuery = computed(() => {
    const query = {};
    if (filterForm.from_date) query.from_date = filterForm.from_date;
    if (filterForm.to_date) query.to_date = filterForm.to_date;
    if (filterForm.account_scope && filterForm.account_scope !== 'all') {
        query.account_scope = filterForm.account_scope;
    }
    return query;
});

const applyFilters = () => {
    router.get(route('investor.statements.index'), activeQuery.value, {
        preserveState: true,
        replace: true,
    });
};

const resetFilters = () => {
    filterForm.from_date = '';
    filterForm.to_date = '';
    filterForm.account_scope = 'all';
    router.get(route('investor.statements.index'), {}, {
        preserveState: true,
        replace: true,
    });
};

const exportUrl = computed(() => route('investor.statements.export', activeQuery.value));
const printUrl = computed(() => route('investor.statements.print', activeQuery.value));

const formatMoney = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: curr || 'NGN',
        maximumFractionDigits: 2,
    }).format(Number(val || 0));
};

const columns = [
    { label: 'Date', align: 'left' },
    { label: 'Journal #', align: 'left' },
    { label: 'Account', align: 'left' },
    { label: 'Category', align: 'left' },
    { label: 'Description', align: 'left' },
    { label: 'Credit (+)', align: 'right' },
    { label: 'Debit (-)', align: 'right' },
    { label: 'Running Balance', align: 'right' },
];
</script>

<template>
    <Head title="Investor Account Statements & Ledger Exports" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Account Statements &amp; Exports</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Generate date-filtered double-entry ledger statements, CSV exports, and print-ready PDF reports.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <a
                        :href="exportUrl"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition shadow-sm"
                    >
                        Download CSV
                    </a>
                    <a
                        :href="printUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition shadow-sm shadow-blue-500/20"
                    >
                        Print / Save PDF
                    </a>
                    <Link
                        :href="route('investor.portfolio')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 text-xs font-bold transition"
                    >
                        Portfolio
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- 4 KPI Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                    <KpiStat
                        label="Opening Balance"
                        :value="Number(summary.opening_balance || 0)"
                        currency="₦"
                        variant="default"
                    />
                    <KpiStat
                        label="Total Credits"
                        :value="Number(summary.total_credits || 0)"
                        currency="₦"
                        variant="emerald"
                    />
                    <KpiStat
                        label="Total Debits"
                        :value="Number(summary.total_debits || 0)"
                        currency="₦"
                        variant="rose"
                    />
                    <KpiStat
                        label="Closing Balance"
                        :value="Number(summary.closing_balance || 0)"
                        currency="₦"
                        :subtext="`${summary.entry_count || 0} postings`"
                        variant="blue"
                    />
                </div>

                <!-- Statement Period & Scope Filter -->
                <form
                    @submit.prevent="applyFilters"
                    class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm grid grid-cols-1 sm:grid-cols-4 gap-4 items-end text-xs"
                >
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">From Date</label>
                        <input
                            v-model="filterForm.from_date"
                            type="date"
                            class="w-full rounded-xl border-slate-300 text-xs focus:border-blue-500 focus:ring-blue-500"
                        />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">To Date</label>
                        <input
                            v-model="filterForm.to_date"
                            type="date"
                            class="w-full rounded-xl border-slate-300 text-xs focus:border-blue-500 focus:ring-blue-500"
                        />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Account Scope</label>
                        <select
                            v-model="filterForm.account_scope"
                            class="w-full rounded-xl border-slate-300 text-xs focus:border-blue-500 focus:ring-blue-500"
                        >
                            <option value="all">All Investor Accounts</option>
                            <option value="wallet">Operating Wallet (NGN)</option>
                            <option value="capital">Investment Capital</option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            type="submit"
                            class="flex-1 py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold transition"
                        >
                            Apply Filters
                        </button>
                        <button
                            type="button"
                            @click="resetFilters"
                            class="py-2.5 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition"
                        >
                            Reset
                        </button>
                    </div>
                </form>

                <!-- Ledger Statement Table -->
                <DataTable
                    :columns="columns"
                    :itemsCount="entries.length"
                    emptyTitle="No statement postings found"
                    emptyMessage="There are no verified ledger entries matching the selected account scope and date window."
                >
                    <tr v-for="entry in entries" :key="entry.id" class="hover:bg-slate-50/80 transition-colors">
                        <td class="px-6 py-4 whitespace-nowrap text-slate-600">
                            {{ entry.posted_date }}
                        </td>
                        <td class="px-6 py-4 font-mono font-bold text-slate-800 whitespace-nowrap">
                            {{ entry.entry_number }}
                        </td>
                        <td class="px-6 py-4 font-mono text-[11px] text-slate-600 whitespace-nowrap">
                            {{ entry.account_number }}
                        </td>
                        <td class="px-6 py-4 font-semibold text-slate-700 whitespace-nowrap">
                            {{ entry.category }}
                        </td>
                        <td class="px-6 py-4 text-slate-700">
                            {{ entry.description }}
                        </td>
                        <td class="px-6 py-4 text-right font-mono font-bold text-emerald-700 whitespace-nowrap">
                            {{ entry.credit_amount > 0 ? formatMoney(entry.credit_amount, entry.currency) : '—' }}
                        </td>
                        <td class="px-6 py-4 text-right font-mono font-bold text-rose-700 whitespace-nowrap">
                            {{ entry.debit_amount > 0 ? formatMoney(entry.debit_amount, entry.currency) : '—' }}
                        </td>
                        <td class="px-6 py-4 text-right font-mono font-extrabold text-slate-900 whitespace-nowrap">
                            {{ formatMoney(entry.running_balance, entry.currency) }}
                        </td>
                    </tr>
                </DataTable>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
