<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps({
    property: Object,
    currencies: Array,
    types: Array,
    models: Array,
    structures: Array,
    statuses: Array,
    estates: Array,
    countries: {
        type: Array,
        default: () => [],
    },
    plotsCount: {
        type: Number,
        default: 0,
    },
});

const activeTab = ref('details'); // 'details' | 'media' | 'inspections'

const form = useForm({
    title: props.property.title,
    property_code: props.property.property_code || '',
    property_type: props.property.property_type,
    estate_id: props.property.estate_id || '',
    estate_phase_id: props.property.estate_phase_id || '',
    investment_model: props.property.investment_model,
    ownership_structure: props.property.ownership_structure || 'direct_deed_of_assignment',
    status: props.property.status,
    price_total: props.property.price_total,
    price_per_unit: props.property.price_per_unit,
    total_units: props.property.total_units,
    available_units: props.property.available_units,
    min_investment_amount: props.property.min_investment_amount,
    max_investment_amount: props.property.max_investment_amount,
    projected_tenure_months: props.property.projected_tenure_months,
    land_size_sqm: props.property.land_size_sqm || '',
    unit_size_sqm: props.property.unit_size_sqm || '',
    expected_roi_percent: props.property.expected_roi_percent || '',
    supports_outright: props.property.supports_outright ?? true,
    supports_instalments: props.property.supports_instalments ?? false,
    is_featured: props.property.is_featured ?? false,
    location_address: props.property.location_address,
    location_city: props.property.location_city,
    location_state: props.property.location_state,
    location_country: props.property.location_country,
    country_id: props.property.country_id || '',
    state_id: props.property.state_id || '',
    lga_id: props.property.lga_id || '',
    locality_id: props.property.locality_id || '',
    district_id: props.property.district_id || '',
    location_postal_code: props.property.location_postal_code,
    latitude: props.property.latitude,
    longitude: props.property.longitude,
    description: props.property.description,
    features: props.property.features || [],
});

const availablePhases = computed(() => {
    if (!form.estate_id || !props.estates) return [];
    const match = props.estates.find((e) => String(e.id) === String(form.estate_id));
    return match?.phases || [];
});

watch(() => form.estate_id, (newVal, oldVal) => {
    if (String(newVal) !== String(oldVal)) {
        form.estate_phase_id = '';
    }
});

const geoStates = ref([]);
const geoLgas = ref([]);
const geoLocalities = ref([]);
const geoDistricts = ref([]);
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

onMounted(async () => {
    if (form.country_id) {
        geoStates.value = await fetchGeo('geography.states', { country_id: form.country_id });
    }
    if (form.state_id) {
        [geoLgas.value, geoLocalities.value] = await Promise.all([
            fetchGeo('geography.lgas', { state_id: form.state_id }),
            fetchGeo('geography.localities', {
                state_id: form.state_id,
                ...(form.lga_id ? { lga_id: form.lga_id } : {}),
            }),
        ]);
    }
    if (form.locality_id) {
        geoDistricts.value = await fetchGeo('geography.districts', { locality_id: form.locality_id });
    }
});

const onGeoCountryChange = async () => {
    form.state_id = '';
    form.lga_id = '';
    form.locality_id = '';
    form.district_id = '';
    geoStates.value = [];
    geoLgas.value = [];
    geoLocalities.value = [];
    geoDistricts.value = [];
    if (form.country_id) {
        geoStates.value = await fetchGeo('geography.states', { country_id: form.country_id });
    }
};

const onGeoStateChange = async () => {
    form.lga_id = '';
    form.locality_id = '';
    form.district_id = '';
    geoLgas.value = [];
    geoLocalities.value = [];
    geoDistricts.value = [];
    if (form.state_id) {
        [geoLgas.value, geoLocalities.value] = await Promise.all([
            fetchGeo('geography.lgas', { state_id: form.state_id }),
            fetchGeo('geography.localities', { state_id: form.state_id }),
        ]);
    }
};

const onGeoLgaChange = async () => {
    form.locality_id = '';
    form.district_id = '';
    geoDistricts.value = [];
    if (form.state_id) {
        geoLocalities.value = await fetchGeo('geography.localities', {
            state_id: form.state_id,
            ...(form.lga_id ? { lga_id: form.lga_id } : {}),
        });
    }
};

const onGeoLocalityChange = async () => {
    form.district_id = '';
    geoDistricts.value = [];
    if (form.locality_id) {
        geoDistricts.value = await fetchGeo('geography.districts', { locality_id: form.locality_id });
    }
};

const mediaForm = useForm({
    media_type: 'image',
    title: '',
    file: null,
    external_url: '',
    is_featured: false,
    sort_order: 0,
});

const submitPropertyUpdate = () => {
    form.put(route('admin.properties.update', props.property.uuid));
};

const submitMedia = () => {
    mediaForm.post(route('admin.properties.media.store', props.property.uuid), {
        onSuccess: () => {
            mediaForm.reset('title', 'file', 'external_url', 'is_featured');
            const fileInput = document.getElementById('mediaFileInput');
            if (fileInput) fileInput.value = '';
        },
    });
};

const setFeaturedMedia = (media) => {
    router.patch(route('admin.properties.media.featured', media.uuid));
};

const deleteMedia = (media) => {
    if (confirm(`Remove media [${media.title}]?`)) {
        router.delete(route('admin.properties.media.destroy', media.uuid));
    }
};
</script>

<template>
    <Head :title="`Edit ${property.title}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <h2 class="font-bold text-xl text-gray-900 leading-tight">{{ property.title }}</h2>
                        <span
                            class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider"
                            :class="property.status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-600'"
                        >
                            {{ property.status }}
                        </span>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">UUID: {{ property.uuid }} &bull; Slug: {{ property.slug }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="route('admin.properties.plots.index', property.uuid)"
                        class="px-3 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow-sm transition"
                    >
                        Plot Inventory ({{ plotsCount }})
                    </Link>
                    <Link
                        :href="route('admin.properties.rental-distributions.index', property.uuid)"
                        class="px-3 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-sm transition"
                    >
                        Rental Dividends Console &rarr;
                    </Link>
                    <Link
                        :href="route('properties.show', property.slug)"
                        target="_blank"
                        class="px-3 py-2 text-xs font-semibold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm"
                    >
                        View Public Page
                    </Link>
                    <Link
                        :href="route('admin.properties.index')"
                        class="px-3 py-2 text-xs font-semibold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm"
                    >
                        Back to Portfolio
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="max-w-6xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <!-- Navigation Tabs -->
                <div class="flex border-b border-gray-200 gap-6 text-sm font-semibold">
                    <button
                        @click="activeTab = 'details'"
                        class="pb-3 border-b-2 transition-colors"
                        :class="activeTab === 'details' ? 'border-indigo-600 text-indigo-600 font-bold' : 'border-transparent text-gray-500 hover:text-gray-700'"
                    >
                        Asset Details & Pricing
                    </button>
                    <button
                        @click="activeTab = 'media'"
                        class="pb-3 border-b-2 transition-colors flex items-center gap-2"
                        :class="activeTab === 'media' ? 'border-indigo-600 text-indigo-600 font-bold' : 'border-transparent text-gray-500 hover:text-gray-700'"
                    >
                        Media Vault & Galleries
                        <span class="px-2 py-0.5 rounded-full text-[10px] bg-gray-100 text-gray-700">
                            {{ property.media?.length ?? 0 }}
                        </span>
                    </button>
                    <button
                        @click="activeTab = 'inspections'"
                        class="pb-3 border-b-2 transition-colors flex items-center gap-2"
                        :class="activeTab === 'inspections' ? 'border-indigo-600 text-indigo-600 font-bold' : 'border-transparent text-gray-500 hover:text-gray-700'"
                    >
                        Scheduled Inspections
                        <span class="px-2 py-0.5 rounded-full text-[10px] bg-gray-100 text-gray-700">
                            {{ property.inspections?.length ?? 0 }}
                        </span>
                    </button>
                </div>

                <!-- Tab 1: Property Details Form -->
                <div v-show="activeTab === 'details'" class="bg-white rounded-2xl shadow-sm border border-gray-100 p-8">
                    <form @submit.prevent="submitPropertyUpdate" class="space-y-8">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Property Title</label>
                                <input
                                    v-model="form.title"
                                    type="text"
                                    required
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Property Type</label>
                                <select
                                    v-model="form.property_type"
                                    required
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                >
                                    <option v-for="t in types" :key="t" :value="t">{{ t.replace('_', ' ').toUpperCase() }}</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Investment Model</label>
                                <select
                                    v-model="form.investment_model"
                                    required
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                >
                                    <option v-for="m in models" :key="m" :value="m">{{ m.toUpperCase() }}</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Ownership Structure</label>
                                <select
                                    v-model="form.ownership_structure"
                                    required
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                >
                                    <option v-for="st in structures" :key="st" :value="st">{{ st.replace(/_/g, ' ').toUpperCase() }}</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Status</label>
                                <select
                                    v-model="form.status"
                                    required
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                >
                                    <option v-for="s in statuses" :key="s" :value="s">{{ s.replace('_', ' ').toUpperCase() }}</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Property Code</label>
                                <input v-model="form.property_code" type="text" class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 font-mono uppercase" />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Parent Estate</label>
                                <select v-model="form.estate_id" class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4">
                                    <option value="">Standalone Property</option>
                                    <option v-for="est in estates" :key="est.id" :value="est.id">{{ est.name }} ({{ est.code }})</option>
                                </select>
                            </div>

                            <div v-if="form.estate_id" class="md:col-span-2">
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Estate Phase</label>
                                <select v-model="form.estate_phase_id" class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4">
                                    <option value="">General / No Specific Phase</option>
                                    <option v-for="ph in availablePhases" :key="ph.id" :value="ph.id">{{ ph.name }} ({{ ph.code }})</option>
                                </select>
                            </div>
                        </div>

                        <!-- Financials -->
                        <div class="border-t border-gray-100 pt-6">
                            <h4 class="text-sm font-bold text-gray-900 mb-4">Financials, Units &amp; Marketplace Attributes</h4>
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Price Total</label>
                                    <input
                                        v-model="form.price_total"
                                        type="number"
                                        step="0.01"
                                        required
                                        class="w-full text-sm border-gray-200 rounded-xl py-2 px-3 font-mono"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Price Per Unit</label>
                                    <input
                                        v-model="form.price_per_unit"
                                        type="number"
                                        step="0.01"
                                        class="w-full text-sm border-gray-200 rounded-xl py-2 px-3 font-mono"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Total Units</label>
                                    <input
                                        v-model="form.total_units"
                                        type="number"
                                        class="w-full text-sm border-gray-200 rounded-xl py-2 px-3 font-mono"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Available Units</label>
                                    <input
                                        v-model="form.available_units"
                                        type="number"
                                        class="w-full text-sm border-gray-200 rounded-xl py-2 px-3 font-mono"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Land Size (sqm)</label>
                                    <input v-model="form.land_size_sqm" type="number" step="0.01" class="w-full text-sm border-gray-200 rounded-xl py-2 px-3 font-mono" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Unit Size (sqm)</label>
                                    <input v-model="form.unit_size_sqm" type="number" step="0.01" class="w-full text-sm border-gray-200 rounded-xl py-2 px-3 font-mono" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Expected ROI (%)</label>
                                    <input v-model="form.expected_roi_percent" type="number" step="0.1" class="w-full text-sm border-gray-200 rounded-xl py-2 px-3 font-mono" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Tenure (Months)</label>
                                    <input v-model="form.projected_tenure_months" type="number" class="w-full text-sm border-gray-200 rounded-xl py-2 px-3 font-mono" />
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-6 mt-5 text-xs font-semibold text-gray-700">
                                <label class="inline-flex items-center gap-2">
                                    <input v-model="form.supports_outright" type="checkbox" class="rounded border-gray-300 text-indigo-600" /> Outright Payment
                                </label>
                                <label class="inline-flex items-center gap-2">
                                    <input v-model="form.supports_instalments" type="checkbox" class="rounded border-gray-300 text-indigo-600" /> Instalment Plans
                                </label>
                                <label class="inline-flex items-center gap-2">
                                    <input v-model="form.is_featured" type="checkbox" class="rounded border-gray-300 text-indigo-600" /> Featured Listing
                                </label>
                            </div>
                        </div>

                        <!-- Location & Description -->
                        <div class="border-t border-gray-100 pt-6 space-y-6">
                            <div v-if="form.errors.geography" class="p-3 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl text-xs font-semibold">
                                {{ form.errors.geography }}
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 p-4 bg-gray-50 rounded-xl border border-gray-100">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">Country (Hierarchy)</label>
                                    <select v-model="form.country_id" @change="onGeoCountryChange" class="w-full text-sm border-gray-200 rounded-xl py-2 px-3">
                                        <option value="">Optional Country</option>
                                        <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">State (Hierarchy)</label>
                                    <select v-model="form.state_id" @change="onGeoStateChange" :disabled="!form.country_id" class="w-full text-sm border-gray-200 rounded-xl py-2 px-3 disabled:bg-gray-100">
                                        <option value="">Optional State</option>
                                        <option v-for="s in geoStates" :key="s.id" :value="s.id">{{ s.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">LGA</label>
                                    <select v-model="form.lga_id" @change="onGeoLgaChange" :disabled="!form.state_id" class="w-full text-sm border-gray-200 rounded-xl py-2 px-3 disabled:bg-gray-100">
                                        <option value="">Optional LGA</option>
                                        <option v-for="l in geoLgas" :key="l.id" :value="l.id">{{ l.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">Locality</label>
                                    <select v-model="form.locality_id" @change="onGeoLocalityChange" :disabled="!form.state_id" class="w-full text-sm border-gray-200 rounded-xl py-2 px-3 disabled:bg-gray-100">
                                        <option value="">Optional Locality</option>
                                        <option v-for="loc in geoLocalities" :key="loc.id" :value="loc.id">{{ loc.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">District</label>
                                    <select v-model="form.district_id" :disabled="!form.locality_id" class="w-full text-sm border-gray-200 rounded-xl py-2 px-3 disabled:bg-gray-100">
                                        <option value="">Optional District</option>
                                        <option v-for="d in geoDistricts" :key="d.id" :value="d.id">{{ d.name }}</option>
                                    </select>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                <div class="md:col-span-3">
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Address</label>
                                    <input
                                        v-model="form.location_address"
                                        type="text"
                                        required
                                        class="w-full text-sm border-gray-200 rounded-xl py-2 px-4"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">City</label>
                                    <input v-model="form.location_city" type="text" required class="w-full text-sm border-gray-200 rounded-xl py-2 px-4" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">State</label>
                                    <input v-model="form.location_state" type="text" required class="w-full text-sm border-gray-200 rounded-xl py-2 px-4" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Country</label>
                                    <input v-model="form.location_country" type="text" required class="w-full text-sm border-gray-200 rounded-xl py-2 px-4" />
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Description</label>
                                <textarea
                                    v-model="form.description"
                                    rows="5"
                                    required
                                    class="w-full text-sm border-gray-200 rounded-xl py-3 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                ></textarea>
                            </div>
                        </div>

                        <div class="flex justify-end gap-3 pt-6 border-t border-gray-100">
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="px-6 py-2.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-sm disabled:opacity-50"
                            >
                                {{ form.processing ? 'Saving...' : 'Save Changes' }}
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Tab 2: Media Vault & Galleries -->
                <div v-show="activeTab === 'media'" class="space-y-6">
                    <!-- Upload New Media Box -->
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                        <h4 class="text-sm font-bold text-gray-900 mb-1">Attach Media Asset</h4>
                        <p class="text-xs text-gray-500 mb-6">Upload images, floor plans, brochures, or paste virtual 3D tour / video links</p>

                        <form @submit.prevent="submitMedia" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">Media Type</label>
                                <select
                                    v-model="mediaForm.media_type"
                                    class="w-full text-xs border-gray-200 rounded-xl py-2 px-3"
                                >
                                    <option value="image">Image (Photo)</option>
                                    <option value="floor_plan">Floor Plan</option>
                                    <option value="brochure">Brochure (PDF)</option>
                                    <option value="virtual_tour">Virtual 3D Tour (Embed)</option>
                                    <option value="video">Video URL (YouTube/Vimeo)</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">Title / Caption</label>
                                <input
                                    v-model="mediaForm.title"
                                    type="text"
                                    placeholder="e.g. Master Bedroom View"
                                    class="w-full text-xs border-gray-200 rounded-xl py-2 px-3"
                                />
                            </div>

                            <div v-if="['virtual_tour', 'video'].includes(mediaForm.media_type)">
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">External URL</label>
                                <input
                                    v-model="mediaForm.external_url"
                                    type="url"
                                    placeholder="https://..."
                                    class="w-full text-xs border-gray-200 rounded-xl py-2 px-3 font-mono"
                                />
                            </div>

                            <div v-else>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">Upload File</label>
                                <input
                                    id="mediaFileInput"
                                    type="file"
                                    @input="mediaForm.file = $event.target.files[0]"
                                    class="w-full text-xs border border-gray-200 rounded-xl py-1 px-2"
                                />
                            </div>

                            <div>
                                <button
                                    type="submit"
                                    :disabled="mediaForm.processing"
                                    class="w-full py-2 px-4 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-sm disabled:opacity-50"
                                >
                                    {{ mediaForm.processing ? 'Uploading...' : 'Attach Media' }}
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Existing Media Assets Grid -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div
                            v-for="item in property.media"
                            :key="item.id"
                            class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden flex flex-col justify-between"
                        >
                            <div>
                                <!-- Image or Type Placeholder -->
                                <div class="h-44 bg-gray-100 relative overflow-hidden flex items-center justify-center">
                                    <img
                                        v-if="item.media_type === 'image' && (item.external_url || item.file_path)"
                                        :src="item.external_url || `/storage/${item.file_path}`"
                                        :alt="item.title"
                                        class="w-full h-full object-cover"
                                    />
                                    <div v-else class="text-center p-4">
                                        <span class="text-2xl mb-1 block">
                                            {{ item.media_type === 'video' ? '🎬' : (item.media_type === 'virtual_tour' ? '🌐' : '📄') }}
                                        </span>
                                        <span class="text-xs font-semibold text-gray-500 uppercase">{{ item.media_type }}</span>
                                        <div v-if="item.external_url" class="text-[10px] text-indigo-600 truncate max-w-xs mt-1">
                                            {{ item.external_url }}
                                        </div>
                                    </div>

                                    <span
                                        v-if="item.is_featured"
                                        class="absolute top-3 left-3 bg-indigo-600 text-white text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full shadow"
                                    >
                                        ★ Hero Image
                                    </span>
                                </div>

                                <div class="p-4">
                                    <div class="font-bold text-gray-900 text-sm truncate">{{ item.title }}</div>
                                    <div class="text-[11px] text-gray-500 mt-0.5">
                                        {{ item.file_name ?? item.media_type }} &bull; {{ item.file_size_bytes ? Math.round(item.file_size_bytes / 1024) + ' KB' : 'External' }}
                                    </div>
                                </div>
                            </div>

                            <div class="p-4 bg-gray-50 border-t border-gray-100 flex items-center justify-between text-xs">
                                <button
                                    v-if="!item.is_featured && item.media_type === 'image'"
                                    @click="setFeaturedMedia(item)"
                                    class="text-indigo-600 font-semibold hover:underline"
                                >
                                    Set as Hero
                                </button>
                                <span v-else></span>

                                <button
                                    @click="deleteMedia(item)"
                                    class="text-rose-600 font-semibold hover:underline"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        <div v-if="property.media?.length === 0" class="col-span-3 bg-white p-12 text-center rounded-2xl border border-dashed border-gray-300 text-gray-400">
                            No media assets attached yet. Upload hero images, brochures, or virtual tours above.
                        </div>
                    </div>
                </div>

                <!-- Tab 3: Inspections View for this property -->
                <div v-show="activeTab === 'inspections'" class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100 flex justify-between items-center">
                        <h4 class="text-sm font-bold text-gray-900">Scheduled Inspections for this Asset</h4>
                        <Link :href="route('admin.inspections.index', { property_id: property.id })" class="text-xs font-semibold text-indigo-600 hover:underline">
                            View in Full Inspection Console &rarr;
                        </Link>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase font-semibold">
                                <tr>
                                    <th class="py-3 px-6">Investor</th>
                                    <th class="py-3 px-6">Date & Slot</th>
                                    <th class="py-3 px-6">Attendees</th>
                                    <th class="py-3 px-6">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="insp in property.inspections" :key="insp.id">
                                    <td class="py-3 px-6">
                                        <div class="font-bold text-gray-900">{{ insp.user?.name }}</div>
                                        <div class="text-gray-500 text-[11px]">{{ insp.user?.email }}</div>
                                    </td>
                                    <td class="py-3 px-6">
                                        <div class="font-mono font-semibold">{{ insp.inspection_date }}</div>
                                        <div class="text-gray-500 text-[11px]">{{ insp.time_slot }}</div>
                                    </td>
                                    <td class="py-3 px-6 font-mono">{{ insp.attendees_count }} person(s)</td>
                                    <td class="py-3 px-6">
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-gray-100 text-gray-700">
                                            {{ insp.status }}
                                        </span>
                                    </td>
                                </tr>
                                <tr v-if="property.inspections?.length === 0">
                                    <td colspan="4" class="py-8 text-center text-gray-400">No inspections scheduled for this property yet.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
