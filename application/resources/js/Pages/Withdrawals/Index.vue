<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    withdrawals: Object,
    currencyPolicies: Array,
});

const selectedCurrency = ref(props.currencyPolicies[0]?.currency || 'USD');

const currentPolicy = computed(() => {
    return props.currencyPolicies.find(p => p.currency === selectedCurrency.value) || {};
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

const submitWithdrawal = () => {
    form.currency = selectedCurrency.value;
    form.post(route('withdrawals.store'), {
        onSuccess: () => {
            form.reset('amount');
            form.payout_details = { bank_name: '', account_name: '', account_number: '', routing_or_swift: '' };
        },
    });
};
</script>

<template>
    <Head title="Withdrawals & Payouts" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Withdrawals & Payouts</h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-8">
                <!-- Flash Notification -->
                <div v-if="$page.props.flash?.success" class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-semibold">
                    {{ $page.props.flash.success }}
                </div>
                <div v-if="$page.props.errors && Object.keys($page.props.errors).length > 0" class="p-4 bg-red-50 border border-red-200 text-red-800 rounded-xl text-xs font-semibold">
                    <ul class="list-disc pl-5 space-y-1">
                        <li v-for="(err, key) in $page.props.errors" :key="key">{{ err }}</li>
                    </ul>
                </div>

                <!-- Monthly Quota Overview Cards -->
                <div>
                    <h3 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-3">Available Balances & Monthly Limits</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div
                            v-for="policy in currencyPolicies"
                            :key="policy.currency"
                            @click="selectedCurrency = policy.currency"
                            :class="selectedCurrency === policy.currency ? 'ring-2 ring-indigo-600 bg-indigo-50/30' : 'bg-white'"
                            class="p-5 rounded-2xl shadow-sm border border-gray-100 cursor-pointer transition"
                        >
                            <div class="flex justify-between items-center text-xs font-bold text-gray-500 mb-2">
                                <span>{{ policy.currency }} Wallet</span>
                                <span class="bg-gray-100 px-2 py-0.5 rounded">{{ policy.symbol }}</span>
                            </div>
                            <div class="text-xl font-black text-gray-900 mb-2">
                                {{ policy.symbol }} {{ Number(policy.available_balance).toLocaleString(undefined, { minimumFractionDigits: 2 }) }}
                            </div>
                            <div class="border-t border-gray-100 pt-2 text-xs space-y-1 text-gray-500">
                                <div class="flex justify-between">
                                    <span>Monthly Quota:</span>
                                    <span class="font-bold text-gray-700">{{ Number(policy.monthly_limit).toLocaleString() }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span>Remaining:</span>
                                    <span class="font-bold text-indigo-600">{{ Number(policy.monthly_remaining).toLocaleString() }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Withdrawal Form & Fee Preview -->
                <div class="bg-white p-6 sm:p-8 rounded-2xl shadow-sm border border-gray-100">
                    <h3 class="text-lg font-bold text-gray-900 mb-1">Request {{ selectedCurrency }} Withdrawal</h3>
                    <p class="text-xs text-gray-500 mb-6">Funds will be immediately reserved and processed to your designated bank account.</p>

                    <form @submit.prevent="submitWithdrawal" class="space-y-6 max-w-2xl">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Withdrawal Amount ({{ selectedCurrency }})</label>
                                <input
                                    v-model.number="form.amount"
                                    type="number"
                                    step="0.01"
                                    :min="currentPolicy.min_amount"
                                    required
                                    placeholder="Enter amount"
                                    class="w-full text-sm font-bold rounded-lg border-gray-300 focus:ring-indigo-500"
                                />
                                <span class="text-[11px] text-gray-400 mt-1 block">Min. withdrawal: {{ selectedCurrency }} {{ currentPolicy.min_amount }}</span>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Payout Channel</label>
                                <select v-model="form.payout_method" class="w-full text-sm rounded-lg border-gray-300">
                                    <option value="bank_wire">Bank Wire Transfer</option>
                                    <option value="paystack_transfer">Paystack Local Transfer</option>
                                    <option value="ach">ACH Transfer</option>
                                </select>
                            </div>
                        </div>

                        <!-- Banking Destination Details -->
                        <div class="p-4 bg-gray-50 rounded-xl space-y-4 border border-gray-100">
                            <h4 class="text-xs font-bold text-gray-700 uppercase">Beneficiary Bank Details</h4>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1">Bank Name</label>
                                    <input v-model="form.payout_details.bank_name" type="text" required class="w-full text-xs rounded-lg border-gray-300" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1">Account Holder Name</label>
                                    <input v-model="form.payout_details.account_name" type="text" required class="w-full text-xs rounded-lg border-gray-300" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1">Account Number / IBAN</label>
                                    <input v-model="form.payout_details.account_number" type="text" required class="w-full text-xs rounded-lg border-gray-300" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1">SWIFT / Routing / Sort Code</label>
                                    <input v-model="form.payout_details.routing_or_swift" type="text" class="w-full text-xs rounded-lg border-gray-300" />
                                </div>
                            </div>
                        </div>

                        <!-- Fee Preview Box -->
                        <div class="bg-indigo-50 p-4 rounded-xl text-xs space-y-2 text-indigo-900 border border-indigo-100">
                            <div class="flex justify-between">
                                <span>Estimated Processing Fee:</span>
                                <span class="font-bold">{{ selectedCurrency }} {{ estimatedFee }}</span>
                            </div>
                            <div class="flex justify-between text-sm font-extrabold border-t border-indigo-100 pt-2">
                                <span>Net Payout to Bank:</span>
                                <span class="text-indigo-700">{{ selectedCurrency }} {{ netPayout }}</span>
                            </div>
                        </div>

                        <button
                            type="submit"
                            :disabled="form.processing || form.amount <= 0"
                            class="w-full py-3 bg-indigo-600 text-white text-xs font-bold rounded-xl hover:bg-indigo-500 transition shadow-sm disabled:opacity-50"
                        >
                            Submit Withdrawal Request
                        </button>
                    </form>
                </div>

                <!-- Withdrawal History Table -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Withdrawal Transaction History</h3>
                    </div>

                    <div v-if="withdrawals.data?.length > 0" class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider font-semibold border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-3">Reference</th>
                                    <th class="px-6 py-3">Gross Amount</th>
                                    <th class="px-6 py-3">Fee</th>
                                    <th class="px-6 py-3">Net Disbursed</th>
                                    <th class="px-6 py-3">Status</th>
                                    <th class="px-6 py-3">Date</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="w in withdrawals.data" :key="w.id" class="hover:bg-gray-50">
                                    <td class="px-6 py-4 font-mono text-gray-700">{{ w.uuid.substring(0, 8) }}...</td>
                                    <td class="px-6 py-4 font-bold text-gray-900">{{ w.currency }} {{ Number(w.requested_amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4 text-gray-400">{{ w.currency }} {{ Number(w.fee_amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4 font-black text-indigo-700">{{ w.currency }} {{ Number(w.net_payout_amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4">
                                        <span
                                            :class="{
                                                'bg-emerald-100 text-emerald-800': w.status === 'completed',
                                                'bg-amber-100 text-amber-800': w.status === 'pending_review' || w.status === 'processing',
                                                'bg-red-100 text-red-800': w.status === 'rejected',
                                            }"
                                            class="px-2.5 py-0.5 rounded-full text-xs font-semibold capitalize"
                                        >
                                            {{ w.status.replace('_', ' ') }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-gray-500">{{ new Date(w.created_at).toLocaleDateString() }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="text-center py-12 text-gray-400 text-xs">
                        No withdrawal requests recorded.
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
