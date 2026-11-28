<script setup>
import EstatePlotMap from '@/Components/EstatePlotMap.vue';
import FlashBanner from '@/Components/FlashBanner.vue';
import InputError from '@/Components/InputError.vue';
import Modal from '@/Components/Modal.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Banknote, CheckCircle2, Grid3x3, History, Lock, Plus, RotateCcw, ShieldAlert } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    property: Object,
    plots: Array,
    logs: Array,
    statuses: Array,
});

const showBatchForm = ref(false);
const showSingleForm = ref(false);
const activePlotUuid = ref(props.plots?.[0]?.uuid || '');
const pendingConfirmation = ref(null);
const actionError = ref('');

const availablePhases = computed(() => props.property.estate?.phases || []);

const singleForm = useForm({
    estate_phase_id: props.property.estate_phase_id || '',
    plot_number: '',
    block_label: 'Block A',
    survey_reference: '',
    dimensions: '15m x 30m',
    area_sqm: 450,
    price_ngn: props.property.price_per_unit || props.property.price_total || '',
    grid_row: 1,
    grid_col: 1,
    status: 'available',
});

const batchForm = useForm({
    estate_phase_id: props.property.estate_phase_id || '',
    prefix: 'PLT-',
    start_number: 1,
    count: 6,
    columns: 4,
    start_row: 1,
    block_label: 'Block A',
    dimensions: '15m x 30m',
    area_sqm: 450,
    price_ngn: props.property.price_per_unit || props.property.price_total || '',
});

const allocateForm = useForm({
    user_id: props.plots?.[0]?.reserved_by?.id ? String(props.plots[0].reserved_by.id) : '',
    reference: '',
    notes: '',
});

const paymentForm = useForm({
    status: props.plots?.[0]?.status === 'reserved' ? 'payment_pending' : 'partially_paid',
    user_id: props.plots?.[0]?.reserved_by?.id ? String(props.plots[0].reserved_by.id) : '',
    reference: '',
    notes: '',
});

const sellForm = useForm({
    reference: '',
    notes: '',
});

const releaseForm = useForm({
    reason: '',
});

const availabilityForm = useForm({
    status: 'suspended',
    reason: '',
});

const anyActionProcessing = computed(() => (
    allocateForm.processing
    || paymentForm.processing
    || sellForm.processing
    || releaseForm.processing
    || availabilityForm.processing
));

const syncPlotForms = (plot) => {
    actionError.value = '';
    const holderId = plot?.reserved_by?.id ? String(plot.reserved_by.id) : '';
    allocateForm.clearErrors();
    allocateForm.user_id = holderId;
    allocateForm.reference = '';
    allocateForm.notes = '';

    paymentForm.clearErrors();
    paymentForm.user_id = holderId;
    paymentForm.status = plot?.status === 'payment_pending' ? 'partially_paid' : 'payment_pending';
    paymentForm.reference = '';
    paymentForm.notes = '';

    sellForm.clearErrors();
    sellForm.reference = '';
    sellForm.notes = '';

    releaseForm.clearErrors();
    releaseForm.reason = '';

    availabilityForm.clearErrors();
    availabilityForm.reason = '';
};

const handlePlotSelect = (plot) => {
    activePlotUuid.value = plot.uuid;
    pendingConfirmation.value = null;
    syncPlotForms(plot);
};

watch(
    () => props.plots,
    (newPlots) => {
        if (!newPlots?.length) {
            activePlotUuid.value = '';
            return;
        }
        const match = newPlots.find((p) => p.uuid === activePlotUuid.value) || newPlots[0];
        if (match.uuid !== activePlotUuid.value) {
            activePlotUuid.value = match.uuid;
        }
        syncPlotForms(match);
    },
    { deep: true },
);

const isValidPhaseForEstate = (phaseId) => {
    if (phaseId === '' || phaseId === null || phaseId === undefined) return true;
    const numericId = Number(phaseId);
    return availablePhases.value.some((phase) => Number(phase.id) === numericId);
};

const submitSingle = () => {
    if (!isValidPhaseForEstate(singleForm.estate_phase_id)) {
        singleForm.setError('estate_phase_id', 'Selected phase does not belong to this property estate.');
        return;
    }
    singleForm.post(route('admin.properties.plots.store', props.property.uuid), {
        preserveScroll: true,
        onSuccess: () => {
            showSingleForm.value = false;
            singleForm.reset('plot_number', 'survey_reference');
        },
    });
};

const submitBatch = () => {
    if (!isValidPhaseForEstate(batchForm.estate_phase_id)) {
        batchForm.setError('estate_phase_id', 'Selected phase does not belong to this property estate.');
        return;
    }
    batchForm.post(route('admin.properties.plots.batch', props.property.uuid), {
        preserveScroll: true,
        onSuccess: () => {
            showBatchForm.value = false;
        },
    });
};

const requestConfirmation = (type, plot, payload = {}) => {
    if (anyActionProcessing.value) return;
    actionError.value = '';
    releaseForm.clearErrors();
    availabilityForm.clearErrors();
    paymentForm.clearErrors();
    allocateForm.clearErrors();

    if (type === 'allocate') {
        const targetUserId = allocateForm.user_id || plot.reserved_by?.id || '';
        if (!targetUserId) {
            allocateForm.setError('user_id', 'Enter the allottee user ID before approving allocation.');
            return;
        }
        allocateForm.user_id = String(targetUserId);
    }

    if (type === 'payment') {
        if (!paymentForm.reference?.trim()) {
            paymentForm.setError('reference', 'Payment reference is required to record payment progress.');
            return;
        }
        paymentForm.status = payload.status;
        if (!paymentForm.user_id && plot.reserved_by?.id) {
            paymentForm.user_id = String(plot.reserved_by.id);
        }
    }

    if (type === 'availability') {
        availabilityForm.status = payload.status;
        availabilityForm.reason = '';
    }

    if (type === 'release') {
        releaseForm.reason = '';
    }

    pendingConfirmation.value = { type, plot, payload };
};

const closeConfirmation = () => {
    if (anyActionProcessing.value) return;
    pendingConfirmation.value = null;
};

const executeConfirmedAction = () => {
    if (!pendingConfirmation.value || anyActionProcessing.value) return;
    const { type, plot, payload } = pendingConfirmation.value;

    if (type === 'allocate') {
        allocateForm.post(route('admin.properties.plots.allocate', [props.property.uuid, plot.uuid]), {
            preserveScroll: true,
            onSuccess: () => {
                pendingConfirmation.value = null;
                allocateForm.reset();
            },
            onError: () => {
                pendingConfirmation.value = null;
            },
        });
        return;
    }

    if (type === 'payment') {
        paymentForm.status = payload.status;
        paymentForm.post(route('admin.properties.plots.payment', [props.property.uuid, plot.uuid]), {
            preserveScroll: true,
            onSuccess: () => {
                pendingConfirmation.value = null;
                paymentForm.reset('reference', 'notes');
            },
            onError: () => {
                pendingConfirmation.value = null;
            },
        });
        return;
    }

    if (type === 'sell') {
        sellForm.post(route('admin.properties.plots.sell', [props.property.uuid, plot.uuid]), {
            preserveScroll: true,
            onSuccess: () => {
                pendingConfirmation.value = null;
                sellForm.reset();
            },
            onError: () => {
                pendingConfirmation.value = null;
            },
        });
        return;
    }

    if (type === 'release') {
        if (!releaseForm.reason?.trim()) {
            releaseForm.setError('reason', 'A release reason is required and recorded in the immutable log.');
            return;
        }
        releaseForm.post(route('admin.properties.plots.release', [props.property.uuid, plot.uuid]), {
            preserveScroll: true,
            onSuccess: () => {
                pendingConfirmation.value = null;
                releaseForm.reset();
            },
        });
        return;
    }

    if (type === 'availability') {
        if (!availabilityForm.reason?.trim()) {
            availabilityForm.setError('reason', 'A status change reason is required.');
            return;
        }
        availabilityForm.patch(route('admin.properties.plots.availability', [props.property.uuid, plot.uuid]), {
            preserveScroll: true,
            onSuccess: () => {
                pendingConfirmation.value = null;
                availabilityForm.reset('reason');
            },
        });
    }
};
</script>

<template>
    <Head :title="`Plot Inventory — ${property.title}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 class="font-bold text-xl text-slate-900 leading-tight flex items-center gap-2">
                        <Grid3x3 class="h-5 w-5 text-blue-600" aria-hidden="true" />
                        Plot Inventory: {{ property.title }}
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">Manage plot parcels, visual grid layout, reservations, approvals, and immutable allocation logs</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="route('admin.properties.edit', property.uuid)"
                        class="px-3 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-xl hover:bg-slate-50"
                    >
                        &larr; Back to Property
                    </Link>
                    <button
                        type="button"
                        @click="showSingleForm = !showSingleForm"
                        class="px-3.5 py-2 text-xs font-bold text-slate-800 bg-slate-100 hover:bg-slate-200 rounded-xl flex items-center gap-1"
                    >
                        <Plus class="h-3.5 w-3.5" aria-hidden="true" /> Add Plot
                    </button>
                    <button
                        type="button"
                        @click="showBatchForm = !showBatchForm"
                        class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl flex items-center gap-1.5 shadow-sm"
                    >
                        <Grid3x3 class="h-3.5 w-3.5" aria-hidden="true" /> Batch Generate Plots
                    </button>
                </div>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <FlashBanner
                :include-flash="false"
                :error-keys="['plot', 'user_id', 'reference', 'reason', 'estate_phase_id']"
                :local-warning="actionError"
                @dismiss-warning="actionError = ''"
            />

            <!-- Batch Generator Form -->
            <div v-if="showBatchForm" class="bg-white rounded-2xl border border-blue-200 p-6 shadow-sm space-y-4">
                <h3 class="text-sm font-bold text-slate-900">Batch Plot Generator</h3>
                <form @submit.prevent="submitBatch" class="grid grid-cols-2 md:grid-cols-4 gap-4 text-xs">
                    <div>
                        <label for="batch-phase" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Estate Phase</label>
                        <select id="batch-phase" v-model="batchForm.estate_phase_id" class="w-full text-xs rounded-xl border-slate-200">
                            <option value="">Estate-Wide (No Specific Phase)</option>
                            <option v-for="ph in availablePhases" :key="ph.id" :value="ph.id">
                                {{ ph.name }} ({{ ph.code }})
                            </option>
                        </select>
                        <InputError :message="batchForm.errors.estate_phase_id" class="mt-1" />
                    </div>
                    <div>
                        <label for="batch-prefix" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Plot Prefix *</label>
                        <input id="batch-prefix" v-model="batchForm.prefix" type="text" required class="w-full text-xs rounded-xl border-slate-200 font-mono uppercase" />
                        <InputError :message="batchForm.errors.prefix" class="mt-1" />
                    </div>
                    <div>
                        <label for="batch-start" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Start # *</label>
                        <input id="batch-start" v-model.number="batchForm.start_number" type="number" min="1" required class="w-full text-xs rounded-xl border-slate-200 font-mono" />
                        <InputError :message="batchForm.errors.start_number" class="mt-1" />
                    </div>
                    <div>
                        <label for="batch-count" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Quantity *</label>
                        <input id="batch-count" v-model.number="batchForm.count" type="number" min="1" max="100" required class="w-full text-xs rounded-xl border-slate-200 font-mono" />
                        <InputError :message="batchForm.errors.count" class="mt-1" />
                    </div>
                    <div>
                        <label for="batch-cols" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Columns per Row</label>
                        <input id="batch-cols" v-model.number="batchForm.columns" type="number" min="1" max="20" class="w-full text-xs rounded-xl border-slate-200 font-mono" />
                    </div>
                    <div>
                        <label for="batch-block" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Block Label</label>
                        <input id="batch-block" v-model="batchForm.block_label" type="text" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div>
                        <label for="batch-dim" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Dimensions</label>
                        <input id="batch-dim" v-model="batchForm.dimensions" type="text" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div>
                        <label for="batch-area" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Area (sqm)</label>
                        <input id="batch-area" v-model.number="batchForm.area_sqm" type="number" step="0.01" class="w-full text-xs rounded-xl border-slate-200 font-mono" />
                    </div>
                    <div class="col-span-2 md:col-span-4">
                        <label for="batch-price" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Price (NGN) *</label>
                        <input id="batch-price" v-model.number="batchForm.price_ngn" type="number" step="0.01" required class="w-full md:w-64 text-xs rounded-xl border-slate-200 font-mono" />
                        <InputError :message="batchForm.errors.price_ngn" class="mt-1" />
                    </div>
                    <div class="col-span-2 md:col-span-4 flex justify-end gap-2">
                        <button type="button" @click="showBatchForm = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-semibold">Cancel</button>
                        <button type="submit" :disabled="batchForm.processing" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold disabled:opacity-50">
                            {{ batchForm.processing ? 'Generating...' : `Generate ${batchForm.count} Plots` }}
                        </button>
                    </div>
                </form>
            </div>

            <!-- Single Plot Form -->
            <div v-if="showSingleForm" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
                <h3 class="text-sm font-bold text-slate-900">Register Single Plot</h3>
                <form @submit.prevent="submitSingle" class="grid grid-cols-2 md:grid-cols-4 gap-4 text-xs">
                    <div>
                        <label for="single-phase" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Estate Phase</label>
                        <select id="single-phase" v-model="singleForm.estate_phase_id" class="w-full text-xs rounded-xl border-slate-200">
                            <option value="">Estate-Wide (No Specific Phase)</option>
                            <option v-for="ph in availablePhases" :key="ph.id" :value="ph.id">
                                {{ ph.name }} ({{ ph.code }})
                            </option>
                        </select>
                        <InputError :message="singleForm.errors.estate_phase_id" class="mt-1" />
                    </div>
                    <div>
                        <label for="single-number" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Plot Number *</label>
                        <input id="single-number" v-model="singleForm.plot_number" type="text" required placeholder="BLK-A-01" class="w-full text-xs rounded-xl border-slate-200 font-mono uppercase" />
                        <InputError :message="singleForm.errors.plot_number" class="mt-1" />
                    </div>
                    <div>
                        <label for="single-block" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Block Label</label>
                        <input id="single-block" v-model="singleForm.block_label" type="text" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div>
                        <label for="single-dim" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Dimensions</label>
                        <input id="single-dim" v-model="singleForm.dimensions" type="text" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div>
                        <label for="single-price" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Price (NGN) *</label>
                        <input id="single-price" v-model.number="singleForm.price_ngn" type="number" step="0.01" required class="w-full text-xs rounded-xl border-slate-200 font-mono" />
                        <InputError :message="singleForm.errors.price_ngn" class="mt-1" />
                    </div>
                    <div class="col-span-2 md:col-span-4 flex justify-end gap-2">
                        <button type="button" @click="showSingleForm = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-semibold">Cancel</button>
                        <button type="submit" :disabled="singleForm.processing" class="px-5 py-2 rounded-xl bg-slate-900 hover:bg-blue-600 text-white font-bold disabled:opacity-50">
                            {{ singleForm.processing ? 'Saving...' : 'Save Plot' }}
                        </button>
                    </div>
                </form>
            </div>

            <!-- Interactive Map + Admin Controls -->
            <EstatePlotMap v-if="plots.length > 0" :plots="plots" mode="admin" @select="handlePlotSelect">
                <template #admin-actions="{ plot }">
                    <div class="pt-3 border-t border-slate-800 space-y-3 text-xs">
                        <div class="px-3 py-2 rounded-xl bg-blue-500/10 border border-blue-500/20 text-[11px] font-semibold text-blue-200 flex items-center justify-between">
                            <span>Target Plot: <strong class="font-mono text-white">{{ plot.plot_number }}</strong></span>
                            <span class="uppercase text-[10px] text-blue-300">{{ plot.status_label }}</span>
                        </div>

                        <div v-if="plot.reserved_by" class="bg-slate-800/70 rounded-xl p-3 space-y-0.5">
                            <span class="text-[10px] uppercase font-bold text-amber-400">Reservation Holder</span>
                            <div class="font-bold text-white">{{ plot.reserved_by.name }}</div>
                            <div class="text-slate-400 text-[11px]">{{ plot.reserved_by.email }} (User #{{ plot.reserved_by.id }})</div>
                        </div>
                        <div v-if="plot.allocated_to" class="bg-blue-950/60 border border-blue-500/30 rounded-xl p-3 space-y-0.5">
                            <span class="text-[10px] uppercase font-bold text-blue-300">Official Allottee</span>
                            <div class="font-bold text-white">{{ plot.allocated_to.name }}</div>
                            <div class="text-slate-400 text-[11px]">Approved by {{ plot.approved_by_name }}</div>
                        </div>

                        <div v-if="plot.status === 'sold'" class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-200 flex items-center gap-2">
                            <Lock class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span>Sold inventory is locked against modification or release.</span>
                        </div>

                        <template v-else>
                            <!-- Payment Progress Transitions (strictly follows PlotStatus lifecycle) -->
                            <div v-if="['reserved', 'payment_pending'].includes(plot.status)" class="p-3 rounded-xl bg-slate-800/60 border border-slate-700/80 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-[10px] uppercase font-bold text-amber-300 flex items-center gap-1">
                                        <Banknote class="h-3.5 w-3.5" aria-hidden="true" /> Record Payment Progress
                                    </span>
                                </div>
                                <div>
                                    <label :for="`pay-ref-${plot.uuid}`" class="block text-[10px] uppercase font-bold text-slate-400 mb-1">Payment / Receipt Reference *</label>
                                    <input
                                        :id="`pay-ref-${plot.uuid}`"
                                        v-model="paymentForm.reference"
                                        type="text"
                                        placeholder="e.g. RCPT-2026-001"
                                        class="w-full text-xs rounded-xl bg-slate-900 border-slate-700 text-white font-mono"
                                    />
                                    <InputError :message="paymentForm.errors.reference" class="mt-1 text-rose-300" />
                                </div>
                                <div>
                                    <label :for="`pay-notes-${plot.uuid}`" class="block text-[10px] uppercase font-bold text-slate-400 mb-1">Notes (Optional)</label>
                                    <input
                                        :id="`pay-notes-${plot.uuid}`"
                                        v-model="paymentForm.notes"
                                        type="text"
                                        placeholder="Deposit or invoice verification details"
                                        class="w-full text-xs rounded-xl bg-slate-900 border-slate-700 text-white"
                                    />
                                </div>
                                <button
                                    v-if="plot.status === 'reserved'"
                                    type="button"
                                    :disabled="anyActionProcessing"
                                    @click="requestConfirmation('payment', plot, { status: 'payment_pending', label: 'Payment Pending' })"
                                    class="w-full py-2 px-3 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-bold disabled:opacity-50"
                                >
                                    {{ paymentForm.processing ? 'Updating...' : 'Mark Payment Pending' }}
                                </button>
                                <button
                                    v-if="plot.status === 'payment_pending'"
                                    type="button"
                                    :disabled="anyActionProcessing"
                                    @click="requestConfirmation('payment', plot, { status: 'partially_paid', label: 'Partially Paid' })"
                                    class="w-full py-2 px-3 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-bold disabled:opacity-50"
                                >
                                    {{ paymentForm.processing ? 'Updating...' : 'Mark Partially Paid' }}
                                </button>
                            </div>

                            <!-- Approve Allocation Form -->
                            <div v-if="['available', 'reserved', 'payment_pending', 'partially_paid'].includes(plot.status)" class="space-y-2">
                                <label :for="`alloc-user-${plot.uuid}`" class="block text-[10px] uppercase font-bold text-slate-400">
                                    Allottee User ID {{ plot.reserved_by ? `(Locked to #${plot.reserved_by.id})` : '*' }}
                                </label>
                                <div class="flex gap-2">
                                    <input
                                        :id="`alloc-user-${plot.uuid}`"
                                        v-model="allocateForm.user_id"
                                        type="number"
                                        :disabled="anyActionProcessing"
                                        :placeholder="plot.reserved_by ? `ID ${plot.reserved_by.id}` : 'User ID'"
                                        class="w-28 text-xs rounded-xl bg-slate-800 border-slate-700 text-white font-mono disabled:opacity-50"
                                    />
                                    <button
                                        type="button"
                                        @click="requestConfirmation('allocate', plot)"
                                        :disabled="anyActionProcessing"
                                        class="flex-1 py-2 px-3 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold flex items-center justify-center gap-1 disabled:opacity-50"
                                    >
                                        <CheckCircle2 class="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>{{ allocateForm.processing ? 'Allocating...' : 'Approve Allocation' }}</span>
                                    </button>
                                </div>
                                <InputError :message="allocateForm.errors.user_id" class="text-rose-300" />
                            </div>

                            <!-- Mark Sold, Release & Availability Controls -->
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    v-if="['allocated', 'partially_paid'].includes(plot.status)"
                                    type="button"
                                    :disabled="anyActionProcessing"
                                    @click="requestConfirmation('sell', plot)"
                                    class="py-2 px-3 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-bold disabled:opacity-50"
                                >
                                    {{ sellForm.processing ? 'Finalizing...' : 'Mark Sold' }}
                                </button>
                                <button
                                    v-if="['reserved', 'payment_pending', 'partially_paid', 'allocated'].includes(plot.status)"
                                    type="button"
                                    :disabled="anyActionProcessing"
                                    @click="requestConfirmation('release', plot)"
                                    class="py-2 px-3 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-bold flex items-center justify-center gap-1 disabled:opacity-50"
                                >
                                    <RotateCcw class="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>{{ releaseForm.processing ? 'Releasing...' : 'Release' }}</span>
                                </button>
                                <button
                                    v-if="plot.status === 'available'"
                                    type="button"
                                    :disabled="anyActionProcessing"
                                    @click="requestConfirmation('availability', plot, { status: 'suspended', label: 'Suspend Plot' })"
                                    class="py-2 px-3 rounded-xl bg-slate-700 hover:bg-slate-600 text-white font-semibold disabled:opacity-50"
                                >
                                    {{ availabilityForm.processing ? 'Updating...' : 'Suspend Plot' }}
                                </button>
                                <button
                                    v-if="['suspended', 'unavailable'].includes(plot.status)"
                                    type="button"
                                    :disabled="anyActionProcessing"
                                    @click="requestConfirmation('availability', plot, { status: 'available', label: 'Restore Available' })"
                                    class="py-2 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold disabled:opacity-50"
                                >
                                    {{ availabilityForm.processing ? 'Restoring...' : 'Restore Available' }}
                                </button>
                            </div>
                        </template>
                    </div>
                </template>
            </EstatePlotMap>

            <div v-else class="bg-white rounded-2xl border border-dashed border-slate-300 p-12 text-center space-y-2 text-xs text-slate-500">
                <p class="font-bold text-slate-700 text-sm">No physical plots registered on this property yet.</p>
                <p>Use <strong>Batch Generate Plots</strong> or <strong>Add Plot</strong> above to build the visual estate plot map.</p>
            </div>

            <!-- Immutable Plot Allocation History -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-2">
                    <History class="h-4 w-4 text-slate-500" aria-hidden="true" />
                    <h3 class="text-sm font-bold text-slate-900">Immutable Plot Allocation &amp; Status Audit Log</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase text-[10px] font-bold">
                            <tr>
                                <th class="py-3 px-5">Plot</th>
                                <th class="py-3 px-5">Transition</th>
                                <th class="py-3 px-5">Affected User</th>
                                <th class="py-3 px-5">Actor</th>
                                <th class="py-3 px-5">Reference</th>
                                <th class="py-3 px-5">Notes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="log in logs" :key="log.id">
                                <td class="py-3 px-5 font-mono font-bold">{{ log.plot?.plot_number }}</td>
                                <td class="py-3 px-5">
                                    <span class="text-slate-400">{{ log.from_status || 'new' }}</span> &rarr;
                                    <StatusBadge :status="log.to_status" size="sm" />
                                </td>
                                <td class="py-3 px-5">{{ log.user?.name || '—' }}</td>
                                <td class="py-3 px-5">{{ log.actor?.name || 'System' }}</td>
                                <td class="py-3 px-5 font-mono text-[11px]">{{ log.reference || '—' }}</td>
                                <td class="py-3 px-5 text-slate-600">{{ log.notes || '—' }}</td>
                            </tr>
                            <tr v-if="!logs?.length">
                                <td colspan="6" class="py-8 text-center text-slate-400">No allocation transitions logged yet.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Sensitive Admin Action Confirmation Modal -->
        <Modal :show="Boolean(pendingConfirmation)" max-width="md" @close="closeConfirmation">
            <div v-if="pendingConfirmation" class="p-6 space-y-4 text-xs">
                <div class="flex items-start gap-3">
                    <div class="h-10 w-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                        <ShieldAlert class="h-5 w-5" aria-hidden="true" />
                    </div>
                    <div class="space-y-1">
                        <h3 class="text-base font-extrabold text-slate-900">
                            <template v-if="pendingConfirmation.type === 'sell'">Confirm Permanent Sale — Plot {{ pendingConfirmation.plot.plot_number }}</template>
                            <template v-else-if="pendingConfirmation.type === 'release'">Confirm Plot Release — Plot {{ pendingConfirmation.plot.plot_number }}</template>
                            <template v-else-if="pendingConfirmation.type === 'allocate'">Confirm Allocation Approval — Plot {{ pendingConfirmation.plot.plot_number }}</template>
                            <template v-else-if="pendingConfirmation.type === 'payment'">Confirm {{ pendingConfirmation.payload.label }} — Plot {{ pendingConfirmation.plot.plot_number }}</template>
                            <template v-else>Confirm {{ pendingConfirmation.payload.label }} — Plot {{ pendingConfirmation.plot.plot_number }}</template>
                        </h3>
                        <p class="text-slate-600 leading-relaxed">
                            <template v-if="pendingConfirmation.type === 'sell'">
                                Marking Plot <strong class="font-mono">{{ pendingConfirmation.plot.plot_number }}</strong> as SOLD is permanent. Sold plots cannot be released, edited, or returned to available inventory.
                            </template>
                            <template v-else-if="pendingConfirmation.type === 'release'">
                                This releases Plot <strong class="font-mono">{{ pendingConfirmation.plot.plot_number }}</strong> from its current hold back to Available inventory and notifies watchers if configured.
                            </template>
                            <template v-else-if="pendingConfirmation.type === 'allocate'">
                                This approves official allocation of Plot <strong class="font-mono">{{ pendingConfirmation.plot.plot_number }}</strong> to User <strong class="font-mono">#{{ allocateForm.user_id }}</strong> and writes an immutable audit log entry.
                            </template>
                            <template v-else-if="pendingConfirmation.type === 'payment'">
                                This transitions Plot <strong class="font-mono">{{ pendingConfirmation.plot.plot_number }}</strong> to <strong>{{ pendingConfirmation.payload.label }}</strong> under reference <strong class="font-mono">{{ paymentForm.reference }}</strong>.
                            </template>
                            <template v-else>
                                This updates Plot <strong class="font-mono">{{ pendingConfirmation.plot.plot_number }}</strong> availability to <strong>{{ pendingConfirmation.payload.status }}</strong>.
                            </template>
                        </p>
                    </div>
                </div>

                <!-- Optional reference & notes for Sell / Allocate -->
                <div v-if="pendingConfirmation.type === 'sell'" class="space-y-3">
                    <div>
                        <label for="sell-ref" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Deed / Sale Reference (Optional)</label>
                        <input id="sell-ref" v-model="sellForm.reference" type="text" placeholder="e.g. DEED-2026-009" class="w-full text-xs rounded-xl border-slate-200 font-mono" />
                    </div>
                    <div>
                        <label for="sell-notes" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Sale Notes (Optional)</label>
                        <input id="sell-notes" v-model="sellForm.notes" type="text" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                </div>

                <div v-if="pendingConfirmation.type === 'allocate'" class="space-y-3">
                    <div>
                        <label for="alloc-ref" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Allocation Reference (Optional)</label>
                        <input id="alloc-ref" v-model="allocateForm.reference" type="text" placeholder="Auto-generated if blank" class="w-full text-xs rounded-xl border-slate-200 font-mono" />
                    </div>
                    <div>
                        <label for="alloc-notes" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Approval Notes (Optional)</label>
                        <input id="alloc-notes" v-model="allocateForm.notes" type="text" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                </div>

                <!-- Required Reason for Release -->
                <div v-if="pendingConfirmation.type === 'release'">
                    <label for="release-reason" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Administrative Release Reason *</label>
                    <textarea
                        id="release-reason"
                        v-model="releaseForm.reason"
                        rows="3"
                        required
                        placeholder="State why this reservation or allocation is being released..."
                        class="w-full text-xs rounded-xl border-slate-200"
                    />
                    <InputError :message="releaseForm.errors.reason" class="mt-1" />
                </div>

                <!-- Required Reason for Availability Toggle -->
                <div v-if="pendingConfirmation.type === 'availability'">
                    <label for="avail-reason" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Administrative Reason *</label>
                    <textarea
                        id="avail-reason"
                        v-model="availabilityForm.reason"
                        rows="3"
                        required
                        placeholder="State reason for suspending or restoring this plot..."
                        class="w-full text-xs rounded-xl border-slate-200"
                    />
                    <InputError :message="availabilityForm.errors.reason" class="mt-1" />
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                    <button
                        type="button"
                        @click="closeConfirmation"
                        :disabled="anyActionProcessing"
                        class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-semibold disabled:opacity-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="executeConfirmedAction"
                        :disabled="anyActionProcessing"
                        :class="pendingConfirmation.type === 'sell' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-blue-600 hover:bg-blue-700'"
                        class="px-5 py-2 rounded-xl text-white font-bold disabled:opacity-50"
                    >
                        {{ anyActionProcessing ? 'Submitting...' : 'Confirm & Execute' }}
                    </button>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
