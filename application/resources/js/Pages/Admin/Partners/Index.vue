<script setup>
import FlashBanner from '@/Components/FlashBanner.vue';
import InputError from '@/Components/InputError.vue';
import Modal from '@/Components/Modal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Building2, CheckCircle2, Users } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps({
    partners: { type: Array, default: () => [] },
    countries: { type: Array, default: () => [] },
    users: { type: Array, default: () => [] },
    partnerTypes: { type: Array, default: () => [] },
    memberRoles: { type: Array, default: () => [] },
    memberStatuses: { type: Array, default: () => [] },
});

const partnerForm = useForm({
    name: '',
    partner_type: 'agency',
    registration_number: '',
    email: '',
    phone: '',
    business_address: '',
    country_id: '',
    state_id: '',
    lga_id: '',
    locality_id: '',
    district_id: '',
});

const memberPartner = ref(null);
const memberForm = useForm({
    user_id: '',
    role: 'member',
    status: 'active',
});

const geo = ref({ states: [], lgas: [], localities: [], districts: [] });
const geoCache = new Map();

const fetchGeo = async (routeName, params = {}) => {
    const url = route(routeName, params);
    if (geoCache.has(url)) return geoCache.get(url);
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    const json = res.ok ? await res.json() : { data: [] };
    const rows = json.data || [];
    geoCache.set(url, rows);
    return rows;
};

const onCountryChange = async () => {
    partnerForm.state_id = '';
    partnerForm.lga_id = '';
    partnerForm.locality_id = '';
    partnerForm.district_id = '';
    geo.value = { states: [], lgas: [], localities: [], districts: [] };
    if (partnerForm.country_id) {
        geo.value.states = await fetchGeo('geography.states', { country_id: partnerForm.country_id });
    }
};

const onStateChange = async () => {
    partnerForm.lga_id = '';
    partnerForm.locality_id = '';
    partnerForm.district_id = '';
    geo.value.lgas = [];
    geo.value.localities = [];
    geo.value.districts = [];
    if (partnerForm.state_id) {
        [geo.value.lgas, geo.value.localities] = await Promise.all([
            fetchGeo('geography.lgas', { state_id: partnerForm.state_id }),
            fetchGeo('geography.localities', { state_id: partnerForm.state_id }),
        ]);
    }
};

const onLgaChange = async () => {
    partnerForm.locality_id = '';
    partnerForm.district_id = '';
    geo.value.districts = [];
    if (partnerForm.state_id) {
        geo.value.localities = await fetchGeo('geography.localities', {
            state_id: partnerForm.state_id,
            ...(partnerForm.lga_id ? { lga_id: partnerForm.lga_id } : {}),
        });
    }
};

const onLocalityChange = async () => {
    partnerForm.district_id = '';
    geo.value.districts = [];
    if (partnerForm.locality_id) {
        geo.value.districts = await fetchGeo('geography.districts', { locality_id: partnerForm.locality_id });
    }
};

const submitPartner = () => {
    partnerForm.post(route('admin.partners.store'), {
        preserveScroll: true,
        onSuccess: () => partnerForm.reset('name', 'registration_number', 'email', 'phone', 'business_address'),
    });
};

const verifyPartner = (partner, status) => {
    router.patch(route('admin.partners.verify', partner.id), { verification_status: status }, { preserveScroll: true });
};

const openMembersModal = (partner) => {
    memberPartner.value = partner;
    memberForm.reset();
    memberForm.clearErrors();
};

const submitMember = () => {
    if (!memberPartner.value) return;
    memberForm.post(route('admin.partners.members.store', memberPartner.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            memberForm.reset();
            memberPartner.value = null;
        },
    });
};

const removeMember = (partner, membership) => {
    router.delete(route('admin.partners.members.destroy', [partner.id, membership.id]), { preserveScroll: true });
};

const feedModalPartner = ref(null);
const feedForm = useForm({
    name: '',
    source_type: 'json_push',
});

const openFeedModal = (partner) => {
    feedModalPartner.value = partner;
    feedForm.reset();
    feedForm.clearErrors();
};

const submitFeed = () => {
    if (!feedModalPartner.value) return;
    feedForm.post(route('admin.partners.feeds.store', feedModalPartner.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            feedModalPartner.value = null;
            feedForm.reset();
        },
    });
};

const updateFeedStatus = (partner, feed, status) => {
    router.patch(route('admin.partners.feeds.status', [partner.id, feed.id]), { status }, { preserveScroll: true });
};

const csvModalTarget = ref(null);
const csvForm = useForm({
    file: null,
});

const openCsvModal = (partner, feed) => {
    csvModalTarget.value = { partner, feed };
    csvForm.reset();
    csvForm.clearErrors();
};

const submitAdminCsv = () => {
    if (!csvModalTarget.value) return;
    csvForm.post(route('admin.partners.feeds.upload_csv', [csvModalTarget.value.partner.id, csvModalTarget.value.feed.id]), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            csvModalTarget.value = null;
            csvForm.reset();
        },
    });
};

const apiModalTarget = ref(null);
const apiForm = useForm({
    endpoint_url: '',
    auth_type: 'none',
    auth_header_name: '',
    secret: '',
    sync_interval_minutes: '',
});

const openApiModal = (partner, feed) => {
    apiModalTarget.value = { partner, feed };
    apiForm.endpoint_url = feed.api_config?.endpoint_url || '';
    apiForm.auth_type = feed.api_config?.auth_type || 'none';
    apiForm.auth_header_name = feed.api_config?.auth_header_name || '';
    apiForm.secret = '';
    apiForm.sync_interval_minutes = feed.api_config?.sync_interval_minutes || '';
    apiForm.clearErrors();
};

const submitApiConfig = () => {
    if (!apiModalTarget.value) return;
    apiForm.patch(route('admin.partners.feeds.api_config', [apiModalTarget.value.partner.id, apiModalTarget.value.feed.id]), {
        preserveScroll: true,
        onSuccess: () => {
            apiModalTarget.value = null;
            apiForm.reset('secret');
        },
    });
};

const triggerApiSync = (partner, feed) => {
    router.post(route('admin.partners.feeds.sync', [partner.id, feed.id]), {}, { preserveScroll: true });
};
</script>

<template>
    <Head title="Institutional Partners — PropertyPro Admin" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="font-bold text-xl text-slate-900 leading-tight flex items-center gap-2">
                        <Building2 class="h-5 w-5 text-blue-600" />
                        Institutional Partners &amp; Agencies
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">Manage partner verification, geographic scope, and user memberships.</p>
                </div>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <FlashBanner />

            <div v-if="$page.props.errors?.geography || $page.props.errors?.partner || $page.props.errors?.membership || $page.props.errors?.feed || $page.props.errors?.file" class="p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl text-xs font-semibold">
                {{ $page.props.errors.geography || $page.props.errors.partner || $page.props.errors.membership || $page.props.errors.feed || $page.props.errors.file }}
            </div>

            <!-- Register Partner -->
            <form @submit.prevent="submitPartner" class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm space-y-4 text-xs">
                <h3 class="text-sm font-bold text-slate-900">Register New Partner</h3>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Partner Name *</label>
                        <input v-model="partnerForm.name" type="text" required class="w-full text-xs rounded-xl border-slate-200" />
                        <InputError :message="partnerForm.errors.name" class="mt-1" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Type *</label>
                        <select v-model="partnerForm.partner_type" class="w-full text-xs rounded-xl border-slate-200">
                            <option v-for="t in partnerTypes" :key="t" :value="t">{{ t }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Registration #</label>
                        <input v-model="partnerForm.registration_number" type="text" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Country</label>
                        <select v-model="partnerForm.country_id" @change="onCountryChange" class="w-full text-xs rounded-xl border-slate-200">
                            <option value="">Optional Country</option>
                            <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">State</label>
                        <select v-model="partnerForm.state_id" @change="onStateChange" :disabled="!partnerForm.country_id" class="w-full text-xs rounded-xl border-slate-200 disabled:bg-slate-100">
                            <option value="">Optional State</option>
                            <option v-for="s in geo.states" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">LGA</label>
                        <select v-model="partnerForm.lga_id" @change="onLgaChange" :disabled="!partnerForm.state_id" class="w-full text-xs rounded-xl border-slate-200 disabled:bg-slate-100">
                            <option value="">Optional LGA</option>
                            <option v-for="l in geo.lgas" :key="l.id" :value="l.id">{{ l.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Locality</label>
                        <select v-model="partnerForm.locality_id" @change="onLocalityChange" :disabled="!partnerForm.state_id" class="w-full text-xs rounded-xl border-slate-200 disabled:bg-slate-100">
                            <option value="">Optional Locality</option>
                            <option v-for="loc in geo.localities" :key="loc.id" :value="loc.id">{{ loc.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">District</label>
                        <select v-model="partnerForm.district_id" :disabled="!partnerForm.locality_id" class="w-full text-xs rounded-xl border-slate-200 disabled:bg-slate-100">
                            <option value="">Optional District</option>
                            <option v-for="d in geo.districts" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button type="submit" :disabled="partnerForm.processing" class="w-full py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold">
                            Create Partner
                        </button>
                    </div>
                </div>
            </form>

            <!-- Partners Table -->
            <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Partner</th>
                            <th class="px-4 py-3">Geography</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Members</th>
                            <th class="px-4 py-3">Listing Feeds</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="p in partners" :key="p.id">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ p.name }}</div>
                                <div class="text-[11px] text-slate-500">{{ p.partner_type }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ p.location_label || '—' }}</td>
                            <td class="px-4 py-3 uppercase font-bold text-[11px]">{{ p.verification_status }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    <span v-for="m in p.memberships" :key="m.id" class="px-2 py-0.5 rounded bg-slate-100 text-[11px]">
                                        {{ m.name }} ({{ m.role }})
                                        <button type="button" @click="removeMember(p, m)" class="text-rose-600 ml-1 font-bold">&times;</button>
                                    </span>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div v-if="!p.feeds || p.feeds.length === 0" class="text-slate-400">—</div>
                                <div v-else class="space-y-1.5">
                                    <div v-for="f in p.feeds" :key="f.id" class="p-2 rounded-xl bg-slate-50 border border-slate-200/70 space-y-1">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold text-slate-800">{{ f.name }} <span class="font-normal text-slate-500">({{ f.source_type }})</span></span>
                                            <span class="uppercase font-bold text-[10px] px-1.5 py-0.5 rounded" :class="f.status === 'active' ? 'bg-emerald-100 text-emerald-700' : (f.status === 'paused' ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700')">{{ f.status }}</span>
                                        </div>
                                        <div class="text-[10px] text-slate-500 flex flex-wrap gap-x-2">
                                            <span>Imp: {{ f.counts.imported }}</span>
                                            <span>Upd: {{ f.counts.updated }}</span>
                                            <span>Skip: {{ f.counts.skipped_unchanged }}</span>
                                            <span :class="f.counts.rejected > 0 ? 'text-rose-600 font-bold' : ''">Rej: {{ f.counts.rejected }}</span>
                                            <span v-if="f.last_ingested_at">· {{ f.last_ingested_at }}</span>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-2 text-[11px]">
                                            <button v-if="f.status !== 'active'" type="button" @click="updateFeedStatus(p, f, 'active')" class="text-emerald-600 font-bold hover:underline">Activate</button>
                                            <button v-if="f.status !== 'paused'" type="button" @click="updateFeedStatus(p, f, 'paused')" class="text-amber-600 font-bold hover:underline">Pause</button>
                                            <button v-if="f.status !== 'disabled'" type="button" @click="updateFeedStatus(p, f, 'disabled')" class="text-rose-600 font-bold hover:underline">Disable</button>
                                            <button v-if="f.source_type === 'csv_upload' && f.status === 'active'" type="button" @click="openCsvModal(p, f)" class="text-blue-600 font-bold hover:underline">Upload CSV</button>
                                            <button v-if="f.source_type === 'api_pull'" type="button" @click="openApiModal(p, f)" class="text-slate-700 font-bold hover:underline">Configure API</button>
                                            <button v-if="f.source_type === 'api_pull' && f.status === 'active' && f.api_config?.endpoint_url" type="button" @click="triggerApiSync(p, f)" class="text-emerald-700 font-bold hover:underline">Sync Now</button>
                                            <Link :href="route('admin.partners.feeds.imports', [p.id, f.id])" class="text-indigo-600 font-bold hover:underline">Review Imports</Link>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right space-x-2">
                                <button v-if="p.verification_status !== 'verified'" type="button" @click="verifyPartner(p, 'verified')" class="text-emerald-600 font-bold hover:underline inline-flex items-center gap-1">
                                    <CheckCircle2 class="h-3 w-3" /> Verify
                                </button>
                                <button v-if="p.verification_status !== 'suspended'" type="button" @click="verifyPartner(p, 'suspended')" class="text-amber-600 font-bold hover:underline">Suspend</button>
                                <button type="button" @click="openMembersModal(p)" class="text-blue-600 font-bold hover:underline inline-flex items-center gap-1">
                                    <Users class="h-3 w-3" /> Add Member
                                </button>
                                <button type="button" @click="openFeedModal(p)" class="text-indigo-600 font-bold hover:underline">
                                    + Feed
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <Modal :show="Boolean(memberPartner)" max-width="md" @close="memberPartner = null">
            <div v-if="memberPartner" class="p-6 space-y-4 text-xs">
                <h3 class="text-base font-bold text-slate-900">Add Member to {{ memberPartner.name }}</h3>
                <form @submit.prevent="submitMember" class="space-y-3">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">User *</label>
                        <select v-model="memberForm.user_id" required class="w-full text-xs rounded-xl border-slate-200">
                            <option value="">Select User</option>
                            <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }} ({{ u.email }})</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Role *</label>
                        <select v-model="memberForm.role" class="w-full text-xs rounded-xl border-slate-200">
                            <option v-for="r in memberRoles" :key="r" :value="r">{{ r }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Status *</label>
                        <select v-model="memberForm.status" class="w-full text-xs rounded-xl border-slate-200">
                            <option v-for="s in memberStatuses" :key="s" :value="s">{{ s }}</option>
                        </select>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="memberPartner = null" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Cancel</button>
                        <button type="submit" :disabled="memberForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold">Save Member</button>
                    </div>
                </form>
            </div>
        </Modal>
        <Modal :show="Boolean(feedModalPartner)" max-width="md" @close="feedModalPartner = null">
            <div v-if="feedModalPartner" class="p-6 space-y-4 text-xs">
                <h3 class="text-base font-bold text-slate-900">Register Listing Feed for {{ feedModalPartner.name }}</h3>
                <form @submit.prevent="submitFeed" class="space-y-3">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Feed Name *</label>
                        <input v-model="feedForm.name" type="text" required class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Source Type *</label>
                        <select v-model="feedForm.source_type" class="w-full text-xs rounded-xl border-slate-200">
                            <option value="json_push">json_push</option>
                            <option value="csv_upload">csv_upload</option>
                            <option value="api_pull">api_pull</option>
                        </select>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="feedModalPartner = null" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Cancel</button>
                        <button type="submit" :disabled="feedForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold">Create Feed</button>
                    </div>
                </form>
            </div>
        </Modal>
        <Modal :show="Boolean(csvModalTarget)" max-width="md" @close="csvModalTarget = null">
            <div v-if="csvModalTarget" class="p-6 space-y-4 text-xs">
                <h3 class="text-base font-bold text-slate-900">Upload CSV for {{ csvModalTarget.feed.name }}</h3>
                <form @submit.prevent="submitAdminCsv" class="space-y-3">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">CSV File (.csv) *</label>
                        <input type="file" accept=".csv,text/csv" required @change="(e) => { csvForm.file = e.target.files[0] || null; }" class="w-full text-xs" />
                        <div v-if="csvForm.errors.file" class="text-rose-600 mt-1">{{ csvForm.errors.file }}</div>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="csvModalTarget = null" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Cancel</button>
                        <button type="submit" :disabled="csvForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold">Upload CSV</button>
                    </div>
                </form>
            </div>
        </Modal>
        <Modal :show="Boolean(apiModalTarget)" max-width="md" @close="apiModalTarget = null">
            <div v-if="apiModalTarget" class="p-6 space-y-4 text-xs">
                <h3 class="text-base font-bold text-slate-900">Configure API Pull — {{ apiModalTarget.feed.name }}</h3>
                <form @submit.prevent="submitApiConfig" class="space-y-3">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">HTTPS Endpoint URL *</label>
                        <input v-model="apiForm.endpoint_url" type="url" required placeholder="https://partner.example.com/listings.json" class="w-full text-xs rounded-xl border-slate-200" />
                        <div v-if="apiForm.errors.endpoint_url" class="text-rose-600 mt-1">{{ apiForm.errors.endpoint_url }}</div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Auth Type *</label>
                        <select v-model="apiForm.auth_type" class="w-full text-xs rounded-xl border-slate-200">
                            <option value="none">None</option>
                            <option value="bearer_token">Bearer Token</option>
                            <option value="api_key_header">API Key Header</option>
                        </select>
                    </div>
                    <div v-if="apiForm.auth_type === 'api_key_header'">
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Header Name *</label>
                        <input v-model="apiForm.auth_header_name" type="text" required placeholder="X-Api-Key" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div v-if="apiForm.auth_type !== 'none'">
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">
                            Secret / Token {{ apiModalTarget.feed.api_config?.has_credentials ? '(Leave blank to keep existing)' : '' }}
                        </label>
                        <input v-model="apiForm.secret" type="password" autocomplete="new-password" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Sync Interval (Minutes, 15–1440)</label>
                        <input v-model="apiForm.sync_interval_minutes" type="number" min="15" max="1440" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="apiModalTarget = null" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Cancel</button>
                        <button type="submit" :disabled="apiForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold">Save API Config</button>
                    </div>
                </form>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
