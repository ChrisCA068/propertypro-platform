<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

defineProps({
    withdrawals: Object,
});

const reviewForm = useForm({
    approved: true,
    rejection_reason: '',
    payout_reference: '',
});

const reviewWithdrawal = (id, approved) => {
    reviewForm.approved = approved;
    if (approved) {
        reviewForm.payout_reference = prompt('Enter bank wire / disbursement reference:') || 'WIRE-' + Date.now();
        reviewForm.rejection_reason = '';
    } else {
        reviewForm.rejection_reason = prompt('Enter reason for withdrawal rejection:');
        if (!reviewForm.rejection_reason) return;
        reviewForm.payout_reference = '';
    }

    reviewForm.patch(route('admin.withdrawals.update', id));
};
</script>

<template>
    <Head title="Admin - Withdrawal Authorizations" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Admin: Withdrawal Authorizations</h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div v-if="$page.props.flash?.success" class="mb-6 p-4 bg-emerald-50 text-emerald-800 rounded-xl text-xs font-semibold">
                    {{ $page.props.flash.success }}
                </div>

                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Pending User Withdrawals</h3>
                        <p class="text-xs text-gray-500">Authorize disbursements. Approved requests execute ledger settlement; rejections refund user balance immediately.</p>
                    </div>

                    <div v-if="withdrawals.data?.length > 0" class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider font-semibold border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-3">User</th>
                                    <th class="px-6 py-3">Gross Request</th>
                                    <th class="px-6 py-3">Fee Deducted</th>
                                    <th class="px-6 py-3">Net Payout</th>
                                    <th class="px-6 py-3">Method</th>
                                    <th class="px-6 py-3">Status</th>
                                    <th class="px-6 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="w in withdrawals.data" :key="w.id" class="hover:bg-gray-50">
                                    <td class="px-6 py-4">
                                        <div class="font-bold text-gray-900">{{ w.user?.name }}</div>
                                        <div class="text-gray-400 text-[11px]">{{ w.user?.email }}</div>
                                    </td>
                                    <td class="px-6 py-4 font-bold text-gray-900">{{ w.currency }} {{ Number(w.requested_amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4 text-gray-400">{{ w.currency }} {{ Number(w.fee_amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4 font-black text-emerald-600">{{ w.currency }} {{ Number(w.net_payout_amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4 font-mono text-gray-600 uppercase">{{ w.payout_method }}</td>
                                    <td class="px-6 py-4">
                                        <span
                                            :class="{
                                                'bg-emerald-100 text-emerald-800': w.status === 'completed',
                                                'bg-amber-100 text-amber-800': w.status === 'pending_review',
                                                'bg-red-100 text-red-800': w.status === 'rejected',
                                            }"
                                            class="px-2.5 py-0.5 rounded-full text-xs font-semibold capitalize"
                                        >
                                            {{ w.status.replace('_', ' ') }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-right space-x-2">
                                        <template v-if="w.status === 'pending_review'">
                                            <button
                                                @click="reviewWithdrawal(w.id, true)"
                                                class="px-3 py-1 bg-emerald-600 text-white rounded text-xs font-bold hover:bg-emerald-500"
                                            >
                                                Authorize Payout
                                            </button>
                                            <button
                                                @click="reviewWithdrawal(w.id, false)"
                                                class="px-3 py-1 bg-red-600 text-white rounded text-xs font-bold hover:bg-red-500"
                                            >
                                                Reject & Refund
                                            </button>
                                        </template>
                                        <span v-else class="text-gray-400 italic">Settled</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="text-center py-12 text-gray-400 text-xs">
                        No pending withdrawal requests.
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
