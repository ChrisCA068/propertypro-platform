<script setup>
import { computed } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import KpiStat from '@/Components/KpiStat.vue';
import DataTable from '@/Components/DataTable.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({
    records: {
        type: Array,
        default: () => [],
    },
});

const formatMoney = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: curr || 'NGN',
        maximumFractionDigits: 2,
    }).format(val || 0);
};

const totalCertificates = computed(() => props.records.length);

const confirmedRecords = computed(() => {
    return props.records.filter(r => r.status === 'legally_confirmed');
});

const totalUnitsOwned = computed(() => {
    return props.records.reduce((sum, r) => sum + Number(r.units_count || 0), 0);
});

const totalAcquisitionValue = computed(() => {
    return props.records.reduce((sum, r) => sum + Number(r.acquisition_value || 0), 0);
});

const tableColumns = [
    { label: 'Certificate #', align: 'left' },
    { label: 'Property Asset', align: 'left' },
    { label: 'Legal Share', align: 'center' },
    { label: 'Acquisition Value', align: 'right' },
    { label: 'Legal Status', align: 'center' },
    { label: 'Instrument Type', align: 'left' },
    { label: 'Vault Documents', align: 'right' },
];
</script>

<template>
    <Head title="Legal Ownership Register & Deeds" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Legal Ownership Register</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Directly registered, legally enforceable fractional property titles and certified deeds.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <Link
                        :href="route('investor.portfolio')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition"
                    >
                        &larr; Back to Portfolio
                    </Link>
                    <Link
                        :href="route('properties.index')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition shadow-sm shadow-blue-500/20"
                    >
                        Explore Cleared Assets
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- Statutory Title & Documentation Notice Banner -->
                <div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#0B192C] to-[#1E3E62] p-6 text-white shadow-md border border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-6">
                    <div class="flex items-start gap-4">
                        <div class="h-10 w-10 rounded-xl bg-blue-500/20 text-blue-300 border border-blue-500/30 flex items-center justify-center shrink-0 text-xl font-bold">
                            📜
                        </div>
                        <div class="space-y-1">
                            <h3 class="text-sm font-bold text-white tracking-wide">
                                Statutory Title Perfection & Regulatory Notice
                            </h3>
                            <p class="text-xs text-slate-300 max-w-3xl leading-relaxed">
                                All property ownership records in this register represent legally confirmed fractional interests. Proprietary title is enforceable through executed legal instruments (Deeds of Assignment, SPV Subleases, or Master Trust Deeds) securely archived in your Document Vault.
                            </p>
                        </div>
                    </div>
                    <div class="shrink-0 flex items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                            <svg class="h-3 w-3 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                            </svg>
                            Encumbrance Cleared
                        </span>
                    </div>
                </div>

                <!-- KPI Metric Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                    <KpiStat
                        label="Registered Certificates"
                        :value="totalCertificates"
                        subtext="Official Title Deeds"
                        :subtextValue="`${confirmedRecords.length} Confirmed`"
                        icon="📜"
                        variant="default"
                    />

                    <KpiStat
                        label="Total Units Owned"
                        :value="totalUnitsOwned"
                        subtext="Fractional Units"
                        subtextValue="Syndicated Share"
                        icon="🏢"
                        variant="blue"
                    />

                    <KpiStat
                        label="Total Acquisition Cost"
                        :value="totalAcquisitionValue"
                        currency="₦"
                        subtext="Perfected Assets"
                        subtextValue="Recorded Value"
                        icon="💼"
                        variant="emerald"
                    />

                    <KpiStat
                        label="Legal Enforceability"
                        value="100%"
                        subtext="Executed Instruments"
                        subtextValue="Court-Enforceable"
                        icon="⚖️"
                        variant="amber"
                    />
                </div>

                <!-- Ownership Certificates Table -->
                <FinCard noPadding>
                    <template #header>
                        <div>
                            <h3 class="font-bold text-base text-slate-900">Registered Ownership Certificates & Instruments</h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Official registry of your certificate numbers, fractional allocations, and executing instruments
                            </p>
                        </div>
                    </template>

                    <DataTable
                        :columns="tableColumns"
                        :itemsCount="records.length"
                        emptyTitle="No legal ownership certificates registered yet"
                        emptyMessage="Once your fractional property investments are completed and cleared, your legal ownership certificates will appear here."
                        emptyIcon="📜"
                    >
                        <tr
                            v-for="rec in records"
                            :key="rec.id"
                            class="hover:bg-slate-50/70 transition"
                        >
                            <!-- Certificate # -->
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono font-bold text-xs text-blue-600 bg-blue-50 px-2 py-0.5 rounded border border-blue-200/60">
                                        {{ rec.certificate_number }}
                                    </span>
                                </div>
                            </td>

                            <!-- Property -->
                            <td class="px-6 py-4">
                                <div class="font-bold text-slate-900 text-xs">
                                    {{ rec.property?.title }}
                                </div>
                                <span class="block text-slate-400 text-[11px] mt-0.5">
                                    {{ rec.property?.location_city }}, {{ rec.property?.location_country }}
                                </span>
                            </td>

                            <!-- Legal Share -->
                            <td class="px-6 py-4 text-center">
                                <span class="font-mono font-black text-slate-900 text-xs block">
                                    {{ Number(rec.ownership_percentage || 0).toFixed(4) }}%
                                </span>
                                <span v-if="rec.units_count" class="text-[11px] text-slate-400 font-mono">
                                    {{ rec.units_count }} Units
                                </span>
                            </td>

                            <!-- Acquisition Value -->
                            <td class="px-6 py-4 text-right font-mono font-bold text-slate-900">
                                {{ formatMoney(rec.acquisition_value, rec.property?.currency) }}
                            </td>

                            <!-- Legal Status -->
                            <td class="px-6 py-4 text-center">
                                <StatusBadge :status="rec.status" size="sm" />
                            </td>

                            <!-- Legal Instrument Type -->
                            <td class="px-6 py-4 text-slate-700 text-xs">
                                <span class="inline-flex items-center gap-1 font-medium">
                                    {{ rec.legal_instrument_type || 'Deed of Assignment' }}
                                </span>
                            </td>

                            <!-- Documents Vault -->
                            <td class="px-6 py-4 text-right">
                                <div v-if="rec.documents && rec.documents.length > 0" class="flex flex-col items-end gap-1">
                                    <a
                                        v-for="doc in rec.documents"
                                        :key="doc.id"
                                        :href="route('investor.ownership.document.download', doc.uuid)"
                                        target="_blank"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200/80 transition"
                                    >
                                        <svg class="h-3.5 w-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                        </svg>
                                        {{ doc.title || 'Certificate' }}
                                    </a>
                                </div>
                                <span v-else class="text-slate-400 italic text-[11px]">
                                    Deed Execution Pending
                                </span>
                            </td>
                        </tr>

                        <template #empty>
                            <div class="py-14 px-6 text-center space-y-3">
                                <div class="h-12 w-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto text-xl">
                                    📜
                                </div>
                                <h4 class="text-sm font-bold text-slate-800">No legal ownership certificates registered yet</h4>
                                <p class="text-xs text-slate-500 max-w-sm mx-auto">
                                    Allotted properties undergo legal verification and title documentation before official certificates are registered in this vault.
                                </p>
                                <Link
                                    :href="route('properties.index')"
                                    class="inline-flex px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-500 shadow-sm"
                                >
                                    Explore Cleared Properties
                                </Link>
                            </div>
                        </template>
                    </DataTable>
                </FinCard>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
