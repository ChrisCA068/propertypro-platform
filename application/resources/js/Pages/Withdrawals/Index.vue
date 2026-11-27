<script setup>
import { computed, ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import DataTable from '@/Components/DataTable.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    withdrawals: {
        type: Object,
        default: () => ({ data: [] }),
    },
    currencyPolicies: {
        type: Array,
        default: () => [],
    },
});

const selectedCurrency = ref(props.currencyPolicies[0]?.currency || 'NGN');

const currentPolicy = computed(() => {
    return props.currencyPolicies.find(p => p.currency === selectedCurrency.value) || {
        currency: 'NGN',
        symbol: '₦',
        available_balance: 0,
        min_amount: 0,
        monthly_limit: 0,
        monthly_used: 0,
        monthly_remaining: 0,
        flat_fee: 0,
        percentage_fee_rate: 0,
    };
});

const form = useForm({
    currency: selectedCurrency.value,
    amount: '',
    payout_method: 'bank_wire',
    payout_details: {
        bank_name: '',
        account_name: '',
        account_number: '',
        routing_or_swift: '',
    },
});

const estimatedFee = computed(() => {
    const amt = parseFloat(form.amount) || 0;
    if (amt <= 0) return 0;
    const flat = currentPolicy.value.flat_fee || 0;
    const pctRate = currentPolicy.value.percentage_fee_rate || 0;
    return (flat + (amt * pctRate)).toFixed(2);
});

const netPayout = computed(() => {
    const amt = parseFloat(form.amount) || 0;
    const fee = parseFloat(estimatedFee.value) || 0;
    return Math.max(0, amt - fee).toFixed(2);
});

const selectCurrency = (curr) => {
    selectedCurrency.value = curr;
    form.currency = curr;
};

const submitWithdrawal = () => {
    form.currency = selectedCurrency.value;
    form.post(route('withdrawals.store'), {
        onSuccess: () => {
            form.reset('amount');
            form.payout_details = {
                bank_name: '',
                account_name: '',
                account_number: '',
                routing_or_swift: '',
            };
        },
    });
};

const formatMoney = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: curr || 'NGN',
        maximumFractionDigits: 2,
    }).format(val || 0);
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
    { label: 'Reference', align: 'left' },
    { label: 'Gross Amount', align: 'right' },
    { label: 'Fee Deducted', align: 'right' },
    { label: 'Net Disbursed', align: 'right' },
    { label: 'Channel', align: 'left' },
    { label: 'Status', align: 'center' },
    { label: 'Date', align: 'right' },
];
</script>

<template>
    <Head title="Withdrawals & Liquid Payouts" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Withdrawals & Liquid Payouts</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Disburse cleared cash reserves from your double-entry ledger accounts to your commercial bank accounts.
                    </p>
                </div>
                <div>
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
                <!-- Notifications -->
                <div v-if="$page.props.flash?.success" class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl text-xs font-bold flex items-center gap-2">
                    <svg class="h-4 w-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    {{ $page.props.flash.success }}
                </div>
                <div v-if="$page.props.errors && Object.keys($page.props.errors).length > 0" class="p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl text-xs font-bold">
                    <ul class="list-disc pl-5 space-y-1">
                        <li v-for="(err, key) in $page.props.errors" :key="key">{{ err }}</li>
                    </ul>
                </div>

                <!-- Currency Selection & Balance Overview Cards -->
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">
                            Select Currency Balance to Withdraw
                        </span>
                        <span class="text-[11px] text-slate-400">
                            Active Currency: <strong class="text-blue-600 font-mono">{{ selectedCurrency }}</strong>
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div
                            v-for="policy in currencyPolicies"
                            :key="policy.currency"
                            @click="selectCurrency(policy.currency)"
                            :class="[
                                'p-5 rounded-2xl border transition-all cursor-pointer flex flex-col justify-between',
                                selectedCurrency === policy.currency
                                    ? 'bg-blue-50/50 border-blue-500 shadow-md ring-2 ring-blue-500/20'
                                    : 'bg-white border-slate-200/80 shadow-sm hover:border-slate-300'
                            ]"
                        >
                            <div class="flex justify-between items-center text-xs font-bold text-slate-500 mb-2">
                                <span>{{ policy.currency }} Wallet</span>
                                <span class="bg-white px-2 py-0.5 rounded border border-slate-200 font-mono font-bold text-slate-700">
                                    {{ policy.symbol }}
                                </span>
                            </div>
                            <div class="text-2xl font-black text-slate-900 font-mono mb-3">
                                {{ policy.symbol }} {{ Number(policy.available_balance || 0).toLocaleString(undefined, { minimumFractionDigits: 2 }) }}
                            </div>
                            <div class="border-t border-slate-100 pt-2 text-xs space-y-1 text-slate-500">
                                <div class="flex justify-between">
                                    <span>Monthly Quota:</span>
                                    <span class="font-bold text-slate-700 font-mono">{{ Number(policy.monthly_limit || 0).toLocaleString() }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span>Remaining Quota:</span>
                                    <span class="font-bold text-blue-600 font-mono">{{ Number(policy.monthly_remaining || 0).toLocaleString() }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Withdrawal Form & Fee Calculation Preview -->
                <FinCard :title="`Request ${selectedCurrency} Disbursement`">
                    <template #header>
                        <div>
                            <h3 class="font-bold text-base text-slate-900">Request {{ selectedCurrency }} Disbursement</h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Funds will be immediately placed in ledger escrow and processed to your designated bank account.
                            </p>
                        </div>
                    </template>

                    <form @submit.prevent="submitWithdrawal" class="space-y-6 max-w-3xl">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">
                                    Withdrawal Amount ({{ selectedCurrency }})
                                </label>
                                <input
                                    v-model.number="form.amount"
                                    type="number"
                                    step="0.01"
                                    :min="currentPolicy.min_amount"
                                    :max="currentPolicy.available_balance"
                                    required
                                    placeholder="Enter amount"
                                    class="w-full text-sm font-bold font-mono rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500"
                                />
                                <span class="text-[11px] text-slate-400 mt-1 block">
                                    Min. amount: {{ selectedCurrency }} {{ Number(currentPolicy.min_amount || 0).toLocaleString() }}
                                </span>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Disbursement Rail</label>
                                <select
                                    v-model="form.payout_method"
                                    class="w-full text-xs font-semibold rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500"
                                >
                                    <option value="bank_wire">Commercial Bank Wire Transfer</option>
                                    <option value="paystack_transfer">Paystack Automated Transfer</option>
                                    <option value="ach">ACH Transfer</option>
                                </select>
                                <span class="text-[11px] text-slate-400 mt-1 block">Standard clearing window: 24–48 banking hours</span>
                            </div>
                        </div>

                        <!-- Beneficiary Bank Details -->
                        <div class="p-5 bg-slate-50 rounded-2xl space-y-4 border border-slate-200/80">
                            <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider">
                                Beneficiary Bank Account Details
                            </h4>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Bank Name</label>
                                    <input
                                        v-model="form.payout_details.bank_name"
                                        type="text"
                                        required
                                        placeholder="e.g. Zenith Bank, Access, Citibank"
                                        class="w-full text-xs rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Account Holder Full Name</label>
                                    <input
                                        v-model="form.payout_details.account_name"
                                        type="text"
                                        required
                                        placeholder="Must match KYC identity"
                                        class="w-full text-xs rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Account Number / NUBAN / IBAN</label>
                                    <input
                                        v-model="form.payout_details.account_number"
                                        type="text"
                                        required
                                        placeholder="Account Number"
                                        class="w-full text-xs font-mono rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">SWIFT / Routing / Sort Code (Optional)</label>
                                    <input
                                        v-model="form.payout_details.routing_or_swift"
                                        type="text"
                                        placeholder="SWIFT or Sort Code"
                                        class="w-full text-xs font-mono rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Live Fee Preview Box -->
                        <div class="bg-blue-50/60 p-4 rounded-2xl text-xs space-y-2 text-slate-800 border border-blue-100">
                            <div class="flex justify-between items-center">
                                <span class="text-slate-600">Disbursement Processing Fee:</span>
                                <span class="font-mono font-bold text-slate-900">{{ selectedCurrency }} {{ estimatedFee }}</span>
                            </div>
                            <div class="flex justify-between items-center text-sm font-black border-t border-blue-200/60 pt-2 text-slate-900">
                                <span>Net Expected Payout:</span>
                                <span class="font-mono text-blue-600 text-base">{{ selectedCurrency }} {{ netPayout }}</span>
                            </div>
                        </div>

                        <button
                            type="submit"
                            :disabled="form.processing || form.amount <= 0 || form.amount > currentPolicy.available_balance"
                            class="w-full py-3.5 bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold rounded-xl transition shadow-sm shadow-blue-500/20 disabled:opacity-50"
                        >
                            {{ form.processing ? 'Submitting Request...' : `Submit ${selectedCurrency} Withdrawal Request` }}
                        </button>
                    </form>
                </FinCard>

                <!-- Withdrawal History Data Table -->
                <FinCard noPadding>
                    <template #header>
                        <div>
                            <h3 class="font-bold text-base text-slate-900">Withdrawal Transaction History</h3>
                            <p class="text-xs text-slate-500 mt-0.5">Audit log of your requested and disbursed payouts</p>
                        </div>
                    </template>

                    <DataTable
                        :columns="tableColumns"
                        :itemsCount="withdrawals.data?.length || 0"
                        emptyTitle="No withdrawal requests recorded"
                        emptyMessage="When you initiate wallet withdrawals, your historical disbursements will appear here."
                        emptyIcon="💳"
                    >
                        <tr
                            v-for="w in withdrawals.data"
                            :key="w.id"
                            class="hover:bg-slate-50/70 transition"
                        >
                            <!-- Reference -->
                            <td class="px-6 py-4 font-mono text-xs font-bold text-slate-700">
                                {{ w.uuid?.substring(0, 8) }}...
                            </td>

                            <!-- Gross Amount -->
                            <td class="px-6 py-4 text-right font-mono font-bold text-slate-900 text-xs">
                                {{ formatMoney(w.requested_amount, w.currency) }}
                            </td>

                            <!-- Fee -->
                            <td class="px-6 py-4 text-right font-mono text-slate-500 text-xs">
                                {{ formatMoney(w.fee_amount, w.currency) }}
                            </td>

                            <!-- Net Disbursed -->
                            <td class="px-6 py-4 text-right font-mono font-black text-blue-600 text-xs">
                                {{ formatMoney(w.net_payout_amount, w.currency) }}
                            </td>

                            <!-- Channel -->
                            <td class="px-6 py-4 capitalize text-slate-600 text-xs">
                                {{ w.payout_method?.replace(/_/g, ' ') }}
                            </td>

                            <!-- Status -->
                            <td class="px-6 py-4 text-center">
                                <StatusBadge :status="w.status" size="sm" />
                            </td>

                            <!-- Date -->
                            <td class="px-6 py-4 text-right font-mono text-slate-500 text-xs">
                                {{ formatDate(w.created_at) }}
                            </td>
                        </tr>

                        <template #empty>
                            <div class="py-12 px-6 text-center space-y-3">
                                <div class="h-12 w-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto text-xl">
                                    💳
                                </div>
                                <h4 class="text-sm font-bold text-slate-800">No withdrawal requests recorded</h4>
                                <p class="text-xs text-slate-500 max-w-sm mx-auto">
                                    Your withdrawal requests and disbursed payouts will be tracked here with complete status updates.
                                </p>
                            </div>
                        </template>
                    </DataTable>

                    <!-- Pagination -->
                    <template v-if="withdrawals.links && withdrawals.links.length > 3" #footer>
                        <div class="flex items-center justify-between text-xs text-slate-500">
                            <div>
                                Showing {{ withdrawals.from || 0 }} to {{ withdrawals.to || 0 }} of {{ withdrawals.total || 0 }} requests
                            </div>
                            <div class="flex items-center gap-1">
                                <Component
                                    :is="link.url ? Link : 'span'"
                                    v-for="(link, idx) in withdrawals.links"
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
    </AuthenticatedLayout>
</template>
