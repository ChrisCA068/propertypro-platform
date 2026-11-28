<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { FileCheck2, ShieldCheck, Upload } from 'lucide-vue-next';

const props = defineProps({
    kycProfile: { type: Object, required: true },
    documents: { type: Array, default: () => [] },
    requirements: { type: Array, default: () => [] },
});

const submitForm = useForm({});

const docFor = (docType) => props.documents.find((d) => d.document_type === docType);

const uploadDocument = (docType, event) => {
    const file = event.target.files?.[0];
    if (!file) return;

    useForm({
        document_type: docType,
        document_file: file,
    }).post(route('kyc.upload'), {
        forceFormData: true,
        preserveScroll: true,
    });
};

const submitForReview = () => {
    submitForm.post(route('kyc.submit'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="KYC Verification Center" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-slate-900">KYC Verification Center</h1>
                    <p class="text-xs text-slate-500 mt-1">Manage identity documents stored in encrypted private compliance storage.</p>
                </div>
                <StatusBadge :status="kycProfile.kyc_status" size="md" />
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
                <div v-if="$page.props.flash?.success" class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
                    {{ $page.props.flash.success }}
                </div>
                <div v-if="$page.props.errors?.kyc" class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
                    {{ $page.props.errors.kyc }}
                </div>

                <div v-if="kycProfile.reviewer_notes" class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs space-y-1">
                    <div class="font-bold">Compliance Reviewer Notes:</div>
                    <p>{{ kycProfile.reviewer_notes }}</p>
                </div>

                <FinCard title="Required & Optional Verification Documents">
                    <div class="space-y-4 text-xs">
                        <div
                            v-for="req in requirements"
                            :key="req.document_type"
                            class="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 flex flex-col sm:flex-row sm:items-center justify-between gap-4"
                        >
                            <div class="space-y-1">
                                <div class="flex items-center gap-2">
                                    <ShieldCheck class="h-4 w-4 text-blue-600 shrink-0" />
                                    <span class="font-bold text-slate-900">{{ req.label }}</span>
                                    <span v-if="req.is_required" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700">Required</span>
                                </div>
                                <p class="text-[11px] text-slate-500">{{ req.description }}</p>

                                <div v-if="docFor(req.document_type)" class="flex items-center gap-3 pt-1">
                                    <span class="inline-flex items-center gap-1 text-emerald-700 font-semibold">
                                        <FileCheck2 class="h-3.5 w-3.5" /> Uploaded ({{ docFor(req.document_type).document_status }})
                                    </span>
                                    <a :href="docFor(req.document_type).download_url" target="_blank" rel="noopener noreferrer" class="text-blue-600 font-bold hover:underline">
                                        View Private File
                                    </a>
                                </div>
                            </div>

                            <label class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white border border-slate-300 hover:border-blue-500 font-bold text-slate-700 cursor-pointer shrink-0">
                                <Upload class="h-3.5 w-3.5 text-blue-600" />
                                <span>{{ docFor(req.document_type) ? 'Replace File' : 'Upload File' }}</span>
                                <input type="file" accept="image/*,.pdf" capture="environment" @change="uploadDocument(req.document_type, $event)" class="hidden" />
                            </label>
                        </div>

                        <div v-if="['unsubmitted', 'correction_required', 'rejected'].includes(kycProfile.kyc_status)" class="pt-4 border-t border-slate-200 flex justify-end">
                            <button
                                type="button"
                                @click="submitForReview"
                                :disabled="submitForm.processing"
                                class="px-6 py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs shadow-sm disabled:opacity-50"
                            >
                                {{ submitForm.processing ? 'Submitting...' : 'Submit KYC for Compliance Review' }}
                            </button>
                        </div>
                    </div>
                </FinCard>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
