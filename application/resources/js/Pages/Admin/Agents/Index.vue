<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    agents: Object,
    statusFilter: String,
    statuses: Array,
});

const page = usePage();
const activeAgent = ref(null);
const reviewModalOpen = ref(null); // 'approve' | 'correction' | 'reject'

const form = useForm({
    agent_status: '',
    feedback: '',
});

const openReviewModal = (agent, action) => {
    activeAgent.value = agent;
    reviewModalOpen.value = action;
    form.reset();

    if (action === 'approve') {
        form.agent_status = 'approved';
    } else if (action === 'correction') {
        form.agent_status = 'correction_required';
    } else if (action === 'reject') {
        form.agent_status = 'rejected';
    }
};

const closeReviewModal = () => {
    reviewModalOpen.value = null;
    activeAgent.value = null;
    form.reset();
};

const submitReview = () => {
    if (!activeAgent.value) return;

    form.patch(route('admin.agents.update', activeAgent.value.id), {
        preserveScroll: true,
        onSuccess: () => closeReviewModal(),
    });
};

const filterByStatus = (statusValue) => {
    router.get(route('admin.agents.index'), { status: statusValue }, { preserveState: true });
};
</script>

<template>
    <Head title="Agent Applications Management — PropertyPro Admin" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    Affiliate Agent Applications
                </h2>
                <span class="text-sm text-gray-500">Compliance & Onboarding</span>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <!-- Flash Message -->
                <div v-if="page.props.flash?.success" class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-lg text-sm">
                    {{ page.props.flash.success }}
                </div>

                <!-- Status Tabs -->
                <div class="flex space-x-2 border-b border-gray-200 pb-2">
                    <button
                        v-for="status in props.statuses"
                        :key="status.value"
                        @click="filterByStatus(status.value)"
                        class="px-4 py-2 rounded-lg text-sm font-medium transition"
                        :class="props.statusFilter === status.value ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white text-gray-700 hover:bg-gray-100'"
                    >
                        {{ status.label }}
                    </button>
                </div>

                <!-- Agents Table -->
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-gray-900">
                        <div v-if="props.agents.data.length === 0" class="text-center py-12 text-gray-500">
                            No agent applications found for status: <span class="font-semibold text-gray-700">{{ props.statusFilter }}</span>.
                        </div>

                        <div v-else class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead>
                                    <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wider bg-gray-50">
                                        <th class="px-4 py-3">Applicant</th>
                                        <th class="px-4 py-3">Contact</th>
                                        <th class="px-4 py-3">Agency Credentials</th>
                                        <th class="px-4 py-3">Status</th>
                                        <th class="px-4 py-3">Submitted</th>
                                        <th class="px-4 py-3 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 text-sm">
                                    <tr v-for="agent in props.agents.data" :key="agent.id" class="hover:bg-gray-50 transition">
                                        <td class="px-4 py-4 whitespace-nowrap font-medium text-gray-900">
                                            {{ agent.name }}
                                        </td>
                                        <td class="px-4 py-4 whitespace-nowrap text-gray-600">
                                            <div>{{ agent.email }}</div>
                                            <div class="text-xs text-gray-400">{{ agent.phone || 'No phone' }}</div>
                                        </td>
                                        <td class="px-4 py-4 text-gray-600">
                                            <div class="font-medium text-gray-800">{{ agent.agency_name || 'Individual' }}</div>
                                            <div class="text-xs text-gray-500">{{ agent.city }}, {{ agent.country }}</div>
                                            <div v-if="agent.license_number" class="text-xs text-indigo-600 font-mono">Lic: {{ agent.license_number }}</div>
                                            <div v-if="agent.bank_name" class="text-[11px] text-slate-500 mt-0.5">
                                                {{ agent.bank_name }} (*{{ agent.account_number_last4 || '----' }}) &bull;
                                                <span class="font-semibold">{{ agent.bank_verification_status }}</span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-4 whitespace-nowrap">
                                            <span
                                                class="px-2.5 py-0.5 rounded-full text-xs font-semibold"
                                                :class="{
                                                    'bg-amber-100 text-amber-800': agent.agent_status === 'pending_review',
                                                    'bg-blue-100 text-blue-800': agent.agent_status === 'correction_required',
                                                    'bg-emerald-100 text-emerald-800': agent.agent_status === 'approved',
                                                    'bg-red-100 text-red-800': agent.agent_status === 'rejected',
                                                }"
                                            >
                                                {{ agent.agent_status }}
                                            </span>
                                            <div v-if="agent.reviewer_name" class="text-xs text-gray-400 mt-0.5">By: {{ agent.reviewer_name }}</div>
                                        </td>
                                        <td class="px-4 py-4 whitespace-nowrap text-gray-500 text-xs">
                                            {{ agent.submitted_at || 'N/A' }}
                                        </td>
                                        <td class="px-4 py-4 whitespace-nowrap text-right space-x-2">
                                            <button
                                                v-if="agent.agent_status !== 'approved'"
                                                @click="openReviewModal(agent, 'approve')"
                                                class="text-xs px-2.5 py-1.5 bg-emerald-600 text-white rounded hover:bg-emerald-500 font-medium"
                                            >
                                                Approve
                                            </button>
                                            <button
                                                v-if="agent.agent_status !== 'approved' && agent.agent_status !== 'correction_required'"
                                                @click="openReviewModal(agent, 'correction')"
                                                class="text-xs px-2.5 py-1.5 bg-amber-600 text-white rounded hover:bg-amber-500 font-medium"
                                            >
                                                Correction
                                            </button>
                                            <button
                                                v-if="agent.agent_status !== 'rejected'"
                                                @click="openReviewModal(agent, 'reject')"
                                                class="text-xs px-2.5 py-1.5 bg-red-600 text-white rounded hover:bg-red-500 font-medium"
                                            >
                                                Reject
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Review Action Modal -->
        <Modal :show="reviewModalOpen !== null" @close="closeReviewModal">
            <div class="p-6">
                <h3 class="text-lg font-bold text-gray-900 mb-2">
                    <span v-if="reviewModalOpen === 'approve'">Approve Agent Application</span>
                    <span v-else-if="reviewModalOpen === 'correction'">Request Application Corrections</span>
                    <span v-else>Reject Agent Application</span>
                </h3>

                <p class="text-sm text-gray-600 mb-4">
                    Applicant: <strong class="text-gray-900">{{ activeAgent?.name }}</strong> ({{ activeAgent?.email }})
                </p>

                <form @submit.prevent="submitReview" class="space-y-4">
                    <div v-if="reviewModalOpen === 'approve'">
                        <p class="text-sm text-gray-700">
                            Approving will activate this agent's affiliate status, unlock their agent dashboard, and allow them to generate referral marketing links.
                        </p>
                    </div>

                    <div v-else>
                        <InputLabel
                            for="feedback"
                            :value="reviewModalOpen === 'correction' ? 'Correction Requirements *' : 'Rejection Reason *'"
                        />
                        <textarea
                            id="feedback"
                            rows="4"
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm"
                            v-model="form.feedback"
                            :placeholder="reviewModalOpen === 'correction' ? 'Specify missing or illegible details for the agent to update...' : 'Explain why this application was declined...'"
                            required
                        ></textarea>
                        <InputError class="mt-2" :message="form.errors.feedback" />
                    </div>

                    <div class="flex justify-end space-x-3 pt-4 border-t border-gray-100">
                        <SecondaryButton @click="closeReviewModal">Cancel</SecondaryButton>
                        <PrimaryButton
                            v-if="reviewModalOpen === 'approve'"
                            class="bg-emerald-600 hover:bg-emerald-500"
                            :disabled="form.processing"
                        >
                            Confirm Approval
                        </PrimaryButton>
                        <PrimaryButton
                            v-else-if="reviewModalOpen === 'correction'"
                            class="bg-amber-600 hover:bg-amber-500"
                            :disabled="form.processing"
                        >
                            Send Correction Request
                        </PrimaryButton>
                        <DangerButton
                            v-else
                            :disabled="form.processing"
                        >
                            Confirm Rejection
                        </DangerButton>
                    </div>
                </form>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
