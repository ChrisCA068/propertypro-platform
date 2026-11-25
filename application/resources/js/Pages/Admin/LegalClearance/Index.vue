<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    properties: Array,
    transactions: Array,
});

const selectedProperty = ref(null);

const signoffForm = useForm({
    title_document_type: 'Certificate of Occupancy (C of O)',
    title_registration_number: '',
    issuing_land_registry: 'Lagos State Lands Bureau',
    regulatory_framework_notes: 'Verified root of title and legal deed templates. Cleared for private syndicate fractional sales.',
});

const openSignoffModal = (prop) => {
    selectedProperty.value = prop;
    signoffForm.title_document_type = prop.title_document_type || 'Certificate of Occupancy (C of O)';
    signoffForm.title_registration_number = prop.title_registration_number || '';
    signoffForm.issuing_land_registry = prop.issuing_land_registry || 'Lagos State Lands Bureau';
    signoffForm.regulatory_framework_notes = prop.regulatory_framework_notes || '';
};

const submitSignoff = () => {
    if (!selectedProperty.value) return;
    signoffForm.post(route('admin.legal.clearance.signoff', selectedProperty.value.uuid), {
        onSuccess: () => {
            selectedProperty.value = null;
        },
    });
};
</script>

<template>
    <Head title="Legal Title Clearance & Ownership Oversight" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="font-bold text-xl text-gray-900 leading-tight">Legal Title Clearance & Ownership Register</h2>
                    <p class="text-xs text-gray-500 mt-1">Due diligence sign-offs, 100% allocation ceiling oversight, and chain-of-title audits</p>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-8">
                <!-- Properties Clearance Table -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Properties & Fractional Title Clearances</h3>
                        <p class="text-xs text-gray-500">Legal clearance status governs whether live fractional sales are permitted</p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider font-semibold border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-3">Property</th>
                                    <th class="px-6 py-3">Ownership Structure</th>
                                    <th class="px-6 py-3">Legal Clearance Status</th>
                                    <th class="px-6 py-3">Title Registry Info</th>
                                    <th class="px-6 py-3">Allocated Interest</th>
                                    <th class="px-6 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="prop in properties" :key="prop.id" class="hover:bg-gray-50 transition">
                                    <td class="px-6 py-4 font-bold text-gray-900">
                                        {{ prop.title }}
                                        <span class="block text-[11px] font-normal text-gray-400">
                                            {{ prop.currency }} {{ Number(prop.price_total).toLocaleString() }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-gray-600 capitalize">
                                        {{ prop.ownership_structure ? prop.ownership_structure.replace(/_/g, ' ') : 'Deed of Assignment' }}
                                    </td>
                                    <td class="px-6 py-4">
                                        <span
                                            :class="{
                                                'bg-emerald-100 text-emerald-800 border-emerald-200': prop.legal_clearance_status === 'cleared_for_fractional_sale',
                                                'bg-blue-100 text-blue-800 border-blue-200': prop.legal_clearance_status === 'title_verified',
                                                'bg-amber-100 text-amber-800 border-amber-200': prop.legal_clearance_status === 'pending_due_diligence',
                                                'bg-red-100 text-red-800 border-red-200': prop.legal_clearance_status === 'restricted_legal_hold',
                                            }"
                                            class="px-2.5 py-1 rounded-full text-[11px] font-bold border capitalize"
                                        >
                                            {{ prop.legal_clearance_status ? prop.legal_clearance_status.replace(/_/g, ' ') : 'Pending Due Diligence' }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-gray-500">
                                        <div v-if="prop.title_registration_number">
                                            <span class="font-bold text-gray-800">{{ prop.title_document_type }}</span>
                                            <span class="block text-[11px] font-mono text-gray-500">#{{ prop.title_registration_number }} ({{ prop.issuing_land_registry }})</span>
                                        </div>
                                        <span v-else class="text-gray-400 italic">No Title Registered</span>
                                    </td>
                                    <td class="px-6 py-4 font-bold">
                                        <div class="flex items-center space-x-2">
                                            <div class="w-24 bg-gray-200 rounded-full h-2 overflow-hidden">
                                                <div
                                                    class="bg-indigo-600 h-2 rounded-full"
                                                    :style="{ width: Math.min(100, Number(prop.allocated_legal_ownership_percent || 0)) + '%' }"
                                                ></div>
                                            </div>
                                            <span class="text-gray-900 font-mono text-[11px]">
                                                {{ Number(prop.allocated_legal_ownership_percent || 0).toFixed(2) }}% / 100%
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <button
                                            @click="openSignoffModal(prop)"
                                            class="text-xs bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-3 py-1.5 rounded-lg shadow-sm"
                                        >
                                            Counsel Sign-Off
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Signoff Modal -->
                <div v-if="selectedProperty" class="fixed inset-0 bg-gray-900/60 flex items-center justify-center p-4 z-50">
                    <div class="bg-white rounded-3xl max-w-lg w-full p-8 shadow-2xl space-y-6">
                        <div>
                            <h3 class="text-lg font-bold text-gray-900">Legal Counsel Clearance Sign-Off</h3>
                            <p class="text-xs text-gray-500 mt-1">Property: <strong class="text-gray-800">{{ selectedProperty.title }}</strong></p>
                        </div>

                        <form @submit.prevent="submitSignoff" class="space-y-4 text-xs">
                            <div>
                                <label class="block font-bold text-gray-700 mb-1">Title Document Type</label>
                                <input v-model="signoffForm.title_document_type" class="w-full border-gray-300 rounded-xl" required />
                            </div>
                            <div>
                                <label class="block font-bold text-gray-700 mb-1">Title Registration Number</label>
                                <input v-model="signoffForm.title_registration_number" placeholder="e.g. 42/42/2025" class="w-full border-gray-300 rounded-xl" required />
                            </div>
                            <div>
                                <label class="block font-bold text-gray-700 mb-1">Issuing Land Registry</label>
                                <input v-model="signoffForm.issuing_land_registry" class="w-full border-gray-300 rounded-xl" required />
                            </div>
                            <div>
                                <label class="block font-bold text-gray-700 mb-1">Legal Review Notes & Perfection Pathway</label>
                                <textarea v-model="signoffForm.regulatory_framework_notes" rows="3" class="w-full border-gray-300 rounded-xl"></textarea>
                            </div>

                            <div class="flex justify-end space-x-3 pt-4 border-t border-gray-100">
                                <button type="button" @click="selectedProperty = null" class="px-4 py-2 border border-gray-300 rounded-xl font-bold text-gray-600">
                                    Cancel
                                </button>
                                <button type="submit" :disabled="signoffForm.processing" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold">
                                    Approve & Clear for Sale
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Ownership Transactions Audit Log -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Chain-of-Title & Ownership Transaction Log</h3>
                        <p class="text-xs text-gray-500">Immutable ledger of all legal acquisitions, secondary market transfers, and exit liquidations</p>
                    </div>

                    <div v-if="transactions.length > 0" class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider font-semibold border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-3">Date</th>
                                    <th class="px-6 py-3">Property</th>
                                    <th class="px-6 py-3">Transaction Type</th>
                                    <th class="px-6 py-3">Parties (From &rarr; To)</th>
                                    <th class="px-6 py-3">Interest %</th>
                                    <th class="px-6 py-3">Consideration</th>
                                    <th class="px-6 py-3">Audit Notes</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="tx in transactions" :key="tx.id" class="hover:bg-gray-50 transition">
                                    <td class="px-6 py-4 font-mono text-gray-500">{{ tx.effective_date }}</td>
                                    <td class="px-6 py-4 font-semibold text-gray-900">{{ tx.property?.title }}</td>
                                    <td class="px-6 py-4">
                                        <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-gray-100 text-gray-800 capitalize">
                                            {{ tx.transaction_type ? tx.transaction_type.replace(/_/g, ' ') : 'Acquisition' }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-gray-700">
                                        {{ tx.from_user?.name || 'Platform Issuance' }} &rarr; {{ tx.to_user?.name || 'Liquidation' }}
                                    </td>
                                    <td class="px-6 py-4 font-bold font-mono">{{ Number(tx.ownership_percentage).toFixed(4) }}%</td>
                                    <td class="px-6 py-4 font-bold">{{ tx.currency }} {{ Number(tx.consideration_amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4 text-gray-500 text-[11px] max-w-xs truncate">{{ tx.audit_notes }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="text-center py-12 text-gray-400 text-xs">
                        No ownership transactions recorded yet.
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
