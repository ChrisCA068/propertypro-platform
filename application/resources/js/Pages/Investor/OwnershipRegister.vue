<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    records: Array,
});
</script>

<template>
    <Head title="Legal Ownership Register & Deeds" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="font-bold text-xl text-gray-900 leading-tight">Legal Ownership Register</h2>
                    <p class="text-xs text-gray-500 mt-1">Directly held, legally documented fractional property interests</p>
                </div>
                <Link :href="route('investor.portfolio')" class="text-xs text-indigo-600 hover:text-indigo-500 font-bold">
                    &larr; Back to Portfolio
                </Link>
            </div>
        </template>

        <div class="py-10">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <!-- Legal Title Disclaimer Alert -->
                <div class="bg-indigo-50 border border-indigo-100 rounded-2xl p-5 flex items-start space-x-4">
                    <div class="text-indigo-600 font-black text-xl">ℹ</div>
                    <div class="text-xs text-indigo-900 leading-relaxed">
                        <strong class="font-bold">Statutory Title & Documentation Notice:</strong>
                        All property ownership records displayed below represent legally recognized fractional interests.
                        Proprietary title is perfected and enforceable through executed legal instruments (Deeds of Assignment, SPV Shareholdings, or Master Trust Deeds) held in the Document Vault.
                    </div>
                </div>

                <!-- Ownership Certificates Table -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Registered Ownership Certificates</h3>
                        <p class="text-xs text-gray-500">Official registry of your title certificates, allocation percentages, and instruments</p>
                    </div>

                    <div v-if="records.length > 0" class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider font-semibold border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-3">Certificate #</th>
                                    <th class="px-6 py-3">Property</th>
                                    <th class="px-6 py-3">Legal Share</th>
                                    <th class="px-6 py-3">Acquisition Value</th>
                                    <th class="px-6 py-3">Legal Status</th>
                                    <th class="px-6 py-3">Legal Instrument</th>
                                    <th class="px-6 py-3 text-right">Documents</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="rec in records" :key="rec.id" class="hover:bg-gray-50 transition">
                                    <td class="px-6 py-4 font-mono font-bold text-indigo-600">
                                        {{ rec.certificate_number }}
                                    </td>
                                    <td class="px-6 py-4 font-semibold text-gray-900">
                                        {{ rec.property?.title }}
                                        <span class="block text-gray-400 font-normal text-[11px]">
                                            {{ rec.property?.location_city }}, {{ rec.property?.location_country }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 font-bold text-gray-900">
                                        {{ Number(rec.ownership_percentage).toFixed(4) }}%
                                        <span v-if="rec.units_count" class="text-gray-400 font-normal block text-[11px]">
                                            {{ rec.units_count }} Units
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 font-bold text-gray-900">
                                        {{ rec.property?.currency || 'NGN' }} {{ Number(rec.acquisition_value).toLocaleString(undefined, { minimumFractionDigits: 2 }) }}
                                    </td>
                                    <td class="px-6 py-4">
                                        <span
                                            :class="{
                                                'bg-emerald-100 text-emerald-800 border-emerald-200': rec.status === 'legally_confirmed',
                                                'bg-amber-100 text-amber-800 border-amber-200': rec.status === 'pending_documentation',
                                                'bg-blue-100 text-blue-800 border-blue-200': rec.status === 'proposed',
                                                'bg-purple-100 text-purple-800 border-purple-200': rec.status === 'transferred',
                                                'bg-gray-100 text-gray-700 border-gray-200': rec.status === 'terminated',
                                            }"
                                            class="px-2.5 py-1 rounded-full text-[11px] font-bold border capitalize"
                                        >
                                            {{ rec.status.replace('_', ' ') }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-gray-600">
                                        {{ rec.legal_instrument_type }}
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div v-if="rec.documents && rec.documents.length > 0" class="space-y-1">
                                            <a
                                                v-for="doc in rec.documents"
                                                :key="doc.id"
                                                :href="route('investor.ownership.document.download', doc.uuid)"
                                                target="_blank"
                                                class="inline-block text-[11px] font-bold text-indigo-600 hover:text-indigo-800 underline"
                                            >
                                                📥 {{ doc.title }}
                                            </a>
                                        </div>
                                        <span v-else class="text-gray-400 italic text-[11px]">
                                            Deed Execution Pending
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="text-center py-16 text-gray-400 text-xs">
                        No legal ownership certificates registered yet.
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
