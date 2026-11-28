<script setup>
import FlashBanner from '@/Components/FlashBanner.vue';
import InputError from '@/Components/InputError.vue';
import Modal from '@/Components/Modal.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Building2, Layers, MapPin, Pencil, Plus } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps({
    estates: Object,
    filters: Object,
    statuses: Array,
    countries: {
        type: Array,
        default: () => [],
    },
});

const showCreateEstate = ref(false);
const editingEstate = ref(null);
const phaseModalEstate = ref(null);

const estateForm = useForm({
    name: '',
    code: '',
    location_address: '',
    city: 'Lagos',
    state: 'Lagos',
    country: 'Nigeria',
    country_id: '',
    state_id: '',
    lga_id: '',
    locality_id: '',
    district_id: '',
    total_area_sqm: '',
    title_document_type: 'Certificate of Occupancy (C of O)',
    title_status: 'verified',
    description: '',
    is_featured: false,
    status: 'active',
});

const editEstateForm = useForm({
    name: '',
    location_address: '',
    city: '',
    state: '',
    country: 'Nigeria',
    country_id: '',
    state_id: '',
    lga_id: '',
    locality_id: '',
    district_id: '',
    total_area_sqm: '',
    title_document_type: '',
    title_status: 'verified',
    description: '',
    is_featured: false,
    status: 'active',
});

const phaseForm = useForm({
    name: '',
    code: '',
    description: '',
    sort_order: 1,
});

const fieldClass = (hasError, extra = '') => {
    const base = 'w-full text-xs rounded-xl transition focus:outline-none focus:ring-2';
    const state = hasError
        ? 'border-rose-400 bg-rose-50/40 focus:border-rose-500 focus:ring-rose-500/30'
        : 'border-slate-200 focus:border-blue-500 focus:ring-blue-500/30';
    return `${base} ${state} ${extra}`.trim();
};

const submitEstate = () => {
    estateForm.post(route('admin.estates.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showCreateEstate.value = false;
            estateForm.reset();
        },
    });
};

const geoCache = new Map();
const createGeo = ref({ states: [], lgas: [], localities: [], districts: [] });
const editGeo = ref({ states: [], lgas: [], localities: [], districts: [] });

const fetchGeo = async (routeName, params = {}) => {
    const url = route(routeName, params);
    if (geoCache.has(url)) return geoCache.get(url);
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    const json = res.ok ? await res.json() : { data: [] };
    const rows = json.data || [];
    geoCache.set(url, rows);
    return rows;
};

const onEstateGeoCountryChange = async (targetForm, geoStateRef) => {
    targetForm.state_id = '';
    targetForm.lga_id = '';
    targetForm.locality_id = '';
    targetForm.district_id = '';
    geoStateRef.value = { states: [], lgas: [], localities: [], districts: [] };
    if (targetForm.country_id) {
        geoStateRef.value.states = await fetchGeo('geography.states', { country_id: targetForm.country_id });
    }
};

const onEstateGeoStateChange = async (targetForm, geoStateRef) => {
    targetForm.lga_id = '';
    targetForm.locality_id = '';
    targetForm.district_id = '';
    geoStateRef.value.lgas = [];
    geoStateRef.value.localities = [];
    geoStateRef.value.districts = [];
    if (targetForm.state_id) {
        [geoStateRef.value.lgas, geoStateRef.value.localities] = await Promise.all([
            fetchGeo('geography.lgas', { state_id: targetForm.state_id }),
            fetchGeo('geography.localities', { state_id: targetForm.state_id }),
        ]);
    }
};

const onEstateGeoLgaChange = async (targetForm, geoStateRef) => {
    targetForm.locality_id = '';
    targetForm.district_id = '';
    geoStateRef.value.districts = [];
    if (targetForm.state_id) {
        geoStateRef.value.localities = await fetchGeo('geography.localities', {
            state_id: targetForm.state_id,
            ...(targetForm.lga_id ? { lga_id: targetForm.lga_id } : {}),
        });
    }
};

const onEstateGeoLocalityChange = async (targetForm, geoStateRef) => {
    targetForm.district_id = '';
    geoStateRef.value.districts = [];
    if (targetForm.locality_id) {
        geoStateRef.value.districts = await fetchGeo('geography.districts', { locality_id: targetForm.locality_id });
    }
};

const openEditEstate = async (estate) => {
    editingEstate.value = estate;
    editEstateForm.clearErrors();
    editEstateForm.name = estate.name || '';
    editEstateForm.location_address = estate.location_address || '';
    editEstateForm.city = estate.city || '';
    editEstateForm.state = estate.state || '';
    editEstateForm.country = estate.country || 'Nigeria';
    editEstateForm.country_id = estate.country_id || '';
    editEstateForm.state_id = estate.state_id || '';
    editEstateForm.lga_id = estate.lga_id || '';
    editEstateForm.locality_id = estate.locality_id || '';
    editEstateForm.district_id = estate.district_id || '';
    editEstateForm.total_area_sqm = estate.total_area_sqm ?? '';
    editEstateForm.title_document_type = estate.title_document_type || '';
    editEstateForm.title_status = estate.title_status || 'verified';
    editEstateForm.description = estate.description || '';
    editEstateForm.is_featured = Boolean(estate.is_featured);
    editEstateForm.status = estate.status || 'active';

    editGeo.value = { states: [], lgas: [], localities: [], districts: [] };
    if (editEstateForm.country_id) {
        editGeo.value.states = await fetchGeo('geography.states', { country_id: editEstateForm.country_id });
    }
    if (editEstateForm.state_id) {
        [editGeo.value.lgas, editGeo.value.localities] = await Promise.all([
            fetchGeo('geography.lgas', { state_id: editEstateForm.state_id }),
            fetchGeo('geography.localities', {
                state_id: editEstateForm.state_id,
                ...(editEstateForm.lga_id ? { lga_id: editEstateForm.lga_id } : {}),
            }),
        ]);
    }
    if (editEstateForm.locality_id) {
        editGeo.value.districts = await fetchGeo('geography.districts', { locality_id: editEstateForm.locality_id });
    }
};

const closeEditEstate = () => {
    editingEstate.value = null;
    editEstateForm.clearErrors();
};

const submitEditEstate = () => {
    if (!editingEstate.value) return;
    editEstateForm.put(route('admin.estates.update', editingEstate.value.uuid), {
        preserveScroll: true,
        onSuccess: () => {
            editingEstate.value = null;
        },
    });
};

const openPhaseModal = (estate) => {
    phaseModalEstate.value = estate;
    phaseForm.reset();
    phaseForm.clearErrors();
};

const submitPhase = () => {
    if (!phaseModalEstate.value) return;
    phaseForm.post(route('admin.estates.phases.store', phaseModalEstate.value.uuid), {
        preserveScroll: true,
        onSuccess: () => {
            phaseModalEstate.value = null;
            phaseForm.reset();
        },
    });
};
</script>

<template>
    <Head title="Estate & Phase Inventory Management" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 class="font-bold text-xl text-slate-900 leading-tight flex items-center gap-2">
                        <Building2 class="h-5 w-5 text-blue-600" aria-hidden="true" />
                        Estate &amp; Phase Management
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">Register master real estate developments, phases/blocks, and link inventory properties</p>
                </div>
                <div class="flex items-center gap-2">
                    <Link
                        :href="route('admin.properties.index')"
                        class="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-xl hover:bg-slate-50"
                    >
                        Manage Properties
                    </Link>
                    <button
                        type="button"
                        @click="showCreateEstate = !showCreateEstate"
                        class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl flex items-center gap-1.5 shadow-sm"
                    >
                        <Plus class="h-4 w-4" aria-hidden="true" /> New Estate
                    </button>
                </div>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <FlashBanner :include-flash="false" :error-keys="['estate', 'phase']" />

            <!-- Create Estate Form -->
            <div v-if="showCreateEstate" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
                <h3 class="text-sm font-bold text-slate-900">Register New Estate</h3>
                <form @submit.prevent="submitEstate" class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                    <div>
                        <label for="create-estate-name" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Estate Name *</label>
                        <input
                            id="create-estate-name"
                            v-model="estateForm.name"
                            type="text"
                            required
                            :aria-invalid="Boolean(estateForm.errors.name)"
                            :class="fieldClass(Boolean(estateForm.errors.name))"
                        />
                        <InputError :message="estateForm.errors.name" class="mt-1" />
                    </div>
                    <div>
                        <label for="create-estate-code" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Code</label>
                        <input
                            id="create-estate-code"
                            v-model="estateForm.code"
                            type="text"
                            placeholder="e.g. EST-LEKKI01"
                            :aria-invalid="Boolean(estateForm.errors.code)"
                            :class="fieldClass(Boolean(estateForm.errors.code), 'font-mono uppercase')"
                        />
                        <InputError :message="estateForm.errors.code" class="mt-1" />
                    </div>
                    <div>
                        <label for="create-estate-status" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Status</label>
                        <select
                            id="create-estate-status"
                            v-model="estateForm.status"
                            :aria-invalid="Boolean(estateForm.errors.status)"
                            :class="fieldClass(Boolean(estateForm.errors.status))"
                        >
                            <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
                        </select>
                        <InputError :message="estateForm.errors.status" class="mt-1" />
                    </div>
                    <div class="md:col-span-2">
                        <label for="create-estate-address" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Street Address *</label>
                        <input
                            id="create-estate-address"
                            v-model="estateForm.location_address"
                            type="text"
                            required
                            :aria-invalid="Boolean(estateForm.errors.location_address)"
                            :class="fieldClass(Boolean(estateForm.errors.location_address))"
                        />
                        <InputError :message="estateForm.errors.location_address" class="mt-1" />
                    </div>
                    <div>
                        <label for="create-estate-title" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Title Instrument</label>
                        <input
                            id="create-estate-title"
                            v-model="estateForm.title_document_type"
                            type="text"
                            :aria-invalid="Boolean(estateForm.errors.title_document_type)"
                            :class="fieldClass(Boolean(estateForm.errors.title_document_type))"
                        />
                        <InputError :message="estateForm.errors.title_document_type" class="mt-1" />
                    </div>
                    <div v-if="estateForm.errors.geography" class="md:col-span-3 p-3 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl text-xs font-semibold">
                        {{ estateForm.errors.geography }}
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Country (Hierarchy)</label>
                        <select v-model="estateForm.country_id" @change="onEstateGeoCountryChange(estateForm, createGeo)" :class="fieldClass(false)">
                            <option value="">Optional Country</option>
                            <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">State (Hierarchy)</label>
                        <select v-model="estateForm.state_id" @change="onEstateGeoStateChange(estateForm, createGeo)" :disabled="!estateForm.country_id" :class="fieldClass(false, 'disabled:bg-slate-100')">
                            <option value="">Optional State</option>
                            <option v-for="s in createGeo.states" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">LGA</label>
                        <select v-model="estateForm.lga_id" @change="onEstateGeoLgaChange(estateForm, createGeo)" :disabled="!estateForm.state_id" :class="fieldClass(false, 'disabled:bg-slate-100')">
                            <option value="">Optional LGA</option>
                            <option v-for="l in createGeo.lgas" :key="l.id" :value="l.id">{{ l.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Locality</label>
                        <select v-model="estateForm.locality_id" @change="onEstateGeoLocalityChange(estateForm, createGeo)" :disabled="!estateForm.state_id" :class="fieldClass(false, 'disabled:bg-slate-100')">
                            <option value="">Optional Locality</option>
                            <option v-for="loc in createGeo.localities" :key="loc.id" :value="loc.id">{{ loc.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">District</label>
                        <select v-model="estateForm.district_id" :disabled="!estateForm.locality_id" :class="fieldClass(false, 'disabled:bg-slate-100')">
                            <option value="">Optional District</option>
                            <option v-for="d in createGeo.districts" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="create-estate-city" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">City *</label>
                        <input
                            id="create-estate-city"
                            v-model="estateForm.city"
                            type="text"
                            required
                            :aria-invalid="Boolean(estateForm.errors.city)"
                            :class="fieldClass(Boolean(estateForm.errors.city))"
                        />
                        <InputError :message="estateForm.errors.city" class="mt-1" />
                    </div>
                    <div>
                        <label for="create-estate-state" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">State *</label>
                        <input
                            id="create-estate-state"
                            v-model="estateForm.state"
                            type="text"
                            required
                            :aria-invalid="Boolean(estateForm.errors.state)"
                            :class="fieldClass(Boolean(estateForm.errors.state))"
                        />
                        <InputError :message="estateForm.errors.state" class="mt-1" />
                    </div>
                    <div>
                        <label for="create-estate-area" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Total Area (sqm)</label>
                        <input
                            id="create-estate-area"
                            v-model="estateForm.total_area_sqm"
                            type="number"
                            step="0.01"
                            min="1"
                            :aria-invalid="Boolean(estateForm.errors.total_area_sqm)"
                            :class="fieldClass(Boolean(estateForm.errors.total_area_sqm), 'font-mono')"
                        />
                        <InputError :message="estateForm.errors.total_area_sqm" class="mt-1" />
                    </div>
                    <div class="md:col-span-3">
                        <label for="create-estate-desc" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Description</label>
                        <textarea
                            id="create-estate-desc"
                            v-model="estateForm.description"
                            rows="2"
                            :aria-invalid="Boolean(estateForm.errors.description)"
                            :class="fieldClass(Boolean(estateForm.errors.description))"
                        />
                        <InputError :message="estateForm.errors.description" class="mt-1" />
                    </div>
                    <div class="md:col-span-3 flex items-center justify-between pt-2">
                        <label class="inline-flex items-center gap-2 font-semibold text-slate-700">
                            <input v-model="estateForm.is_featured" type="checkbox" class="rounded border-slate-300 text-blue-600" />
                            Highlight in Featured Estates
                        </label>
                        <div class="flex gap-2">
                            <button type="button" @click="showCreateEstate = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-semibold">Cancel</button>
                            <button type="submit" :disabled="estateForm.processing" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold disabled:opacity-50">
                                {{ estateForm.processing ? 'Saving...' : 'Create Estate' }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Add Phase Drawer -->
            <div v-if="phaseModalEstate" class="bg-blue-50/60 border border-blue-200 rounded-2xl p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h4 class="text-sm font-bold text-slate-900">Add Phase to {{ phaseModalEstate.name }}</h4>
                    <button type="button" @click="phaseModalEstate = null" class="text-xs text-slate-500 font-bold hover:text-slate-800">Close</button>
                </div>
                <form @submit.prevent="submitPhase" class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs items-start">
                    <div>
                        <label for="phase-name" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Phase Name *</label>
                        <input
                            id="phase-name"
                            v-model="phaseForm.name"
                            type="text"
                            required
                            placeholder="Phase 1 (Sunrise Block)"
                            :aria-invalid="Boolean(phaseForm.errors.name)"
                            :class="fieldClass(Boolean(phaseForm.errors.name))"
                        />
                        <InputError :message="phaseForm.errors.name" class="mt-1" />
                    </div>
                    <div>
                        <label for="phase-code" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Code *</label>
                        <input
                            id="phase-code"
                            v-model="phaseForm.code"
                            type="text"
                            required
                            placeholder="PH1"
                            :aria-invalid="Boolean(phaseForm.errors.code)"
                            :class="fieldClass(Boolean(phaseForm.errors.code), 'font-mono uppercase')"
                        />
                        <InputError :message="phaseForm.errors.code" class="mt-1" />
                    </div>
                    <div>
                        <label for="phase-sort" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Sort Order</label>
                        <input
                            id="phase-sort"
                            v-model.number="phaseForm.sort_order"
                            type="number"
                            min="0"
                            :aria-invalid="Boolean(phaseForm.errors.sort_order)"
                            :class="fieldClass(Boolean(phaseForm.errors.sort_order), 'font-mono')"
                        />
                        <InputError :message="phaseForm.errors.sort_order" class="mt-1" />
                    </div>
                    <div class="sm:pt-5">
                        <button type="submit" :disabled="phaseForm.processing" class="w-full py-2.5 px-4 rounded-xl bg-slate-900 hover:bg-blue-600 text-white font-bold disabled:opacity-50 transition">
                            {{ phaseForm.processing ? 'Adding...' : 'Add Phase' }}
                        </button>
                    </div>
                    <div class="sm:col-span-4">
                        <label for="phase-desc" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Phase Description</label>
                        <input
                            id="phase-desc"
                            v-model="phaseForm.description"
                            type="text"
                            placeholder="Optional phase layout notes..."
                            :aria-invalid="Boolean(phaseForm.errors.description)"
                            :class="fieldClass(Boolean(phaseForm.errors.description))"
                        />
                        <InputError :message="phaseForm.errors.description" class="mt-1" />
                    </div>
                </form>
            </div>

            <!-- Estates List -->
            <div v-if="estates.data && estates.data.length > 0" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div v-for="estate in estates.data" :key="estate.id" class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700">{{ estate.code }}</span>
                                <StatusBadge :status="estate.status" size="sm" />
                            </div>
                            <h3 class="text-base font-extrabold text-slate-900 mt-1.5">{{ estate.name }}</h3>
                            <p class="text-xs text-slate-500 flex items-center gap-1 mt-0.5">
                                <MapPin class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                                {{ estate.city }}, {{ estate.state }}
                            </p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button
                                type="button"
                                @click="openEditEstate(estate)"
                                class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-700 hover:bg-slate-200 text-[11px] font-bold inline-flex items-center gap-1"
                            >
                                <Pencil class="h-3 w-3" aria-hidden="true" /> Edit
                            </button>
                            <button
                                type="button"
                                @click="openPhaseModal(estate)"
                                class="px-3 py-1.5 rounded-xl bg-blue-50 text-blue-700 hover:bg-blue-100 text-[11px] font-bold"
                            >
                                + Add Phase
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <span
                            v-for="phase in estate.phases"
                            :key="phase.id"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-[11px] font-semibold text-slate-700"
                        >
                            <Layers class="h-3 w-3 text-blue-500" aria-hidden="true" />
                            {{ phase.name }} ({{ phase.code }})
                        </span>
                        <span v-if="!estate.phases?.length" class="text-[11px] text-slate-400">No phases registered yet.</span>
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-slate-500 font-medium">{{ estate.properties_count }} Linked Property Listings</span>
                        <Link
                            :href="route('admin.properties.index', { estate_id: estate.id })"
                            class="font-bold text-blue-600 hover:underline"
                        >
                            View Estate Properties &rarr;
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Empty State -->
            <div v-else class="bg-white rounded-2xl border border-slate-200/80 p-12 text-center space-y-3">
                <Building2 class="h-10 w-10 text-slate-400 mx-auto" aria-hidden="true" />
                <h3 class="text-base font-bold text-slate-900">No Estates Registered</h3>
                <p class="text-xs text-slate-500 max-w-md mx-auto">Create an estate master record to group phases and physical plot inventories.</p>
                <button
                    type="button"
                    @click="showCreateEstate = true"
                    class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold"
                >
                    Create First Estate
                </button>
            </div>

            <!-- Pagination -->
            <div v-if="estates.links && estates.links.length > 3" class="flex justify-center pt-2">
                <nav aria-label="Estate pagination" class="flex flex-wrap items-center gap-1.5 p-1.5 bg-white rounded-2xl border border-slate-200/80 shadow-sm text-xs">
                    <template v-for="(link, i) in estates.links" :key="i">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            :class="['px-3 py-1.5 rounded-xl font-bold', link.active ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100']"
                        ><span v-html="link.label" /></Link>
                        <span v-else class="px-3 py-1.5 text-slate-300" v-html="link.label" />
                    </template>
                </nav>
            </div>
        </div>

        <!-- Edit Estate Modal -->
        <Modal :show="Boolean(editingEstate)" max-width="2xl" @close="closeEditEstate">
            <div v-if="editingEstate" class="p-6 space-y-5">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-4">
                    <div>
                        <span class="text-[10px] font-mono font-bold uppercase text-blue-600">{{ editingEstate.code }}</span>
                        <h3 class="text-base font-extrabold text-slate-900 mt-0.5">Edit Estate: {{ editingEstate.name }}</h3>
                    </div>
                    <button type="button" @click="closeEditEstate" class="text-xs font-bold text-slate-400 hover:text-slate-700">Close</button>
                </div>

                <form @submit.prevent="submitEditEstate" class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                    <div>
                        <label for="edit-estate-name" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Estate Name *</label>
                        <input
                            id="edit-estate-name"
                            v-model="editEstateForm.name"
                            type="text"
                            required
                            :aria-invalid="Boolean(editEstateForm.errors.name)"
                            :class="fieldClass(Boolean(editEstateForm.errors.name))"
                        />
                        <InputError :message="editEstateForm.errors.name" class="mt-1" />
                    </div>
                    <div>
                        <label for="edit-estate-status" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Status</label>
                        <select
                            id="edit-estate-status"
                            v-model="editEstateForm.status"
                            :aria-invalid="Boolean(editEstateForm.errors.status)"
                            :class="fieldClass(Boolean(editEstateForm.errors.status))"
                        >
                            <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
                        </select>
                        <InputError :message="editEstateForm.errors.status" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="edit-estate-address" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Street Address *</label>
                        <input
                            id="edit-estate-address"
                            v-model="editEstateForm.location_address"
                            type="text"
                            required
                            :aria-invalid="Boolean(editEstateForm.errors.location_address)"
                            :class="fieldClass(Boolean(editEstateForm.errors.location_address))"
                        />
                        <InputError :message="editEstateForm.errors.location_address" class="mt-1" />
                    </div>
                    <div v-if="editEstateForm.errors.geography" class="sm:col-span-2 p-3 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl text-xs font-semibold">
                        {{ editEstateForm.errors.geography }}
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Country (Hierarchy)</label>
                        <select v-model="editEstateForm.country_id" @change="onEstateGeoCountryChange(editEstateForm, editGeo)" :class="fieldClass(false)">
                            <option value="">Optional Country</option>
                            <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">State (Hierarchy)</label>
                        <select v-model="editEstateForm.state_id" @change="onEstateGeoStateChange(editEstateForm, editGeo)" :disabled="!editEstateForm.country_id" :class="fieldClass(false, 'disabled:bg-slate-100')">
                            <option value="">Optional State</option>
                            <option v-for="s in editGeo.states" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">LGA</label>
                        <select v-model="editEstateForm.lga_id" @change="onEstateGeoLgaChange(editEstateForm, editGeo)" :disabled="!editEstateForm.state_id" :class="fieldClass(false, 'disabled:bg-slate-100')">
                            <option value="">Optional LGA</option>
                            <option v-for="l in editGeo.lgas" :key="l.id" :value="l.id">{{ l.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Locality</label>
                        <select v-model="editEstateForm.locality_id" @change="onEstateGeoLocalityChange(editEstateForm, editGeo)" :disabled="!editEstateForm.state_id" :class="fieldClass(false, 'disabled:bg-slate-100')">
                            <option value="">Optional Locality</option>
                            <option v-for="loc in editGeo.localities" :key="loc.id" :value="loc.id">{{ loc.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">District</label>
                        <select v-model="editEstateForm.district_id" :disabled="!editEstateForm.locality_id" :class="fieldClass(false, 'disabled:bg-slate-100')">
                            <option value="">Optional District</option>
                            <option v-for="d in editGeo.districts" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="edit-estate-city" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">City *</label>
                        <input
                            id="edit-estate-city"
                            v-model="editEstateForm.city"
                            type="text"
                            required
                            :aria-invalid="Boolean(editEstateForm.errors.city)"
                            :class="fieldClass(Boolean(editEstateForm.errors.city))"
                        />
                        <InputError :message="editEstateForm.errors.city" class="mt-1" />
                    </div>
                    <div>
                        <label for="edit-estate-state" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">State *</label>
                        <input
                            id="edit-estate-state"
                            v-model="editEstateForm.state"
                            type="text"
                            required
                            :aria-invalid="Boolean(editEstateForm.errors.state)"
                            :class="fieldClass(Boolean(editEstateForm.errors.state))"
                        />
                        <InputError :message="editEstateForm.errors.state" class="mt-1" />
                    </div>
                    <div>
                        <label for="edit-estate-title" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Title Instrument</label>
                        <input
                            id="edit-estate-title"
                            v-model="editEstateForm.title_document_type"
                            type="text"
                            :aria-invalid="Boolean(editEstateForm.errors.title_document_type)"
                            :class="fieldClass(Boolean(editEstateForm.errors.title_document_type))"
                        />
                        <InputError :message="editEstateForm.errors.title_document_type" class="mt-1" />
                    </div>
                    <div>
                        <label for="edit-estate-area" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Total Area (sqm)</label>
                        <input
                            id="edit-estate-area"
                            v-model="editEstateForm.total_area_sqm"
                            type="number"
                            step="0.01"
                            min="1"
                            :aria-invalid="Boolean(editEstateForm.errors.total_area_sqm)"
                            :class="fieldClass(Boolean(editEstateForm.errors.total_area_sqm), 'font-mono')"
                        />
                        <InputError :message="editEstateForm.errors.total_area_sqm" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="edit-estate-desc" class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Description</label>
                        <textarea
                            id="edit-estate-desc"
                            v-model="editEstateForm.description"
                            rows="2"
                            :aria-invalid="Boolean(editEstateForm.errors.description)"
                            :class="fieldClass(Boolean(editEstateForm.errors.description))"
                        />
                        <InputError :message="editEstateForm.errors.description" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2 flex items-center justify-between pt-3 border-t border-slate-100">
                        <label class="inline-flex items-center gap-2 font-semibold text-slate-700">
                            <input v-model="editEstateForm.is_featured" type="checkbox" class="rounded border-slate-300 text-blue-600" />
                            Highlight in Featured Estates
                        </label>
                        <div class="flex gap-2">
                            <button type="button" @click="closeEditEstate" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-semibold">Cancel</button>
                            <button type="submit" :disabled="editEstateForm.processing" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold disabled:opacity-50">
                                {{ editEstateForm.processing ? 'Updating...' : 'Save Changes' }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
