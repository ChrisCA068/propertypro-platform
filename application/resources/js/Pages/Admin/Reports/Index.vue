<script setup>
import { computed, reactive } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import FinCard from '@/Components/FinCard.vue';
import KpiStat from '@/Components/KpiStat.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, router } from '@inertiajs/vue3';

const props = defineProps({
    kpis: {
        type: Object,
        default: () => ({}),
    },
    propertyBreakdown: {
        type: Array,
        default: () => [],
    },
    monthlyTrend: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({
            from_date: '',
            to_date: '',
        }),
    },
});

const filterForm = reactive({
    from_date: props.filters?.from_date || '',
    to_date: props.filters?.to_date || '',
});

const activeQuery = computed(() => {
    const query = {};
    if (filterForm.from_date) query.from_date = filterForm.from_date;
    if (filterForm.to_date) query.to_date = filterForm.to_date;
    return query;
});

const applyFilters = () => {
    router.get(route('admin.reports.index'), activeQuery.value, {
        preserveState: true,
        replace: true,
    });
};

const resetFilters = () => {
    filterForm.from_date = '';
    filterForm.to_date = '';
    router.get(route('admin.reports.index'), {}, {
        preserveState: true,
        replace: true,
    });
};

const exportUrl = (dataset) => route('admin.reports.export', { ...activeQuery.value, dataset });
const printUrl = computed(() => route('admin.reports.print', activeQuery.value));

const formatMoney = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: curr || 'NGN',
        maximumFractionDigits: 2,
    }).format(Number(val || 0));
};

const propertyColumns = [
    { label: 'Property Asset', align: 'left' },
    { label: 'Status', align: 'center' },
    { label: 'Units Sold', align: 'right' },
    { label: 'Available Units', align: 'right' },
    { label: 'Allotted Capital', align: 'right' },
];

const trendColumns = [
    { label: 'Month', align: 'left' },
    { label: 'Allotted Capital', align: 'right' },
    { label: 'Verified Collections', align: 'right' },
    { label: 'Net Dividends Disbursed', align: 'right' },
];
</script>

<template>
    <Head title="Executive Financial Reporting & Platform Analytics" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Executive Financial Reports</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Platform-wide capital inflows, instalment collections, statutory WHT, commissions, and CSV/PDF exports.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a
                        :href="printUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition shadow-sm"
                    >
                        Print / Save Executive PDF
                    </a>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- 6 Executive KPI Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                    <KpiStat
                        label="Allotted Capital"
                        :value="Number(kpis.allotted_capital || 0)"
                        currency="₦"
                        :subtext="`${kpis.allotted_count || 0} allotted orders`"
                        variant="blue"
                    />
                    <KpiStat
                        label="Verified Collections"
                        :value="Number(kpis.verified_collections || 0)"
                        currency="₦"
                        :subtext="`Escrow held: ${formatMoney(kpis.escrow_capital)}`"
                        variant="emerald"
                    />
                    <KpiStat
                        label="Overdue Instalments"
                        :value="Number(kpis.instalment_overdue || 0)"
                        currency="₦"
                        :subtext="`${kpis.instalment_overdue_count || 0} overdue schedules`"
                        variant="rose"
                    />
                    <KpiStat
                        label="Net Dividends Disbursed"
                        :value="Number(kpis.net_dividends || 0)"
                        currency="₦"
                        :subtext="`Gross: ${formatMoney(kpis.gross_dividends)}`"
                        variant="emerald"
                    />
                    <KpiStat
                        label="Statutory WHT Remitted"
                        :value="Number(kpis.wht_remitted || 0)"
                        currency="₦"
                        :subtext="`Commissions credited: ${formatMoney(kpis.commissions_credited)}`"
                        variant="default"
                    />
                    <KpiStat
                        label="Withdrawals Disbursed"
                        :value="Number(kpis.withdrawals_paid || 0)"
                        currency="₦"
                        :subtext="`Pending queue: ${formatMoney(kpis.withdrawals_pending)}`"
                        variant="amber"
                    />
                </div>

                <!-- Date Filter & CSV Export Toolbar -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm space-y-4">
                    <form @submit.prevent="applyFilters" class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end text-xs">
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
                        <div class="flex items-center gap-2">
                            <button
                                type="submit"
                                class="flex-1 py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold transition"
                            >
                                Apply Period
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

                    <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-bold text-slate-500 uppercase tracking-wider text-[10px] mr-2">CSV Exports:</span>
                        <a :href="exportUrl('investments')" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold transition">Investments CSV</a>
                        <a :href="exportUrl('instalments')" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold transition">Instalments CSV</a>
                        <a :href="exportUrl('commissions')" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold transition">Commissions CSV</a>
                        <a :href="exportUrl('withdrawals')" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold transition">Withdrawals CSV</a>
                        <a :href="exportUrl('ledger')" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold transition">Double-Entry Ledger CSV</a>
                    </div>
                </div>

                <!-- Monthly Cashflow Trend -->
                <FinCard noPadding>
                    <template #header>
                        <div>
                            <h3 class="font-bold text-base text-slate-900">Monthly Cashflow &amp; Allotment Trend</h3>
                            <p class="text-xs text-slate-500 mt-0.5">Monthly capital allotments, verified gateway/wire collections, and net dividend payouts</p>
                        </div>
                    </template>

                    <DataTable
                        :columns="trendColumns"
                        :itemsCount="monthlyTrend.length"
                        emptyTitle="No monthly activity"
                        emptyMessage="No allotments, collections, or distributions recorded in the selected date window."
                    >
                        <tr v-for="row in monthlyTrend" :key="row.month" class="hover:bg-slate-50/70 transition">
                            <td class="px-6 py-4 font-bold text-slate-900">{{ row.month_label }}</td>
                            <td class="px-6 py-4 text-right font-mono font-semibold text-blue-700">{{ formatMoney(row.allotted_capital) }}</td>
                            <td class="px-6 py-4 text-right font-mono font-semibold text-emerald-700">{{ formatMoney(row.verified_payments) }}</td>
                            <td class="px-6 py-4 text-right font-mono font-semibold text-slate-900">{{ formatMoney(row.dividends_net) }}</td>
                        </tr>
                    </DataTable>
                </FinCard>

                <!-- Property Capital Performance -->
                <FinCard noPadding>
                    <template #header>
                        <div>
                            <h3 class="font-bold text-base text-slate-900">Property Capital Performance</h3>
                            <p class="text-xs text-slate-500 mt-0.5">Allotted capital and unit absorption across cataloged assets</p>
                        </div>
                    </template>

                    <DataTable
                        :columns="propertyColumns"
                        :itemsCount="propertyBreakdown.length"
                        emptyTitle="No properties found"
                        emptyMessage="Cataloged properties will appear here."
                    >
                        <tr v-for="prop in propertyBreakdown" :key="prop.uuid" class="hover:bg-slate-50/70 transition">
                            <td class="px-6 py-4 font-bold text-slate-900">{{ prop.title }}</td>
                            <td class="px-6 py-4 text-center"><StatusBadge :status="prop.status" size="sm" /></td>
                            <td class="px-6 py-4 text-right font-mono font-semibold text-slate-800">{{ prop.units_sold }}</td>
                            <td class="px-6 py-4 text-right font-mono text-slate-600">{{ prop.available_units }}</td>
                            <td class="px-6 py-4 text-right font-mono font-extrabold text-slate-900">{{ formatMoney(prop.capital_raised, prop.currency) }}</td>
                        </tr>
                    </DataTable>
                </FinCard>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
