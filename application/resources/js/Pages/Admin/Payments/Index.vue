<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StepperModal from '@/Components/StepperModal.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    payments: Object,
});

const reviewForm = useForm({
    approved: true,
    reviewer_notes: '',
});

const modalOpen = ref(false);
const selectedPayment = ref(null);
const modalApproved = ref(true);

const openReviewModal = (payment, approved) => {
    selectedPayment.value = payment;
    modalApproved.value = approved;
    reviewForm.approved = approved;
    reviewForm.reviewer_notes = approved ? 'Verified in operating bank account' : '';
    reviewForm.clearErrors();
    modalOpen.value = true;
};

const submitReview = () => {
    if (!selectedPayment.value) return;
    reviewForm.approved = modalApproved.value;
    reviewForm.patch(route('admin.payments.update', selectedPayment.value.id), {
        onSuccess: () => {
            modalOpen.value = false;
            selectedPayment.value = null;
        },
    });
};
</script>

<template>
    <Head title="Admin - Offline Payment Verification" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Admin: Offline Bank Transfer Verification</h2>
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
                        <h3 class="text-base font-bold text-gray-900">Submitted Bank Wire Transfers</h3>
                        <p class="text-xs text-gray-500">Verify remitted funds and uploaded proof receipts against company NGN bank accounts prior to approving unit allotment</p>
                    </div>

                    <div v-if="payments.data?.length > 0" class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider font-semibold border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-3">Investor</th>
                                    <th class="px-6 py-3">Property</th>
                                    <th class="px-6 py-3">Amount</th>
                                    <th class="px-6 py-3">Bank &amp; Ref</th>
                                    <th class="px-6 py-3">Receipt</th>
                                    <th class="px-6 py-3">Status</th>
                                    <th class="px-6 py-3">Date</th>
                                    <th class="px-6 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="p in payments.data" :key="p.id" class="hover:bg-gray-50">
                                    <td class="px-6 py-4">
                                        <div class="font-bold text-gray-900">{{ p.user?.name }}</div>
                                        <div class="text-gray-400 text-[11px]">{{ p.user?.email }}</div>
                                    </td>
                                    <td class="px-6 py-4 font-semibold text-gray-900">{{ p.investment?.property?.title }}</td>
                                    <td class="px-6 py-4 font-black text-gray-900">₦{{ Number(p.amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4">
                                        <div>{{ p.bank_name }} (*{{ p.account_number_last4 }})</div>
                                        <div class="font-mono text-[11px] text-gray-400">{{ p.bank_reference }}</div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <a
                                            v-if="p.has_receipt"
                                            :href="route('admin.payments.receipt', p.id)"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-100 font-bold text-[11px]"
                                        >
                                            View Receipt
                                        </a>
                                        <span v-else class="text-gray-400 italic">None</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span
                                            :class="{
                                                'bg-emerald-100 text-emerald-800': p.status === 'verified',
                                                'bg-amber-100 text-amber-800': p.status === 'pending_verification',
                                                'bg-red-100 text-red-800': p.status === 'rejected',
                                            }"
                                            class="px-2.5 py-0.5 rounded-full text-xs font-semibold capitalize"
                                        >
                                            {{ p.status.replace('_', ' ') }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-gray-500">{{ new Date(p.created_at).toLocaleDateString() }}</td>
                                    <td class="px-6 py-4 text-right space-x-2">
                                        <template v-if="p.status === 'pending_verification'">
                                            <button
                                                type="button"
                                                @click="openReviewModal(p, true)"
                                                class="px-3 py-1 bg-emerald-600 text-white rounded text-xs font-bold hover:bg-emerald-500"
                                            >
                                                Approve
                                            </button>
                                            <button
                                                type="button"
                                                @click="openReviewModal(p, false)"
                                                class="px-3 py-1 bg-red-600 text-white rounded text-xs font-bold hover:bg-red-500"
                                            >
                                                Reject
                                            </button>
                                        </template>
                                        <span v-else class="text-gray-400 italic">Resolved</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="text-center py-12 text-gray-400 text-xs">
                        No offline payments submitted for review.
                    </div>
                </div>
            </div>
        </div>

        <StepperModal
            :show="modalOpen"
            :title="modalApproved ? 'Approve Offline Payment' : 'Reject Offline Payment'"
            :subtitle="selectedPayment ? `${selectedPayment.user?.name} • ₦${Number(selectedPayment.amount || 0).toLocaleString()}` : ''"
            @close="modalOpen = false"
        >
            <form @submit.prevent="submitReview" class="space-y-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">
                        {{ modalApproved ? 'Verification Notes' : 'Rejection Reason *' }}
                    </label>
                    <textarea
                        v-model="reviewForm.reviewer_notes"
                        :required="!modalApproved"
                        rows="3"
                        :placeholder="modalApproved ? 'Bank statement trace notes...' : 'Explain why this proof of payment cannot be verified...'"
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
                        {{ reviewForm.processing ? 'Saving...' : (modalApproved ? 'Confirm Approval' : 'Confirm Rejection') }}
                    </button>
                </div>
            </form>
        </StepperModal>
    </AuthenticatedLayout>
</template>
