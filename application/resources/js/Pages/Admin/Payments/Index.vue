<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import KpiStat from '@/Components/KpiStat.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import StepperModal from '@/Components/StepperModal.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    payments: Object,
    instalments: {
        type: Object,
        default: () => ({ data: [] }),
    },
    instalmentSummary: {
        type: Object,
        default: () => ({
            total_amount: 0,
            total_paid: 0,
            outstanding_balance: 0,
            overdue_amount: 0,
            overdue_count: 0,
        }),
    },
    filters: {
        type: Object,
        default: () => ({
            tab: 'offline',
            instalment_status: 'all',
        }),
    },
});

const activeTab = ref(props.filters?.tab === 'instalments' ? 'instalments' : 'offline');

const selectedInstalmentUuids = ref([]);
const bulkModalOpen = ref(false);
const bulkForm = useForm({
    instalment_uuids: [],
    due_date: '',
    status: '',
    notes: '',
});

const eligibleInstalmentUuids = computed(() => {
    return (props.instalments?.data || [])
        .filter((inst) => inst.effective_status !== 'paid')
        .map((inst) => inst.uuid);
});

const allEligibleSelected = computed(() => {
    return eligibleInstalmentUuids.value.length > 0
        && eligibleInstalmentUuids.value.every((uuid) => selectedInstalmentUuids.value.includes(uuid));
});

const toggleSelectAllEligible = () => {
    if (allEligibleSelected.value) {
        selectedInstalmentUuids.value = [];
    } else {
        selectedInstalmentUuids.value = [...eligibleInstalmentUuids.value];
    }
};

const openBulkModal = () => {
    bulkForm.instalment_uuids = [...selectedInstalmentUuids.value];
    bulkForm.due_date = '';
    bulkForm.status = '';
    bulkForm.notes = '';
    bulkForm.clearErrors();
    bulkModalOpen.value = true;
};

const submitBulkUpdate = () => {
    bulkForm.instalment_uuids = [...selectedInstalmentUuids.value];
    bulkForm.patch(route('admin.instalments.bulk_update'), {
        onSuccess: () => {
            bulkModalOpen.value = false;
            selectedInstalmentUuids.value = [];
        },
    });
};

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

const switchTab = (tab) => {
    activeTab.value = tab;
    router.get(
        route('admin.payments.index'),
        {
            tab,
            instalment_status: props.filters?.instalment_status || 'all',
        },
        { preserveState: true, replace: true }
    );
};

const filterInstalments = (status) => {
    router.get(
        route('admin.payments.index'),
        {
            tab: 'instalments',
            instalment_status: status,
        },
        { preserveState: true, replace: true }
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
</script>

<template>
    <Head title="Admin - Payment Verification & Instalment Monitoring" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                        Admin: Payment Verification &amp; Instalment Monitoring
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Verify offline bank transfers and oversee investor instalment schedules, balances, and arrears.
                    </p>
                </div>
                <div class="flex items-center gap-1.5 bg-white p-1 rounded-xl border border-slate-200 shadow-sm">
                    <button
                        type="button"
                        @click="switchTab('offline')"
                        :class="[
                            activeTab === 'offline'
                                ? 'bg-slate-900 text-white'
                                : 'text-slate-600 hover:bg-slate-100',
                            'px-3.5 py-1.5 rounded-lg text-xs font-bold transition'
                        ]"
                    >
                        Offline Bank Transfers
                    </button>
                    <button
                        type="button"
                        @click="switchTab('instalments')"
                        :class="[
                            activeTab === 'instalments'
                                ? 'bg-slate-900 text-white'
                                : 'text-slate-600 hover:bg-slate-100',
                            'px-3.5 py-1.5 rounded-lg text-xs font-bold transition'
                        ]"
                    >
                        Instalment Schedules
                        <span
                            v-if="instalmentSummary.overdue_count > 0"
                            class="ml-1.5 px-1.5 py-0.5 rounded-full bg-rose-500 text-white text-[10px]"
                        >
                            {{ instalmentSummary.overdue_count }}
                        </span>
                    </button>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <div v-if="$page.props.flash?.success" class="p-4 bg-emerald-50 text-emerald-800 rounded-xl text-xs font-semibold">
                    {{ $page.props.flash.success }}
                </div>
                <div v-if="$page.props.errors && Object.keys($page.props.errors).length > 0" class="p-4 bg-red-50 text-red-800 rounded-xl text-xs font-semibold">
                    <ul class="list-disc pl-5 space-y-1">
                        <li v-for="(err, key) in $page.props.errors" :key="key">{{ err }}</li>
                    </ul>
                </div>

                <!-- Tab 1: Offline Bank Transfers -->
                <div v-if="activeTab === 'offline'" class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Submitted Bank Wire Transfers</h3>
                        <p class="text-xs text-gray-500">Verify remitted funds and uploaded proof receipts against company NGN bank accounts prior to approving settlement</p>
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
                                    <td class="px-6 py-4">
                                        <div class="font-semibold text-gray-900">{{ p.investment?.property?.title }}</div>
                                        <span
                                            v-if="p.instalment"
                                            class="inline-block mt-1 px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 font-bold text-[10px]"
                                        >
                                            Instalment #{{ p.instalment.instalment_number }}
                                        </span>
                                    </td>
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

                <!-- Tab 2: Instalment Monitoring -->
                <div v-else class="space-y-6">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <KpiStat
                            label="Total Scheduled"
                            :value="Number(instalmentSummary.total_amount || 0)"
                            currency="₦"
                            variant="default"
                        />
                        <KpiStat
                            label="Total Collected"
                            :value="Number(instalmentSummary.total_paid || 0)"
                            currency="₦"
                            variant="emerald"
                        />
                        <KpiStat
                            label="Outstanding Balance"
                            :value="Number(instalmentSummary.outstanding_balance || 0)"
                            currency="₦"
                            variant="blue"
                        />
                        <KpiStat
                            label="Overdue Arrears"
                            :value="Number(instalmentSummary.overdue_amount || 0)"
                            currency="₦"
                            :subtext="`${instalmentSummary.overdue_count || 0} overdue`"
                            variant="rose"
                        />
                    </div>

                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                        <div class="p-6 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <h3 class="text-base font-bold text-gray-900">Investor Instalment Oversight</h3>
                                <p class="text-xs text-gray-500">Monitor scheduled dues, outstanding balances, and overdue accounts across investments.</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    v-if="selectedInstalmentUuids.length > 0"
                                    type="button"
                                    @click="openBulkModal"
                                    class="px-3.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition shadow-sm"
                                >
                                    Bulk Update ({{ selectedInstalmentUuids.length }})
                                </button>
                                <button
                                    v-for="statusKey in ['all', 'pending', 'overdue', 'paid']"
                                    :key="statusKey"
                                    type="button"
                                    @click="filterInstalments(statusKey)"
                                    :class="[
                                        (filters?.instalment_status || 'all') === statusKey
                                            ? 'bg-blue-600 text-white'
                                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200',
                                        'px-3 py-1.5 rounded-lg text-xs font-bold capitalize transition'
                                    ]"
                                >
                                    {{ statusKey }}
                                </button>
                            </div>
                        </div>

                        <div v-if="instalments.data?.length > 0" class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider font-semibold border-b border-gray-100">
                                    <tr>
                                        <th class="px-4 py-3 w-10 text-center">
                                            <input
                                                type="checkbox"
                                                :checked="allEligibleSelected"
                                                :disabled="eligibleInstalmentUuids.length === 0"
                                                @change="toggleSelectAllEligible"
                                                class="rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                            />
                                        </th>
                                        <th class="px-6 py-3">Investor</th>
                                        <th class="px-6 py-3">Property</th>
                                        <th class="px-6 py-3 text-center">Instalment</th>
                                        <th class="px-6 py-3 text-right">Due</th>
                                        <th class="px-6 py-3 text-right">Paid</th>
                                        <th class="px-6 py-3 text-right">Outstanding</th>
                                        <th class="px-6 py-3">Due Date</th>
                                        <th class="px-6 py-3 text-center">Status</th>
                                        <th class="px-6 py-3 text-center">Latest Payment</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="inst in instalments.data" :key="inst.uuid" class="hover:bg-gray-50">
                                        <td class="px-4 py-4 text-center">
                                            <input
                                                v-model="selectedInstalmentUuids"
                                                type="checkbox"
                                                :value="inst.uuid"
                                                :disabled="inst.effective_status === 'paid'"
                                                class="rounded border-slate-300 text-blue-600 focus:ring-blue-500 disabled:opacity-40"
                                            />
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="font-bold text-gray-900">{{ inst.investment?.user?.name }}</div>
                                            <div class="text-gray-400 text-[11px]">{{ inst.investment?.user?.email }}</div>
                                        </td>
                                        <td class="px-6 py-4 font-semibold text-gray-900">
                                            {{ inst.investment?.property?.title }}
                                        </td>
                                        <td class="px-6 py-4 text-center font-mono font-bold">
                                            #{{ inst.instalment_number }}
                                        </td>
                                        <td class="px-6 py-4 text-right font-mono font-semibold text-gray-900">
                                            {{ formatMoney(inst.amount_due, inst.currency) }}
                                        </td>
                                        <td class="px-6 py-4 text-right font-mono font-semibold text-emerald-700">
                                            {{ formatMoney(inst.amount_paid, inst.currency) }}
                                        </td>
                                        <td class="px-6 py-4 text-right font-mono font-bold text-gray-900">
                                            {{ formatMoney(inst.remaining_balance, inst.currency) }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap" :class="inst.is_overdue ? 'text-rose-600 font-bold' : 'text-gray-600'">
                                            {{ formatDate(inst.due_date) }}
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <StatusBadge :status="inst.effective_status" size="sm" />
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <StatusBadge v-if="inst.latest_payment" :status="inst.latest_payment.status" size="sm" />
                                            <span v-else class="text-gray-400 italic">None</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-else class="text-center py-12 text-gray-400 text-xs">
                            No instalment records match this filter.
                        </div>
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
        <StepperModal
            :show="bulkModalOpen"
            title="Bulk Update Instalment Schedules"
            :subtitle="`${selectedInstalmentUuids.length} unpaid instalment(s) selected`"
            @close="bulkModalOpen = false"
        >
            <form @submit.prevent="submitBulkUpdate" class="space-y-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">New Due Date (optional)</label>
                    <input
                        v-model="bulkForm.due_date"
                        type="date"
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-blue-500 focus:ring-blue-500"
                    />
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">New Status (optional)</label>
                    <select
                        v-model="bulkForm.status"
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-blue-500 focus:ring-blue-500"
                    >
                        <option value="">Keep existing status</option>
                        <option value="pending">Pending</option>
                        <option value="overdue">Overdue</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Audit Notes (optional)</label>
                    <textarea
                        v-model="bulkForm.notes"
                        rows="3"
                        placeholder="Reason for schedule adjustment..."
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-blue-500 focus:ring-blue-500"
                    ></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        @click="bulkModalOpen = false"
                        class="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 font-semibold"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="bulkForm.processing"
                        class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold disabled:opacity-50"
                    >
                        {{ bulkForm.processing ? 'Updating...' : 'Apply Bulk Update' }}
                    </button>
                </div>
            </form>
        </StepperModal>
    </AuthenticatedLayout>
</template>
