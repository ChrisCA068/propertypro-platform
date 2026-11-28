<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import KpiStat from '@/Components/KpiStat.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import StepperModal from '@/Components/StepperModal.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    profiles: { type: Object, required: true },
    statusFilter: { type: String, default: 'pending_review' },
    stats: { type: Object, required: true },
    requirements: { type: Object, required: true },
    isSuperAdmin: { type: Boolean, default: false },
});

const modalOpen = ref(false);
const activeProfile = ref(null);
const targetStatus = ref('approved');

const reviewForm = useForm({
    kyc_status: 'approved',
    reviewer_notes: '',
});

const reqForm = useForm({
    requirements: [
        ...(props.requirements.investor || []),
        ...(props.requirements.agent || []),
    ].map((r) => ({
        account_type: r.account_type,
        document_type: r.document_type,
        label: r.label,
        description: r.description || '',
        is_required: Boolean(r.is_required),
        is_active: Boolean(r.is_active),
        sort_order: Number(r.sort_order || 1),
    })),
});

const filterByStatus = (status) => {
    router.get(route('admin.kyc.index'), { status }, { preserveState: true });
};

const openReview = (profile, status) => {
    activeProfile.value = profile;
    targetStatus.value = status;
    reviewForm.kyc_status = status;
    reviewForm.reviewer_notes = status === 'approved' ? 'All KYC checks passed.' : '';
    reviewForm.clearErrors();
    modalOpen.value = true;
};

const submitReview = () => {
    if (!activeProfile.value) return;
    reviewForm.patch(route('admin.kyc.update', activeProfile.value.id), {
        onSuccess: () => {
            modalOpen.value = false;
            activeProfile.value = null;
        },
    });
};

const saveRequirements = () => {
    reqForm.post(route('admin.kyc.requirements'), { preserveScroll: true });
};
</script>

<template>
    <Head title="Admin — KYC & Onboarding Compliance Desk" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h1 class="text-2xl font-black text-slate-900">KYC &amp; Onboarding Compliance Desk</h1>
                <p class="text-xs text-slate-500 mt-1">Verify Investor &amp; Agent identity documents, review bank verification states, and monitor onboarding drop-offs.</p>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <div v-if="$page.props.flash?.success" class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
                    {{ $page.props.flash.success }}
                </div>

                <!-- Summary Stats -->
                <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
                    <KpiStat label="Pending KYC" :value="stats.pending_kyc" variant="amber" />
                    <KpiStat label="Approved KYC" :value="stats.approved_kyc" variant="emerald" />
                    <KpiStat label="Rejected KYC" :value="stats.rejected_kyc" variant="rose" />
                    <KpiStat label="In-Progress Signups" :value="stats.incomplete_registrations" variant="blue" />
                    <KpiStat label="Expired Sessions" :value="stats.expired_registrations" variant="slate" />
                </div>

                <!-- Filter Tabs -->
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="tab in [
                            { v: 'pending_review', l: 'Pending Review' },
                            { v: 'correction_required', l: 'Correction Required' },
                            { v: 'approved', l: 'Approved' },
                            { v: 'rejected', l: 'Rejected' },
                            { v: 'all', l: 'All Submissions' },
                        ]"
                        :key="tab.v"
                        type="button"
                        @click="filterByStatus(tab.v)"
                        :class="statusFilter === tab.v ? 'bg-blue-600 text-white' : 'bg-white text-slate-700 border border-slate-200'"
                        class="px-4 py-2 rounded-xl text-xs font-bold transition"
                    >
                        {{ tab.l }}
                    </button>
                </div>

                <!-- KYC Submissions Table -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase font-semibold border-b border-slate-100">
                            <tr>
                                <th class="px-5 py-3">Applicant</th>
                                <th class="px-5 py-3">Roles &amp; Bank</th>
                                <th class="px-5 py-3">Private Documents</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3 text-right">Review</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="p in profiles.data" :key="p.id" class="hover:bg-slate-50/70">
                                <td class="px-5 py-4">
                                    <div class="font-bold text-slate-900">{{ p.user_name }}</div>
                                    <div class="text-[11px] text-slate-500">{{ p.user_email }}</div>
                                    <div class="text-[11px] text-slate-400">{{ p.user_phone || '—' }}</div>
                                </td>
                                <td class="px-5 py-4 space-y-1">
                                    <div class="flex flex-wrap gap-1">
                                        <span v-for="r in p.roles" :key="r" class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold uppercase text-[10px]">{{ r }}</span>
                                    </div>
                                    <div v-if="p.agent_bank" class="text-[11px] text-slate-600">
                                        {{ p.agent_bank.bank_name || 'No Bank' }} (*{{ p.agent_bank.account_number_last4 || '----' }}) &bull;
                                        <span class="font-semibold">{{ p.agent_bank.bank_verification_status }}</span>
                                    </div>
                                </td>
                                <td class="px-5 py-4 space-y-1">
                                    <div v-for="doc in p.documents" :key="doc.id">
                                        <a :href="doc.download_url" target="_blank" rel="noopener noreferrer" class="text-blue-600 font-bold hover:underline">
                                            {{ doc.label }}
                                        </a>
                                    </div>
                                    <span v-if="!p.documents?.length" class="text-slate-400 italic">No files uploaded</span>
                                </td>
                                <td class="px-5 py-4">
                                    <StatusBadge :status="p.kyc_status" size="sm" />
                                    <div v-if="p.reviewer_name" class="text-[10px] text-slate-400 mt-1">By {{ p.reviewer_name }}</div>
                                </td>
                                <td class="px-5 py-4 text-right space-x-1.5">
                                    <button type="button" @click="openReview(p, 'approved')" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 text-white font-bold hover:bg-emerald-500">Approve</button>
                                    <button type="button" @click="openReview(p, 'correction_required')" class="px-2.5 py-1.5 rounded-lg bg-amber-600 text-white font-bold hover:bg-amber-500">Correction</button>
                                    <button type="button" @click="openReview(p, 'rejected')" class="px-2.5 py-1.5 rounded-lg bg-rose-600 text-white font-bold hover:bg-rose-500">Reject</button>
                                </td>
                            </tr>
                            <tr v-if="!profiles.data?.length">
                                <td colspan="5" class="px-5 py-10 text-center text-slate-400">No KYC profiles match this filter.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Super Admin KYC Policy Settings -->
                <div v-if="isSuperAdmin" class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 space-y-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Configurable KYC Document Policy</h2>
                        <p class="text-xs text-slate-500">Control mandatory and optional documents required during Agent and Investor onboarding without modifying code.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-slate-500 uppercase">
                                <tr>
                                    <th class="px-4 py-2">Track</th>
                                    <th class="px-4 py-2">Document</th>
                                    <th class="px-4 py-2">Required</th>
                                    <th class="px-4 py-2">Active</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="(item, idx) in reqForm.requirements" :key="idx">
                                    <td class="px-4 py-2.5 font-bold uppercase">{{ item.account_type }}</td>
                                    <td class="px-4 py-2.5">{{ item.label }}</td>
                                    <td class="px-4 py-2.5"><input v-model="item.is_required" type="checkbox" class="rounded border-slate-300 text-blue-600" /></td>
                                    <td class="px-4 py-2.5"><input v-model="item.is_active" type="checkbox" class="rounded border-slate-300 text-blue-600" /></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <button type="button" @click="saveRequirements" :disabled="reqForm.processing" class="px-5 py-2.5 rounded-xl bg-[#0B192C] text-white text-xs font-bold hover:bg-blue-700 disabled:opacity-50">
                        Save KYC Policy Requirements
                    </button>
                </div>
            </div>
        </div>

        <StepperModal
            :show="modalOpen"
            :title="`KYC Decision: ${targetStatus.replace('_', ' ').toUpperCase()}`"
            :subtitle="activeProfile ? `${activeProfile.user_name} (${activeProfile.user_email})` : ''"
            @close="modalOpen = false"
        >
            <form @submit.prevent="submitReview" class="space-y-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Compliance Notes {{ targetStatus !== 'approved' ? '*' : '' }}</label>
                    <textarea v-model="reviewForm.reviewer_notes" :required="targetStatus !== 'approved'" rows="3" class="w-full text-xs rounded-xl border-slate-300"></textarea>
                    <p v-if="reviewForm.errors.reviewer_notes" class="text-rose-600 mt-1">{{ reviewForm.errors.reviewer_notes }}</p>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="modalOpen = false" class="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 font-semibold">Cancel</button>
                    <button type="submit" :disabled="reviewForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700 disabled:opacity-50">
                        Confirm Decision
                    </button>
                </div>
            </form>
        </StepperModal>
    </AuthenticatedLayout>
</template>
