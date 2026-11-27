<script setup>
import { ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import KpiStat from '@/Components/KpiStat.vue';
import DataTable from '@/Components/DataTable.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({
    settlements: {
        type: Object,
        default: () => ({ data: [] }),
    },
    totalGross: {
        type: Number,
        default: 0,
    },
    totalTaxWithheld: {
        type: Number,
        default: 0,
    },
    totalNetReceived: {
        type: Number,
        default: 0,
    },
    pendingPayout: {
        type: Number,
        default: 0,
    },
});

const selectedVoucher = ref(null);
const loadingVoucher = ref(false);

const openVoucher = async (settlement) => {
    loadingVoucher.value = true;
    try {
        const response = await fetch(route('investor.dividends.voucher', settlement.uuid), {
            headers: {
                'Accept': 'application/json',
            },
        });
        if (response.ok) {
            selectedVoucher.value = await response.json();
        }
    } catch (e) {
        console.error('Failed to load dividend voucher', e);
    } finally {
        loadingVoucher.value = false;
    }
};

const closeVoucher = () => {
    selectedVoucher.value = null;
};

const formatMoney = (amount, currency = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: currency || 'NGN',
        minimumFractionDigits: 2,
    }).format(amount || 0);
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    return new Date(dateStr).toLocaleDateString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
};

const tableColumns = [
    { label: 'Property Asset', align: 'left' },
    { label: 'Rental Period', align: 'left' },
    { label: 'Ownership %', align: 'center' },
    { label: 'Gross Dividend', align: 'right' },
    { label: 'Tax Withheld', align: 'right' },
    { label: 'Net Credited', align: 'right' },
    { label: 'Status', align: 'center' },
    { label: 'Voucher Statement', align: 'right' },
];
</script>

<template>
    <Head title="Rental Dividends & Yield Income" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Rental Dividends & Passive Yield</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Periodic net operating income distributed directly to your liquid wallet from tenanted property fractional interests.
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <Link
                        :href="route('investor.portfolio')"
                        class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl transition"
                    >
                        &larr; Back to Portfolio
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- Summary Metrics Bar (Phase 1 KpiStat components) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                    <KpiStat
                        label="Net Dividends Credited"
                        :value="totalNetReceived"
                        currency="₦"
                        subtext="Disbursed directly into wallet"
                        subtextValue="Liquid Reserve"
                        icon="💰"
                        variant="emerald"
                    />

                    <KpiStat
                        label="Total Gross Rental Income"
                        :value="totalGross"
                        currency="₦"
                        subtext="Pre-tax fractional share"
                        subtextValue="Earned Yield"
                        icon="🏢"
                        variant="default"
                    />

                    <KpiStat
                        label="Statutory Tax Withheld"
                        :value="totalTaxWithheld"
                        currency="₦"
                        subtext="Statutory Deductions"
                        subtextValue="Remitted"
                        icon="🏛️"
                        variant="rose"
                    />

                    <KpiStat
                        label="Pending Staged Crediting"
                        :value="pendingPayout"
                        currency="₦"
                        subtext="Pipeline Distribution"
                        subtextValue="Awaiting Release"
                        icon="⏳"
                        variant="amber"
                    />
                </div>

                <!-- Settlements Ledger Table -->
                <FinCard noPadding>
                    <template #header>
                        <div>
                            <h3 class="font-bold text-base text-slate-900">Rental Distribution Ledger</h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Every fractional dividend payout with itemized withholding tax deductions and verifiable settlement vouchers
                            </p>
                        </div>
                    </template>

                    <DataTable
                        :columns="tableColumns"
                        :itemsCount="settlements.data?.length || 0"
                        emptyTitle="No dividend distributions recorded yet"
                        emptyMessage="Once tenanted properties complete rental collection periods, your fractional net yields will be credited here."
                        emptyIcon="📈"
                    >
                        <tr
                            v-for="item in settlements.data"
                            :key="item.id"
                            class="hover:bg-slate-50/70 transition"
                        >
                            <!-- Property -->
                            <td class="px-6 py-4">
                                <div class="font-bold text-slate-900 text-xs">
                                    {{ item.distribution?.property?.title || 'Property Asset' }}
                                </div>
                                <span class="block text-slate-400 text-[11px] mt-0.5">
                                    {{ item.distribution?.property?.location_city }}, {{ item.distribution?.property?.location_country }}
                                </span>
                            </td>

                            <!-- Rental Period -->
                            <td class="px-6 py-4 font-mono text-xs text-slate-600">
                                <div v-if="item.distribution">
                                    <span>{{ formatDate(item.distribution.period_start_date) }}</span>
                                    <span class="text-slate-400"> to </span>
                                    <span>{{ formatDate(item.distribution.period_end_date) }}</span>
                                </div>
                                <span v-else class="text-slate-400">Quarterly Period</span>
                            </td>

                            <!-- Ownership % -->
                            <td class="px-6 py-4 text-center font-mono font-bold text-slate-900 text-xs">
                                {{ Number(item.ownership_percentage || 0).toFixed(4) }}%
                            </td>

                            <!-- Gross Dividend -->
                            <td class="px-6 py-4 text-right font-mono font-bold text-slate-700 text-xs">
                                {{ formatMoney(item.gross_dividend, item.distribution?.currency) }}
                            </td>

                            <!-- Tax Withheld -->
                            <td class="px-6 py-4 text-right font-mono font-semibold text-rose-600 text-xs">
                                -{{ formatMoney(item.withholding_tax, item.distribution?.currency) }}
                            </td>

                            <!-- Net Credited -->
                            <td class="px-6 py-4 text-right font-mono font-black text-emerald-600 text-xs">
                                +{{ formatMoney(item.net_dividend_payable, item.distribution?.currency) }}
                            </td>

                            <!-- Status -->
                            <td class="px-6 py-4 text-center">
                                <StatusBadge :status="item.status" size="sm" />
                            </td>

                            <!-- Actions / Voucher -->
                            <td class="px-6 py-4 text-right">
                                <button
                                    @click="openVoucher(item)"
                                    :disabled="loadingVoucher"
                                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 transition"
                                >
                                    <svg class="h-3.5 w-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    View Voucher
                                </button>
                            </td>
                        </tr>

                        <template #empty>
                            <div class="py-14 px-6 text-center space-y-3">
                                <div class="h-12 w-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto text-xl">
                                    📈
                                </div>
                                <h4 class="text-sm font-bold text-slate-800">No dividend distributions recorded yet</h4>
                                <p class="text-xs text-slate-500 max-w-sm mx-auto">
                                    Rental yields are collected, calculated against operational expenses, and disbursed after applicable statutory tax withholdings.
                                </p>
                                <Link
                                    :href="route('properties.index')"
                                    class="inline-flex px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-500 shadow-sm"
                                >
                                    Browse Income Properties
                                </Link>
                            </div>
                        </template>
                    </DataTable>

                    <!-- Pagination Links if available -->
                    <template v-if="settlements.links && settlements.links.length > 3" #footer>
                        <div class="flex items-center justify-between text-xs text-slate-500">
                            <div>
                                Showing {{ settlements.from || 0 }} to {{ settlements.to || 0 }} of {{ settlements.total || 0 }} settlements
                            </div>
                            <div class="flex items-center gap-1">
                                <Component
                                    :is="link.url ? Link : 'span'"
                                    v-for="(link, idx) in settlements.links"
                                    :key="idx"
                                    :href="link.url"
                                    v-html="link.label"
                                    :class="[
                                        'px-2.5 py-1 rounded-lg text-xs font-medium transition',
                                        link.active ? 'bg-blue-600 text-white font-bold' : link.url ? 'text-slate-700 hover:bg-slate-200' : 'text-slate-300 pointer-events-none'
                                    ]"
                                />
                            </div>
                        </div>
                    </template>
                </FinCard>
            </div>
        </div>

        <!-- Itemized Dividend Voucher Modal -->
        <div
            v-if="selectedVoucher"
            class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4"
        >
            <div class="bg-white rounded-3xl max-w-xl w-full shadow-2xl border border-slate-200 overflow-hidden transform transition-all animate-fade-in">
                <!-- Modal Header -->
                <div class="bg-gradient-to-r from-[#0B192C] to-[#1E3E62] p-6 text-white flex items-center justify-between">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-blue-300">Official Dividend Statement</span>
                        <h3 class="text-lg font-black tracking-tight mt-0.5">Rental Yield Voucher</h3>
                        <p class="text-xs font-mono text-slate-300 mt-1">{{ selectedVoucher.voucher_number }}</p>
                    </div>
                    <button
                        @click="closeVoucher"
                        class="h-8 w-8 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition"
                    >
                        ✕
                    </button>
                </div>

                <!-- Modal Body -->
                <div class="p-6 space-y-6 text-xs text-slate-700">
                    <!-- Investor & Property Summary -->
                    <div class="grid grid-cols-2 gap-4 pb-4 border-b border-slate-100">
                        <div>
                            <span class="text-[10px] uppercase font-bold text-slate-400 block">Beneficiary Investor</span>
                            <span class="font-bold text-slate-900 block mt-0.5">{{ selectedVoucher.investor?.name }}</span>
                            <span class="text-slate-400 text-[11px]">{{ selectedVoucher.investor?.email }}</span>
                        </div>
                        <div>
                            <span class="text-[10px] uppercase font-bold text-slate-400 block">Property Asset</span>
                            <span class="font-bold text-slate-900 block mt-0.5">{{ selectedVoucher.property?.title }}</span>
                            <span class="text-slate-400 text-[11px]">{{ selectedVoucher.property?.location_city }}, {{ selectedVoucher.property?.location_state }}</span>
                        </div>
                    </div>

                    <!-- Period & Legal Instrument -->
                    <div class="grid grid-cols-2 gap-4 pb-4 border-b border-slate-100">
                        <div>
                            <span class="text-[10px] uppercase font-bold text-slate-400 block">Distribution Period</span>
                            <span class="font-mono font-semibold text-slate-800 block mt-0.5">
                                {{ selectedVoucher.period?.start_date }} &rarr; {{ selectedVoucher.period?.end_date }}
                            </span>
                        </div>
                        <div>
                            <span class="text-[10px] uppercase font-bold text-slate-400 block">Title Certificate Reference</span>
                            <span class="font-mono font-bold text-blue-600 block mt-0.5">
                                {{ selectedVoucher.legal_reference?.certificate_number || 'Official Registry' }}
                            </span>
                        </div>
                    </div>

                    <!-- Itemized Financial Breakdown Table -->
                    <div class="bg-slate-50 p-4 rounded-2xl border border-slate-200/80 space-y-2.5">
                        <div class="flex justify-between items-center">
                            <span class="text-slate-600">Ownership Share Percentage:</span>
                            <span class="font-mono font-bold text-slate-900">{{ Number(selectedVoucher.financials?.ownership_percentage || 0).toFixed(4) }}%</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-slate-600">Gross Rental Distribution:</span>
                            <span class="font-mono font-bold text-slate-900">
                                {{ formatMoney(selectedVoucher.financials?.gross_dividend, selectedVoucher.financials?.currency) }}
                            </span>
                        </div>
                        <div class="flex justify-between items-center text-rose-600">
                            <span>Statutory Tax Withheld:</span>
                            <span class="font-mono font-bold">
                                -{{ formatMoney(selectedVoucher.financials?.withholding_tax, selectedVoucher.financials?.currency) }}
                            </span>
                        </div>
                        <div class="pt-2.5 border-t border-slate-200 flex justify-between items-center text-sm font-black text-slate-900">
                            <span>Net Dividend Credited to Wallet:</span>
                            <span class="font-mono text-emerald-600 text-base">
                                {{ formatMoney(selectedVoucher.financials?.net_dividend_payable, selectedVoucher.financials?.currency) }}
                            </span>
                        </div>
                    </div>

                    <!-- Regulatory Disclosure -->
                    <p class="text-[11px] text-slate-400 leading-relaxed italic">
                        This voucher constitutes a formal statement of periodic rental proceeds. Applicable withholding tax has been retained pursuant to statutory guidelines. Funds are settled directly to your PropertyPro ledger account.
                    </p>
                </div>

                <!-- Modal Footer -->
                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-between">
                    <button
                        @click="closeVoucher"
                        class="px-4 py-2 text-xs font-bold text-slate-600 hover:text-slate-800 transition"
                    >
                        Close
                    </button>
                    <button
                        onclick="window.print()"
                        class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center gap-1.5"
                    >
                        <svg class="h-3.5 w-3.5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                        </svg>
                        Print Voucher
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
