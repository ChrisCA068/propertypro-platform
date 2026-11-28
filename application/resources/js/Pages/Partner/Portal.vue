<script setup>
import FlashBanner from '@/Components/FlashBanner.vue';
import Modal from '@/Components/Modal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Building2, Upload } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    partners: { type: Array, default: () => [] },
    selectedPartnerId: { type: Number, default: null },
});

const activePartnerId = ref(props.selectedPartnerId);
const activePartner = computed(() => props.partners.find((p) => p.id === activePartnerId.value) || props.partners[0] || null);

const selectPartner = (partnerId) => {
    activePartnerId.value = partnerId;
    router.get(route('partner.portal.index'), { partner_id: partnerId }, { preserveState: true, replace: true });
};

const submitModalFeed = ref(null);
const ingestForm = useForm({
    payload_json: '',
});

const openSubmitModal = (feed) => {
    submitModalFeed.value = feed;
    ingestForm.reset();
    ingestForm.clearErrors();
};

const submitBatch = () => {
    if (!activePartner.value || !submitModalFeed.value) return;
    ingestForm.post(route('partner.feeds.ingest', [activePartner.value.id, submitModalFeed.value.id]), {
        preserveScroll: true,
        onSuccess: () => {
            submitModalFeed.value = null;
            ingestForm.reset();
        },
    });
};

const csvModalFeed = ref(null);
const csvForm = useForm({
    file: null,
});

const openCsvModal = (feed) => {
    csvModalFeed.value = feed;
    csvForm.reset();
    csvForm.clearErrors();
};

const submitCsv = () => {
    if (!activePartner.value || !csvModalFeed.value) return;
    csvForm.post(route('partner.feeds.upload_csv', [activePartner.value.id, csvModalFeed.value.id]), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            csvModalFeed.value = null;
            csvForm.reset();
        },
    });
};

const showCreateFeedModal = ref(false);
const createFeedForm = useForm({
    name: '',
    source_type: 'json_push',
});

const openCreateFeedModal = () => {
    createFeedForm.reset();
    createFeedForm.clearErrors();
    showCreateFeedModal.value = true;
};

const submitCreateFeed = () => {
    if (!activePartner.value) return;
    createFeedForm.post(route('partner.feeds.store', activePartner.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showCreateFeedModal.value = false;
            createFeedForm.reset();
        },
    });
};

const updateFeedStatus = (feed, status) => {
    if (!activePartner.value) return;
    router.patch(route('partner.feeds.status', [activePartner.value.id, feed.id]), { status }, { preserveScroll: true });
};
</script>

<template>
    <Head title="Partner Workspace — PropertyPro" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="font-bold text-xl text-slate-900 leading-tight flex items-center gap-2">
                        <Building2 class="h-5 w-5 text-blue-600" />
                        Partner Listing Portal
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">Monitor your verified partner listing feeds, import statuses, and submit JSON listing batches (max 100 items, imported as DRAFT).</p>
                </div>

                <div v-if="partners.length > 1" class="text-xs">
                    <select v-model="activePartnerId" @change="selectPartner(activePartnerId)" class="text-xs rounded-xl border-slate-200">
                        <option v-for="p in partners" :key="p.id" :value="p.id">{{ p.name }} ({{ p.member_role }})</option>
                    </select>
                </div>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <FlashBanner />

            <div v-if="$page.props.errors?.feed || $page.props.errors?.file" class="p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl text-xs font-semibold">
                {{ $page.props.errors.feed || $page.props.errors.file }}
            </div>

            <div v-if="!activePartner" class="bg-white p-8 rounded-2xl border border-slate-200/80 text-center text-xs text-slate-500">
                You do not currently have an active membership on a verified institutional partner.
            </div>

            <template v-else>
                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 flex flex-wrap items-center justify-between gap-4 text-xs">
                    <div>
                        <div class="text-base font-bold text-slate-900">{{ activePartner.name }}</div>
                        <div class="text-slate-500 mt-0.5">
                            Type: <span class="font-semibold">{{ activePartner.partner_type }}</span>
                            · Your Role: <span class="uppercase font-bold text-blue-700">{{ activePartner.member_role }}</span>
                            <span v-if="!activePartner.can_submit" class="ml-2 px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-bold text-[10px]">Read-Only Access</span>
                        </div>
                    </div>
                    <button
                        v-if="activePartner.can_submit"
                        type="button"
                        @click="openCreateFeedModal"
                        class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold"
                    >
                        + Register Feed
                    </button>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Feed</th>
                                <th class="px-4 py-3">Source / Status</th>
                                <th class="px-4 py-3">Import Summary</th>
                                <th class="px-4 py-3">Last Ingested</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-if="!activePartner.feeds || activePartner.feeds.length === 0">
                                <td colspan="5" class="px-4 py-8 text-center text-slate-400">No listing feeds registered for this partner yet.</td>
                            </tr>
                            <tr v-for="f in activePartner.feeds" :key="f.id">
                                <td class="px-4 py-3 font-bold text-slate-900">{{ f.name }}</td>
                                <td class="px-4 py-3">
                                    <span class="text-slate-600 mr-2">{{ f.source_type }}</span>
                                    <span class="uppercase font-bold text-[10px] px-2 py-0.5 rounded" :class="f.status === 'active' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'">{{ f.status }}</span>
                                </td>
                                <td class="px-4 py-3 text-[11px] text-slate-600 space-x-2">
                                    <span>Imported: <strong>{{ f.counts.imported }}</strong></span>
                                    <span>Updated: <strong>{{ f.counts.updated }}</strong></span>
                                    <span>Skipped: <strong>{{ f.counts.skipped_unchanged }}</strong></span>
                                    <span :class="f.counts.rejected > 0 ? 'text-rose-600 font-bold' : ''">Rejected: {{ f.counts.rejected }}</span>
                                </td>
                                <td class="px-4 py-3 text-slate-500">{{ f.last_ingested_at || '—' }}</td>
                                <td class="px-4 py-3 text-right space-x-3">
                                    <Link :href="route('partner.feeds.imports', [activePartner.id, f.id])" class="text-indigo-600 font-bold hover:underline">
                                        View Imports
                                    </Link>
                                    <template v-if="activePartner.can_submit">
                                        <button
                                            v-if="f.status === 'active'"
                                            type="button"
                                            @click="updateFeedStatus(f, 'paused')"
                                            class="text-amber-600 font-bold hover:underline"
                                        >
                                            Pause
                                        </button>
                                        <button
                                            v-else-if="f.status === 'paused'"
                                            type="button"
                                            @click="updateFeedStatus(f, 'active')"
                                            class="text-emerald-600 font-bold hover:underline"
                                        >
                                            Activate
                                        </button>
                                        <span v-else class="text-rose-600 font-bold text-[10px] uppercase">Disabled by Admin</span>
                                    </template>
                                    <button
                                        v-if="activePartner.can_submit && f.source_type === 'json_push' && f.status === 'active'"
                                        type="button"
                                        @click="openSubmitModal(f)"
                                        class="inline-flex items-center gap-1 text-blue-600 font-bold hover:underline"
                                    >
                                        <Upload class="h-3 w-3" /> Submit JSON
                                    </button>
                                    <button
                                        v-if="activePartner.can_submit && f.source_type === 'csv_upload' && f.status === 'active'"
                                        type="button"
                                        @click="openCsvModal(f)"
                                        class="inline-flex items-center gap-1 text-emerald-600 font-bold hover:underline"
                                    >
                                        <Upload class="h-3 w-3" /> Upload CSV
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </div>

        <Modal :show="Boolean(submitModalFeed)" max-width="lg" @close="submitModalFeed = null">
            <div v-if="submitModalFeed" class="p-6 space-y-4 text-xs">
                <h3 class="text-base font-bold text-slate-900">Submit JSON Batch — {{ submitModalFeed.name }}</h3>
                <p class="text-slate-500">Paste a JSON array of up to 100 listing objects. New listings always enter as <strong>DRAFT</strong> for admin review.</p>
                <form @submit.prevent="submitBatch" class="space-y-3">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">JSON Array Payload *</label>
                        <textarea v-model="ingestForm.payload_json" rows="8" required placeholder='[{"external_listing_id": "EXT-1", ...}]' class="w-full font-mono text-xs rounded-xl border-slate-200" />
                        <div v-if="ingestForm.errors.payload_json || ingestForm.errors.items" class="text-rose-600 mt-1">
                            {{ ingestForm.errors.payload_json || ingestForm.errors.items }}
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="submitModalFeed = null" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Cancel</button>
                        <button type="submit" :disabled="ingestForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold">Submit Batch</button>
                    </div>
                </form>
            </div>
        </Modal>

        <Modal :show="Boolean(csvModalFeed)" max-width="md" @close="csvModalFeed = null">
            <div v-if="csvModalFeed" class="p-6 space-y-4 text-xs">
                <h3 class="text-base font-bold text-slate-900">Upload CSV Batch — {{ csvModalFeed.name }}</h3>
                <p class="text-slate-500">Upload a UTF-8 `.csv` file (max 2 MB, up to 100 rows). New listings always enter as <strong>DRAFT</strong>.</p>
                <form @submit.prevent="submitCsv" class="space-y-3">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">CSV File (.csv) *</label>
                        <input type="file" accept=".csv,text/csv" required @change="(e) => { csvForm.file = e.target.files[0] || null; }" class="w-full text-xs" />
                        <div v-if="csvForm.errors.file" class="text-rose-600 mt-1">{{ csvForm.errors.file }}</div>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="csvModalFeed = null" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Cancel</button>
                        <button type="submit" :disabled="csvForm.processing" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold">Upload CSV</button>
                    </div>
                </form>
            </div>
        </Modal>

        <Modal :show="showCreateFeedModal" max-width="md" @close="showCreateFeedModal = false">
            <div class="p-6 space-y-4 text-xs">
                <h3 class="text-base font-bold text-slate-900">Register Listing Feed</h3>
                <form @submit.prevent="submitCreateFeed" class="space-y-3">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Feed Name *</label>
                        <input v-model="createFeedForm.name" type="text" required maxlength="150" class="w-full text-xs rounded-xl border-slate-200" />
                        <div v-if="createFeedForm.errors.name" class="text-rose-600 mt-1">{{ createFeedForm.errors.name }}</div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Source Type *</label>
                        <select v-model="createFeedForm.source_type" class="w-full text-xs rounded-xl border-slate-200">
                            <option value="json_push">json_push</option>
                            <option value="csv_upload">csv_upload</option>
                        </select>
                        <div v-if="createFeedForm.errors.source_type" class="text-rose-600 mt-1">{{ createFeedForm.errors.source_type }}</div>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="showCreateFeedModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Cancel</button>
                        <button type="submit" :disabled="createFeedForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold">Create Feed</button>
                    </div>
                </form>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
