<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

defineProps({
    payments: Object,
});

const reviewForm = useForm({
    approved: true,
    reviewer_notes: '',
});

const reviewPayment = (paymentId, approved) => {
    const reason = approved ? 'Verified in operating bank account' : prompt('Enter reason for payment rejection:');
    if (!approved && !reason) return;

    reviewForm.approved = approved;
    reviewForm.reviewer_notes = reason;
    reviewForm.patch(route('admin.payments.update', paymentId));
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

                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Submitted Bank Wire Transfers</h3>
                        <p class="text-xs text-gray-500">Verify remitted funds against company bank accounts prior to approving unit allotment</p>
                    </div>

                    <div v-if="payments.data?.length > 0" class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider font-semibold border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-3">Investor</th>
                                    <th class="px-6 py-3">Property</th>
                                    <th class="px-6 py-3">Amount</th>
                                    <th class="px-6 py-3">Bank & Ref</th>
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
                                    <td class="px-6 py-4 font-black text-gray-900">{{ p.currency }} {{ Number(p.amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4">
                                        <div>{{ p.bank_name }} (*{{ p.account_number_last4 }})</div>
                                        <div class="font-mono text-[11px] text-gray-400">{{ p.bank_reference }}</div>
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
                                                @click="reviewPayment(p.id, true)"
                                                class="px-3 py-1 bg-emerald-600 text-white rounded text-xs font-bold hover:bg-emerald-500"
                                            >
                                                Approve
                                            </button>
                                            <button
                                                @click="reviewPayment(p.id, false)"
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
    </AuthenticatedLayout>
</template>
