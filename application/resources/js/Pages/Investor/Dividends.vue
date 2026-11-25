<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    settlements: Object,
    totalGross: Number,
    totalTaxWithheld: Number,
    totalNetReceived: Number,
    pendingPayout: Number,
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

const formatMoney = (amount, currency = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: currency || 'NGN',
        minimumFractionDigits: 2,
    }).format(amount || 0);
};
</script>

<template>
    <Head title="Rental Dividends & Yield Income" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 class="font-bold text-xl text-gray-900 leading-tight">Rental Dividends & Passive Yield</h2>
                    <p class="text-xs text-gray-500 mt-1">Periodic rental yield distributed directly from tenanted property fractional interests</p>
                </div>
                <div class="flex items-center gap-3">
                    <Link
                        :href="route('investor.portfolio')"
                        class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold rounded-xl transition"
                    >
                        &larr; Back to Portfolio
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <!-- Summary Metrics Bar -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100">
                        <div class="text-[10px] uppercase font-bold text-gray-400 mb-1">Total Net Dividends Credited</div>
                        <div class="text-2xl font-black text-emerald-600">{{ formatMoney(totalNetReceived) }}</div>
                        <div class="text-[10px] text-gray-500 mt-1">Disbursed directly into wallet</div>
                    </div>

                    <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100">
                        <div class="text-[10px] uppercase font-bold text-gray-400 mb-1">Total Gross Rental Income</div>
                        <div class="text-2xl font-black text-gray-900">{{ formatMoney(totalGross) }}</div>
                        <div class="text-[10px] text-gray-500 mt-1">Pre-tax fractional share</div>
                    </div>

                    <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100">
                        <div class="text-[10px] uppercase font-bold text-gray-400 mb-1">Statutory Withholding Tax (10%)</div>
                        <div class="text-2xl font-black text-rose-500">-{{ formatMoney(totalTaxWithheld) }}</div>
                        <div class="text-[10px] text-gray-500 mt-1">Remitted to FIRS / State Revenue</div>
                    </div>

                    <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100">
                        <div class="text-[10px] uppercase font-bold text-gray-400 mb-1">Pending Staged Crediting</div>
                        <div class="text-2xl font-black text-amber-500">{{ formatMoney(pendingPayout) }}</div>
                        <div class="text-[10px] text-gray-500 mt-1">Calculated, awaiting release</div>
                    </div>
                </div>

                <!-- Settlements Ledger Table -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100 flex justify-between items-center">
                        <div>
                            <h3 class="font-bold text-base text-gray-900">Rental Settlement Ledger</h3>
                            <p class="text-xs text-gray-500">Every fractional dividend payout with itemized withholding tax and legal certificate verification</p>
                        </div>
                    </div>

                    <div v-if="settlements.data && settlements.data.length > 0" class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-gray-50 text-gray-500 border-b border-gray-100">
                                    <th class="p-4 font-bold">Property Asset</th>
                                    <th class="p-4 font-bold">Rental Period</th>
                                    <th class="p-4 font-bold">Ownership %</th>
                                    <th class="p-4 font-bold">Gross Dividend</th>
                                    <th class="p-4 font-bold">Withholding Tax (10%)</th>
                                    <th class="p-4 font-bold">Net Credited</th>
                                    <th class="p-4 font-bold">Status</th>
                                    <th class="p-4 font-bold text-right">Certificate & Voucher</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="item in settlements.data" :key="item.id" class="hover:bg-gray-50/50 transition">
                                    <td class="p-4 font-bold text-gray-900">
                                        {{ item.distribution?.property?.title || 'Property Asset' }}
                                        <div class="text-[10px] font-normal text-gray-400">
                                            Cert: {{ item.ownership_record?.certificate_number || 'Direct Deed' }}
                                        </div>
                                    </td>
                                    <td class="p-4 text-gray-600">
                                        {{ item.distribution?.period_start_date }} &rarr; {{ item.distribution?.period_end_date }}
                                        <div class="text-[10px] text-gray-400">Paid: {{ item.distribution?.distribution_date }}</div>
                                    </td>
                                    <td class="p-4 font-semibold text-gray-700">{{ item.ownership_percentage }}%</td>
                                    <td class="p-4 text-gray-900">{{ formatMoney(item.gross_dividend, item.distribution?.currency) }}</td>
                                    <td class="p-4 text-rose-500">-{{ formatMoney(item.withholding_tax, item.distribution?.currency) }}</td>
                                    <td class="p-4 font-black text-emerald-600">{{ formatMoney(item.net_dividend_payable, item.distribution?.currency) }}</td>
                                    <td class="p-4">
                                        <span
                                            class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase"
                                            :class="item.status === 'credited' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'"
                                        >
                                            {{ item.status === 'credited' ? 'Credited to Wallet' : 'Pending Clearance' }}
                                        </span>
                                    </td>
                                    <td class="p-4 text-right">
                                        <button
                                            @click="openVoucher(item)"
                                            class="px-3 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 rounded-lg text-xs font-bold transition"
                                        >
                                            View Tax Voucher &rarr;
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="p-12 text-center text-gray-400 text-xs">
                        You have not received any rental dividend disbursements yet. When your active tenanted properties distribute net rental income, itemized payouts will appear here.
                    </div>
                </div>
            </div>
        </div>

        <!-- Dividend Tax Voucher Modal -->
        <div v-if="selectedVoucher" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/60 backdrop-blur-sm">
            <div class="bg-white rounded-3xl max-w-lg w-full p-8 shadow-2xl border border-gray-100 space-y-6">
                <!-- Voucher Header -->
                <div class="flex justify-between items-start border-b border-gray-100 pb-4">
                    <div>
                        <div class="text-[10px] uppercase tracking-widest text-indigo-600 font-black">Official Distribution Statement</div>
                        <h3 class="text-base font-black text-gray-900 mt-0.5">Rental Dividend & WHT Voucher</h3>
                        <div class="text-[11px] font-mono text-gray-400 mt-1">Ref: {{ selectedVoucher.voucher_number }}</div>
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 uppercase">
                        {{ selectedVoucher.status }}
                    </span>
                </div>

                <!-- Entity & Property Metadata -->
                <div class="grid grid-cols-2 gap-4 text-xs bg-gray-50 p-4 rounded-2xl border border-gray-100">
                    <div>
                        <div class="text-[10px] uppercase font-bold text-gray-400">Beneficiary</div>
                        <div class="font-bold text-gray-900 mt-0.5">{{ selectedVoucher.investor.name }}</div>
                        <div class="text-[10px] text-gray-500">{{ selectedVoucher.investor.email }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] uppercase font-bold text-gray-400">Property Asset</div>
                        <div class="font-bold text-gray-900 mt-0.5">{{ selectedVoucher.property.title }}</div>
                        <div class="text-[10px] text-gray-500">{{ selectedVoucher.property.location_city }}, {{ selectedVoucher.property.location_state }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] uppercase font-bold text-gray-400">Rental Period</div>
                        <div class="font-medium text-gray-800 mt-0.5">{{ selectedVoucher.period.start_date }} &rarr; {{ selectedVoucher.period.end_date }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] uppercase font-bold text-gray-400">Legal Ownership Interest</div>
                        <div class="font-black text-indigo-600 mt-0.5">{{ selectedVoucher.financials.ownership_percentage }}%</div>
                        <div class="text-[10px] text-gray-400 font-mono">{{ selectedVoucher.legal_reference.certificate_number }}</div>
                    </div>
                </div>

                <!-- Financial Calculation Breakdown -->
                <div class="space-y-3 text-xs border-y border-gray-100 py-4">
                    <div class="flex justify-between">
                        <span class="text-gray-600">Gross Rental Dividend (Pre-Tax):</span>
                        <span class="font-bold text-gray-900">{{ formatMoney(selectedVoucher.financials.gross_dividend, selectedVoucher.financials.currency) }}</span>
                    </div>
                    <div class="flex justify-between text-rose-600">
                        <span>Statutory Withholding Tax ({{ selectedVoucher.financials.statutory_wht_rate }}):</span>
                        <span class="font-bold">-{{ formatMoney(selectedVoucher.financials.withholding_tax, selectedVoucher.financials.currency) }}</span>
                    </div>
                    <div class="flex justify-between text-sm font-black border-t border-dashed border-gray-200 pt-2 text-emerald-600">
                        <span>Net Credited to Investor Wallet:</span>
                        <span>{{ formatMoney(selectedVoucher.financials.net_dividend_payable, selectedVoucher.financials.currency) }}</span>
                    </div>
                </div>

                <div class="text-[10px] text-gray-400 italic">
                    Withholding tax is withheld at source pursuant to the Companies Income Tax Act (CITA) and Personal Income Tax Act (PITA) of the Federal Republic of Nigeria.
                </div>

                <!-- Modal Actions -->
                <div class="flex justify-end gap-3 pt-2">
                    <button
                        @click="selectedVoucher = null"
                        class="px-5 py-2 bg-gray-900 hover:bg-black text-white rounded-xl text-xs font-bold transition shadow-sm"
                    >
                        Close Statement
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
