<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    summary: Object,
    payments: Object,
    filters: Object,
});

const statusFilter = ref(props.filters?.status || '');

const formatCurrency = (amount, currency = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
    }).format(amount || 0);
};

const applyFilter = () => {
    router.get(route('admin.reconciliation.index'), { status: statusFilter.value }, { preserveState: true, replace: true });
};
</script>

<template>
    <Head title="Payment Reconciliation Monitor — PropertyPro" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Payment Reconciliation Monitor</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Gateway webhook settlement status, verified collections, and pending/failed payment tracking.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <select
                        v-model="statusFilter"
                        @change="applyFilter"
                        class="rounded-xl border-slate-200 text-xs px-3 py-2 focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">All Statuses</option>
                        <option value="verified">Verified</option>
                        <option value="pending">Pending</option>
                        <option value="failed">Failed</option>
                    </select>
                </div>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                    <p class="text-xs font-semibold text-slate-500">Verified Payments</p>
                    <p class="text-2xl font-black text-emerald-600 mt-1">{{ formatCurrency(summary?.verified_total) }}</p>
                    <p class="text-xs text-slate-400 mt-1">{{ summary?.verified_count || 0 }} settled transactions</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                    <p class="text-xs font-semibold text-slate-500">Pending Queue</p>
                    <p class="text-2xl font-black text-amber-600 mt-1">{{ formatCurrency(summary?.pending_total) }}</p>
                    <p class="text-xs text-slate-400 mt-1">{{ summary?.pending_count || 0 }} awaiting webhook</p>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                    <p class="text-xs font-semibold text-slate-500">Failed Attempts</p>
                    <p class="text-2xl font-black text-rose-600 mt-1">{{ summary?.failed_count || 0 }}</p>
                    <p class="text-xs text-slate-400 mt-1">Requires investor retry</p>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div v-if="!payments?.data?.length" class="p-6 text-xs text-slate-500">
                    No payment records found.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase font-semibold">
                            <tr>
                                <th class="px-6 py-3 text-left">Reference</th>
                                <th class="px-6 py-3 text-left">Investor</th>
                                <th class="px-6 py-3 text-left">Gateway</th>
                                <th class="px-6 py-3 text-right">Amount</th>
                                <th class="px-6 py-3 text-left">Status</th>
                                <th class="px-6 py-3 text-left">Created At</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            <tr v-for="pmt in payments.data" :key="pmt.id">
                                <td class="px-6 py-3.5 font-mono text-slate-900">{{ pmt.gateway_reference || pmt.uuid }}</td>
                                <td class="px-6 py-3.5">{{ pmt.user?.name || '—' }}</td>
                                <td class="px-6 py-3.5 uppercase">{{ pmt.gateway || '—' }}</td>
                                <td class="px-6 py-3.5 text-right font-semibold">{{ formatCurrency(pmt.amount, pmt.currency) }}</td>
                                <td class="px-6 py-3.5 uppercase font-semibold">{{ pmt.status }}</td>
                                <td class="px-6 py-3.5">{{ pmt.created_at }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
