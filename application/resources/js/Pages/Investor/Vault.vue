<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    kycStatus: String,
    kycDocuments: Array,
    allottedInvestments: Array,
});

const formatCurrency = (amount, currency = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
    }).format(amount || 0);
};
</script>

<template>
    <Head title="Compliance & Legal Document Vault — PropertyPro" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Compliance & Legal Document Vault</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Verified KYC records and legal ownership clearances for your allotted properties.
                    </p>
                </div>
                <Link
                    :href="route('kyc.index')"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-sm transition-all"
                >
                    Manage KYC Profile
                </Link>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <!-- KYC Status & Documents -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">KYC Verification Documents</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Current KYC Status: <span class="font-semibold uppercase text-indigo-600">{{ kycStatus }}</span></p>
                    </div>
                </div>
                <div v-if="kycDocuments.length === 0" class="p-6 text-xs text-slate-500">
                    No KYC documents uploaded yet.
                </div>
                <div v-else class="divide-y divide-slate-100">
                    <div
                        v-for="doc in kycDocuments"
                        :key="doc.id"
                        class="px-6 py-4 flex items-center justify-between gap-4"
                    >
                        <div>
                            <p class="text-sm font-semibold text-slate-900">{{ doc.original_name }}</p>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Type: {{ doc.document_type }} &middot; Status: {{ doc.status }}
                            </p>
                        </div>
                        <a
                            :href="doc.view_url"
                            target="_blank"
                            class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition-colors"
                        >
                            View Document
                        </a>
                    </div>
                </div>
            </div>

            <!-- Allotted Property Legal Clearances -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-slate-900">Allotted Property Legal & Ownership Records</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Title structure and legal clearance status for your allotted assets.</p>
                </div>
                <div v-if="allottedInvestments.length === 0" class="p-6 text-xs text-slate-500">
                    No allotted property investments found yet.
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase font-semibold">
                            <tr>
                                <th class="px-6 py-3 text-left">Property</th>
                                <th class="px-6 py-3 text-left">Ownership Structure</th>
                                <th class="px-6 py-3 text-left">Legal Clearance</th>
                                <th class="px-6 py-3 text-right">Units</th>
                                <th class="px-6 py-3 text-right">Allotted Value</th>
                                <th class="px-6 py-3 text-left">Allotted At</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            <tr v-for="inv in allottedInvestments" :key="inv.uuid">
                                <td class="px-6 py-3.5 font-semibold text-slate-900">{{ inv.property_title }}</td>
                                <td class="px-6 py-3.5">{{ inv.ownership_structure }}</td>
                                <td class="px-6 py-3.5">{{ inv.legal_clearance_status }}</td>
                                <td class="px-6 py-3.5 text-right">{{ inv.units_count }}</td>
                                <td class="px-6 py-3.5 text-right font-semibold">{{ formatCurrency(inv.total_amount, inv.currency) }}</td>
                                <td class="px-6 py-3.5">{{ inv.allotted_at || '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
