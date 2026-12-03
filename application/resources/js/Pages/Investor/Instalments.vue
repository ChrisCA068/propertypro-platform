<script setup>
import { computed } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import KpiStat from '@/Components/KpiStat.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link, router } from '@inertiajs/vue3';

const props = defineProps({
    instalments: {
        type: Array,
        default: () => [],
    },
    summary: {
        type: Object,
        default: () => ({
            total_amount: 0,
            total_paid: 0,
            outstanding_balance: 0,
            overdue_amount: 0,
            overdue_count: 0,
            pending_count: 0,
            paid_count: 0,
            total_count: 0,
            next_payment_due: null,
        }),
    },
    paymentHistory: {
        type: Array,
        default: () => [],
    },
    activeFilter: {
        type: String,
        default: 'all',
    },
});

const filterTabs = [
    { key: 'all', label: 'All' },
    { key: 'upcoming', label: 'Upcoming' },
    { key: 'pending', label: 'Pending' },
    { key: 'paid', label: 'Paid' },
    { key: 'overdue', label: 'Overdue' },
];

const applyFilter = (status) => {
    router.get(
        route('investor.instalments'),
        status === 'all' ? {} : { status },
        { preserveState: true, preserveScroll: true, replace: true }
    );
};

const formatMoney = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: curr || 'NGN',
        maximumFractionDigits: 2,
    }).format(Number(val || 0));
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    return new Date(dateStr).toLocaleDateString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
};

const hasPendingOfflinePayment = (instalment) => {
    return (instalment.payments || []).some((p) => p.status === 'pending_verification');
};

const latestAttempt = (instalment) => {
    return (instalment.payments || [])[0] || null;
};

const isPayable = (instalment) => {
    return (
        ['pending', 'partially_paid', 'overdue'].includes(instalment.effective_status)
        && Number(instalment.remaining_balance || 0) > 0
        && !hasPendingOfflinePayment(instalment)
    );
};

const nextDueDisplay = computed(() => {
    if (!props.summary?.next_payment_due) {
        return 0;
    }
    return Number(props.summary.next_payment_due.amount || 0);
});

const nextDueSubtext = computed(() => {
    if (!props.summary?.next_payment_due) {
        return 'No pending dues';
    }
    const due = formatDate(props.summary.next_payment_due.due_date);
    return `Due ${due}`;
});

const scheduleColumns = [
    { label: 'Property / Plan', align: 'left' },
    { label: 'Instalment', align: 'center' },
    { label: 'Amount Due', align: 'right' },
    { label: 'Amount Paid', align: 'right' },
    { label: 'Balance', align: 'right' },
    { label: 'Due Date', align: 'left' },
    { label: 'Paid Date', align: 'left' },
    { label: 'Status', align: 'center' },
    { label: 'Action', align: 'right' },
];

const historyColumns = [
    { label: 'Property & Instalment', align: 'left' },
    { label: 'Rail', align: 'center' },
    { label: 'Reference', align: 'left' },
    { label: 'Amount', align: 'right' },
    { label: 'Verification Status', align: 'center' },
    { label: 'Submitted', align: 'right' },
];
</script>

<template>
    <Head title="Instalment Plans & Payment Schedule" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Instalment Plans &amp; Schedules</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Monitor upcoming dues, overdue balances, and complete verified instalment settlements.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <Link
                        :href="route('investor.portfolio')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition shadow-sm"
                    >
                        &larr; Portfolio &amp; Wallets
                    </Link>
                    <Link
                        :href="route('properties.index')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition shadow-sm shadow-blue-500/20"
                    >
                        Explore Properties
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- 5 Summary KPI Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                    <KpiStat
                        label="Total Instalment Amount"
                        :value="Number(summary.total_amount || 0)"
                        currency="₦"
                        :subtext="`${summary.total_count || 0} scheduled`"
                        variant="default"
                    />
                    <KpiStat
                        label="Total Amount Paid"
                        :value="Number(summary.total_paid || 0)"
                        currency="₦"
                        :subtext="`${summary.paid_count || 0} settled`"
                        variant="emerald"
                    />
                    <KpiStat
                        label="Outstanding Balance"
                        :value="Number(summary.outstanding_balance || 0)"
                        currency="₦"
                        :subtext="`${summary.pending_count || 0} active pending`"
                        variant="blue"
                    />
                    <KpiStat
                        label="Next Payment Due"
                        :value="nextDueDisplay"
                        currency="₦"
                        :subtext="nextDueSubtext"
                        variant="amber"
                    />
                    <KpiStat
                        label="Overdue Amount"
                        :value="Number(summary.overdue_amount || 0)"
                        currency="₦"
                        :subtext="`${summary.overdue_count || 0} overdue`"
                        variant="rose"
                    />
                </div>

                <!-- Filter Bar + Instalment Schedule Table -->
                <div class="space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Instalment Schedule</h2>
                            <p class="text-xs text-slate-500">Each settlement clears via verified Paystack or reviewed bank transfer before ledger posting.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 bg-white p-1 rounded-xl border border-slate-200 shadow-sm">
                            <button
                                v-for="tab in filterTabs"
                                :key="tab.key"
                                type="button"
                                @click="applyFilter(tab.key)"
                                :class="[
                                    activeFilter === tab.key
                                        ? 'bg-blue-600 text-white shadow-sm'
                                        : 'text-slate-600 hover:bg-slate-100',
                                    'px-3 py-1.5 rounded-lg text-xs font-bold transition'
                                ]"
                            >
                                {{ tab.label }}
                            </button>
                        </div>
                    </div>

                    <DataTable
                        :columns="scheduleColumns"
                        :itemsCount="instalments.length"
                        emptyTitle="No matching instalments"
                        emptyMessage="You do not have any instalment schedules matching the selected filter."
                    >
                        <tr
                            v-for="item in instalments"
                            :key="item.uuid"
                            class="hover:bg-slate-50/80 transition-colors"
                        >
                            <td class="px-6 py-4">
                                <div class="font-bold text-slate-900">
                                    {{ item.investment?.property?.title || 'Investment Plan' }}
                                </div>
                                <div class="text-[11px] text-slate-500">
                                    {{ item.investment?.units_count || 1 }} unit(s) &bull; Total {{ formatMoney(item.investment?.total_amount, item.currency) }}
                                </div>
                            </td>
                            <td class="px-6 py-4 text-center font-mono font-bold text-slate-700">
                                #{{ item.instalment_number }}
                            </td>
                            <td class="px-6 py-4 text-right font-mono font-semibold text-slate-900">
                                {{ formatMoney(item.amount_due, item.currency) }}
                            </td>
                            <td class="px-6 py-4 text-right font-mono font-semibold text-emerald-700">
                                {{ formatMoney(item.amount_paid, item.currency) }}
                            </td>
                            <td class="px-6 py-4 text-right font-mono font-bold text-slate-900">
                                {{ formatMoney(item.remaining_balance, item.currency) }}
                            </td>
                            <td class="px-6 py-4 text-slate-600 whitespace-nowrap">
                                <span :class="item.is_overdue ? 'text-rose-600 font-bold' : ''">
                                    {{ formatDate(item.due_date) }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-slate-600 whitespace-nowrap">
                                {{ formatDate(item.paid_at) }}
                            </td>
                            <td class="px-6 py-4 text-center">
                                <div class="flex flex-col items-center gap-1">
                                    <StatusBadge
                                        :status="item.effective_status"
                                        :pulse="item.effective_status === 'overdue'"
                                        size="sm"
                                    />
                                    <span
                                        v-if="hasPendingOfflinePayment(item)"
                                        class="text-[10px] font-bold text-amber-700 bg-amber-50 px-2 py-0.5 rounded-full border border-amber-200"
                                    >
                                        Awaiting Verification
                                    </span>
                                    <span
                                        v-else-if="latestAttempt(item)?.status === 'rejected' && item.effective_status !== 'paid'"
                                        class="text-[10px] font-semibold text-rose-600"
                                    >
                                        Previous proof rejected
                                    </span>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-right whitespace-nowrap">
                                <Link
                                    v-if="isPayable(item)"
                                    :href="route('investor.instalments.show', item.uuid)"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white font-bold text-[11px] transition shadow-sm"
                                >
                                    Pay {{ formatMoney(item.remaining_balance, item.currency) }}
                                </Link>
                                <Link
                                    v-else-if="hasPendingOfflinePayment(item)"
                                    :href="route('investor.instalments.show', item.uuid)"
                                    class="inline-flex items-center px-3 py-1.5 rounded-lg bg-amber-50 text-amber-700 hover:bg-amber-100 font-bold text-[11px] border border-amber-200 transition"
                                >
                                    View Pending Proof
                                </Link>
                                <Link
                                    v-else
                                    :href="route('investor.instalments.show', item.uuid)"
                                    class="inline-flex items-center px-3 py-1.5 rounded-lg bg-slate-100 text-slate-600 hover:bg-slate-200 font-bold text-[11px] transition"
                                >
                                    Receipt &amp; Details
                                </Link>
                            </td>
                        </tr>
                    </DataTable>
                </div>

                <!-- Payment Confirmation & History -->
                <div class="space-y-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Instalment Payment History</h2>
                        <p class="text-xs text-slate-500">Recent online gateway transactions and bank transfer submissions linked to your instalments.</p>
                    </div>

                    <DataTable
                        :columns="historyColumns"
                        :itemsCount="paymentHistory.length"
                        emptyTitle="No instalment payments yet"
                        emptyMessage="Submitted online and bank transfer instalment payments will appear here once initiated."
                    >
                        <tr
                            v-for="payment in paymentHistory"
                            :key="payment.uuid"
                            class="hover:bg-slate-50/80 transition-colors"
                        >
                            <td class="px-6 py-4">
                                <div class="font-bold text-slate-900">
                                    {{ payment.instalment?.investment?.property?.title || 'Investment Asset' }}
                                </div>
                                <div class="text-[11px] text-slate-500">
                                    Instalment #{{ payment.instalment?.instalment_number || '—' }}
                                </div>
                            </td>
                            <td class="px-6 py-4 text-center uppercase font-bold text-[11px] text-slate-600">
                                {{ payment.method === 'paystack' ? 'Paystack' : 'Bank Transfer' }}
                            </td>
                            <td class="px-6 py-4 font-mono text-[11px] text-slate-600">
                                {{ payment.paystack_reference || payment.bank_reference || '—' }}
                            </td>
                            <td class="px-6 py-4 text-right font-mono font-bold text-slate-900">
                                {{ formatMoney(payment.amount, payment.currency) }}
                            </td>
                            <td class="px-6 py-4 text-center">
                                <StatusBadge :status="payment.status" size="sm" />
                                <div v-if="payment.reviewer_notes" class="text-[10px] text-slate-500 mt-1">
                                    {{ payment.reviewer_notes }}
                                </div>
                            </td>
                            <td class="px-6 py-4 text-right text-slate-500 whitespace-nowrap">
                                {{ formatDate(payment.created_at) }}
                            </td>
                        </tr>
                    </DataTable>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
