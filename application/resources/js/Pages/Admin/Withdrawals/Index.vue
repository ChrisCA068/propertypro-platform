<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StepperModal from '@/Components/StepperModal.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    withdrawals: Object,
});

const reviewForm = useForm({
    approved: true,
    rejection_reason: '',
    payout_reference: '',
});

const modalOpen = ref(false);
const selectedWithdrawal = ref(null);
const modalApproved = ref(true);

const openReviewModal = (withdrawal, approved) => {
    selectedWithdrawal.value = withdrawal;
    modalApproved.value = approved;
    reviewForm.approved = approved;
    reviewForm.payout_reference = approved ? `WIRE-${Date.now()}` : '';
    reviewForm.rejection_reason = '';
    reviewForm.clearErrors();
    modalOpen.value = true;
};

const submitReview = () => {
    if (!selectedWithdrawal.value) return;
    reviewForm.approved = modalApproved.value;
    reviewForm.patch(route('admin.withdrawals.update', selectedWithdrawal.value.id), {
        onSuccess: () => {
            modalOpen.value = false;
            selectedWithdrawal.value = null;
        },
    });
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
                <div v-if="$page.props.errors && Object.keys($page.props.errors).length > 0" class="mb-6 p-4 bg-red-50 text-red-800 rounded-xl text-xs font-semibold">
                    <ul class="list-disc pl-5 space-y-1">
                        <li v-for="(err, key) in $page.props.errors" :key="key">{{ err }}</li>
                    </ul>
                </div>

                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Pending User Withdrawals (NGN)</h3>
                        <p class="text-xs text-gray-500">Verify destination bank details and authorize disbursements. Approved requests execute ledger settlement; rejections refund user balance immediately.</p>
                    </div>

                    <div v-if="withdrawals.data?.length > 0" class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider font-semibold border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-3">User</th>
                                    <th class="px-6 py-3">Gross Request</th>
                                    <th class="px-6 py-3">Fee Deducted</th>
                                    <th class="px-6 py-3">Net Payout</th>
                                    <th class="px-6 py-3">Destination Bank</th>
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
                                    <td class="px-6 py-4 font-bold text-gray-900">₦{{ Number(w.requested_amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4 text-gray-400">₦{{ Number(w.fee_amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4 font-black text-emerald-600">₦{{ Number(w.net_payout_amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4">
                                        <div class="font-mono text-[11px] uppercase text-gray-700">{{ w.payout_method }}</div>
                                        <div v-if="w.payout_details" class="text-[11px] text-gray-500">
                                            {{ w.payout_details.bank_name || w.payout_details.bank || '—' }} &bull;
                                            <span class="font-mono">{{ w.payout_details.account_number || w.payout_details.account || '—' }}</span>
                                        </div>
                                    </td>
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
                                                type="button"
                                                @click="openReviewModal(w, true)"
                                                class="px-3 py-1 bg-emerald-600 text-white rounded text-xs font-bold hover:bg-emerald-500"
                                            >
                                                Authorize Payout
                                            </button>
                                            <button
                                                type="button"
                                                @click="openReviewModal(w, false)"
                                                class="px-3 py-1 bg-red-600 text-white rounded text-xs font-bold hover:bg-red-500"
                                            >
                                                Reject &amp; Refund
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

        <StepperModal
            :show="modalOpen"
            :title="modalApproved ? 'Authorize NGN Disbursement' : 'Reject & Refund Withdrawal'"
            :subtitle="selectedWithdrawal ? `${selectedWithdrawal.user?.name} • Net ₦${Number(selectedWithdrawal.net_payout_amount || 0).toLocaleString()}` : ''"
            @close="modalOpen = false"
        >
            <div v-if="selectedWithdrawal?.payout_details" class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1">
                <div class="font-bold text-slate-800">Beneficiary Bank Details</div>
                <div>Bank: <span class="font-semibold">{{ selectedWithdrawal.payout_details.bank_name || '—' }}</span></div>
                <div>Account Name: <span class="font-semibold">{{ selectedWithdrawal.payout_details.account_name || '—' }}</span></div>
                <div>Account Number: <span class="font-mono font-bold">{{ selectedWithdrawal.payout_details.account_number || '—' }}</span></div>
                <div v-if="selectedWithdrawal.payout_details.routing_or_swift">Code/SWIFT: <span class="font-mono">{{ selectedWithdrawal.payout_details.routing_or_swift }}</span></div>
            </div>

            <form @submit.prevent="submitReview" class="space-y-4 text-xs mt-3">
                <div v-if="modalApproved">
                    <label class="block font-bold text-slate-700 mb-1">Bank Transfer / Settlement Reference *</label>
                    <input
                        v-model="reviewForm.payout_reference"
                        type="text"
                        required
                        placeholder="e.g. NIBSS-12345678"
                        class="w-full text-xs rounded-xl border-slate-300 font-mono focus:border-blue-500 focus:ring-blue-500"
                    />
                </div>
                <div v-else>
                    <label class="block font-bold text-slate-700 mb-1">Rejection Reason *</label>
                    <textarea
                        v-model="reviewForm.rejection_reason"
                        required
                        rows="3"
                        placeholder="Explain why this withdrawal was rejected so the user can correct their details..."
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-blue-500 focus:ring-blue-500"
                    ></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        @click="modalOpen = false"
                        class="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 font-semibold"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="reviewForm.processing"
                        :class="modalApproved ? 'bg-emerald-600 hover:bg-emerald-500' : 'bg-red-600 hover:bg-red-500'"
                        class="px-4 py-2 rounded-xl text-white font-bold disabled:opacity-50"
                    >
                        {{ reviewForm.processing ? 'Processing...' : (modalApproved ? 'Confirm Payout' : 'Confirm Rejection') }}
                    </button>
                </div>
            </form>
        </StepperModal>
    </AuthenticatedLayout>
</template>
