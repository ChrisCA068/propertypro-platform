<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

defineProps({
    commissionConfigs: Array,
    withdrawalConfigs: Array,
    currencies: Array,
});

const commForm = useForm({
    name: 'Standard Affiliate Plan',
    generation_1_percent: 0.05,
    generation_2_percent: 0.03,
    generation_3_percent: 0.01,
    holding_period_days: 30,
    change_reason: '',
});

const withdrForm = useForm({
    currency: 'NGN',
    min_withdrawal_amount: 10000,
    monthly_withdrawal_limit: 50000000,
    flat_fee: 500,
    percentage_fee_rate: 0.01,
    change_reason: '',
});

const submitCommissionConfig = () => {
    commForm.post(route('admin.configurations.commission'), {
        onSuccess: () => commForm.reset('change_reason'),
    });
};

const submitWithdrawalConfig = () => {
    withdrForm.post(route('admin.configurations.withdrawal'), {
        onSuccess: () => withdrForm.reset('change_reason'),
    });
};
</script>

<template>
    <Head title="Admin - Financial Configurations" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Admin: Versioned Financial Configurations</h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-10">
                <div v-if="$page.props.flash?.success" class="p-4 bg-emerald-50 text-emerald-800 rounded-xl text-xs font-semibold">
                    {{ $page.props.flash.success }}
                </div>
                <div v-if="$page.props.errors && Object.keys($page.props.errors).length > 0" class="p-4 bg-red-50 text-red-800 rounded-xl text-xs font-semibold">
                    <ul class="list-disc pl-5 space-y-1">
                        <li v-for="(err, key) in $page.props.errors" :key="key">{{ err }}</li>
                    </ul>
                </div>

                <!-- SECTION 1: Commission Configuration -->
                <div class="bg-white p-6 sm:p-8 rounded-2xl shadow-sm border border-gray-100">
                    <div class="border-b border-gray-100 pb-4 mb-6">
                        <h3 class="text-base font-bold text-gray-900">Publish New Commission Configuration</h3>
                        <p class="text-xs text-gray-500">Configures 3-generation referral percentages and holding windows. Changes create a new version without altering past settled transactions.</p>
                    </div>

                    <form @submit.prevent="submitCommissionConfig" class="space-y-4 max-w-2xl mb-8">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Configuration Name / Memo</label>
                            <input v-model="commForm.name" type="text" required class="w-full text-xs rounded-lg border-gray-300" />
                        </div>
                        <div class="grid grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Gen 1 Rate (0.05 = 5%)</label>
                                <input v-model.number="commForm.generation_1_percent" type="number" step="0.0001" min="0" max="0.5" required class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Gen 2 Rate (0.03 = 3%)</label>
                                <input v-model.number="commForm.generation_2_percent" type="number" step="0.0001" min="0" max="0.5" required class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Gen 3 Rate (0.01 = 1%)</label>
                                <input v-model.number="commForm.generation_3_percent" type="number" step="0.0001" min="0" max="0.5" required class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Holding Period (Days)</label>
                                <input v-model.number="commForm.holding_period_days" type="number" min="0" max="365" required class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Audit Change Reason</label>
                                <input v-model="commForm.change_reason" type="text" required placeholder="Reason for updating rates..." class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                        </div>
                        <button type="submit" :disabled="commForm.processing" class="py-2.5 px-5 bg-indigo-600 text-white text-xs font-bold rounded-lg hover:bg-indigo-500 transition">
                            Publish New Commission Version
                        </button>
                    </form>

                    <!-- Commission Version History Table -->
                    <div class="overflow-x-auto border-t border-gray-100 pt-6">
                        <h4 class="text-xs font-bold text-gray-700 uppercase mb-3">Version History</h4>
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase font-semibold">
                                <tr>
                                    <th class="px-4 py-2">Ver</th>
                                    <th class="px-4 py-2">Name</th>
                                    <th class="px-4 py-2">Gen 1 / 2 / 3</th>
                                    <th class="px-4 py-2">Hold Days</th>
                                    <th class="px-4 py-2">Status</th>
                                    <th class="px-4 py-2">Effective From</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="c in commissionConfigs" :key="c.id">
                                    <td class="px-4 py-3 font-mono font-bold">v{{ c.version }}</td>
                                    <td class="px-4 py-3 font-semibold">{{ c.name }}</td>
                                    <td class="px-4 py-3">{{ (Number(c.generation_1_percent)*100).toFixed(1) }}% / {{ (Number(c.generation_2_percent)*100).toFixed(1) }}% / {{ (Number(c.generation_3_percent)*100).toFixed(1) }}%</td>
                                    <td class="px-4 py-3">{{ c.holding_period_days }} days</td>
                                    <td class="px-4 py-3">
                                        <span :class="c.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600'" class="px-2 py-0.5 rounded text-[11px] font-bold">
                                            {{ c.is_active ? 'Active' : 'Archived' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-gray-500">{{ new Date(c.effective_from).toLocaleDateString() }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- SECTION 2: Withdrawal Configuration -->
                <div class="bg-white p-6 sm:p-8 rounded-2xl shadow-sm border border-gray-100">
                    <div class="border-b border-gray-100 pb-4 mb-6">
                        <h3 class="text-base font-bold text-gray-900">Publish New NGN Withdrawal Policy</h3>
                        <p class="text-xs text-gray-500">Configure NGN monthly caps, minimum thresholds, and dual flat + percentage fee schedules.</p>
                    </div>

                    <form @submit.prevent="submitWithdrawalConfig" class="space-y-4 max-w-2xl mb-8">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Target Currency</label>
                                <input
                                    type="text"
                                    value="NGN - Nigerian Naira (₦)"
                                    readonly
                                    class="w-full text-xs rounded-lg border-gray-300 bg-gray-50 text-gray-700 font-semibold"
                                />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Min. Withdrawal</label>
                                <input v-model.number="withdrForm.min_withdrawal_amount" type="number" step="0.01" min="0" required class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Monthly Limit</label>
                                <input v-model.number="withdrForm.monthly_withdrawal_limit" type="number" step="0.01" min="0" required class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Flat Fee</label>
                                <input v-model.number="withdrForm.flat_fee" type="number" step="0.01" min="0" class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Percentage Fee (0.01 = 1%)</label>
                                <input v-model.number="withdrForm.percentage_fee_rate" type="number" step="0.0001" min="0" max="0.2" class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Audit Change Reason</label>
                                <input v-model="withdrForm.change_reason" type="text" required placeholder="Reason for update..." class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                        </div>
                        <button type="submit" :disabled="withdrForm.processing" class="py-2.5 px-5 bg-indigo-600 text-white text-xs font-bold rounded-lg hover:bg-indigo-500 transition">
                            Publish Withdrawal Policy
                        </button>
                    </form>

                    <!-- Withdrawal Version History Table -->
                    <div class="overflow-x-auto border-t border-gray-100 pt-6">
                        <h4 class="text-xs font-bold text-gray-700 uppercase mb-3">Withdrawal Policy Versions</h4>
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase font-semibold">
                                <tr>
                                    <th class="px-4 py-2">Currency</th>
                                    <th class="px-4 py-2">Ver</th>
                                    <th class="px-4 py-2">Min Amount</th>
                                    <th class="px-4 py-2">Monthly Limit</th>
                                    <th class="px-4 py-2">Fee (Flat + %)</th>
                                    <th class="px-4 py-2">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="w in withdrawalConfigs" :key="w.id">
                                    <td class="px-4 py-3 font-bold">{{ w.currency }}</td>
                                    <td class="px-4 py-3 font-mono">v{{ w.version }}</td>
                                    <td class="px-4 py-3">{{ Number(w.min_withdrawal_amount).toLocaleString() }}</td>
                                    <td class="px-4 py-3">{{ Number(w.monthly_withdrawal_limit).toLocaleString() }}</td>
                                    <td class="px-4 py-3">{{ Number(w.flat_fee).toFixed(2) }} + {{ (Number(w.percentage_fee_rate)*100).toFixed(2) }}%</td>
                                    <td class="px-4 py-3">
                                        <span :class="w.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600'" class="px-2 py-0.5 rounded text-[11px] font-bold">
                                            {{ w.is_active ? 'Active' : 'Archived' }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
