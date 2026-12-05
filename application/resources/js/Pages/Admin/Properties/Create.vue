<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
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
});

const featureInput = ref('');

const form = useForm({
    title: '',
    property_code: '',
    property_type: props.types[0] || 'residential',
    estate_id: '',
    estate_phase_id: '',
    investment_model: 'fractional',
    ownership_structure: 'direct_deed_of_assignment',
    status: 'draft',
    currency: 'NGN',
    price_total: '',
    price_per_unit: '',
    total_units: '',
    min_investment_amount: '',
    max_investment_amount: '',
    projected_tenure_months: '',
    land_size_sqm: '',
    unit_size_sqm: '',
    expected_roi_percent: '',
    supports_outright: true,
    supports_instalments: false,
    is_featured: false,
    location_address: '',
    location_city: 'Lagos',
    location_state: 'Lagos',
    location_country: 'Nigeria',
    country_id: '',
    state_id: '',
    lga_id: '',
    locality_id: '',
    district_id: '',
    location_postal_code: '',
    latitude: '',
    longitude: '',
    description: '',
    features: ['High Rental Yield', 'Gated Security Estate', 'Verified Title (C of O)'],
});

const availablePhases = computed(() => {
    if (!form.estate_id || !props.estates) return [];
    const match = props.estates.find((e) => String(e.id) === String(form.estate_id));
    return match?.phases || [];
});

watch(() => form.estate_id, () => {
    form.estate_phase_id = '';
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

const addFeature = () => {
    if (featureInput.value.trim() && !form.features.includes(featureInput.value.trim())) {
        form.features.push(featureInput.value.trim());
        featureInput.value = '';
    }
};

const removeFeature = (index) => {
    form.features.splice(index, 1);
};

const submit = () => {
    form.post(route('admin.properties.store'));
};
</script>

<template>
    <Head title="Create New Property Asset" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="font-bold text-xl text-gray-900 leading-tight">Create Property Asset</h2>
                    <p class="text-xs text-gray-500 mt-1">Configure asset details, financial investment model, and legal structure</p>
                </div>
                <Link
                    :href="route('admin.properties.index')"
                    class="px-4 py-2 text-xs font-semibold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm"
                >
                    Back to Portfolio
                </Link>
            </div>
        </template>

        <div class="py-10">
            <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
                <form @submit.prevent="submit" class="bg-white rounded-2xl shadow-sm border border-gray-100 p-8 space-y-8">
                    <div v-if="$page.props.errors?.property" class="p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl text-xs font-semibold">
                        {{ $page.props.errors.property }}
                    </div>
                    <div v-if="form.errors.geography" class="p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl text-xs font-semibold">
                        {{ form.errors.geography }}
                    </div>
                    <!-- General Information -->
                    <div>
                        <h3 class="text-base font-bold text-gray-900 mb-1">General Information</h3>
                        <p class="text-xs text-gray-500 mb-6">Core identity, asset classification, and investment framework</p>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Property Title</label>
                                <input
                                    v-model="form.title"
                                    type="text"
                                    required
                                    placeholder="e.g. Lekki Coastal Horizon Executive Apartments"
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                />
                                <div v-if="form.errors.title" class="text-rose-500 text-xs mt-1">{{ form.errors.title }}</div>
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
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Publishing Status</label>
                                <select
                                    v-model="form.status"
                                    required
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                >
                                    <option v-for="s in statuses" :key="s" :value="s">{{ s.replace('_', ' ').toUpperCase() }}</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Property Code (Optional)</label>
                                <input v-model="form.property_code" type="text" placeholder="e.g. PRP-LAG-001" class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 font-mono uppercase" />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Parent Estate (Optional)</label>
                                <select v-model="form.estate_id" class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4">
                                    <option value="">Standalone Property (No Estate)</option>
                                    <option v-for="est in estates" :key="est.id" :value="est.id">{{ est.name }} ({{ est.code }})</option>
                                </select>
                            </div>

                            <div v-if="form.estate_id">
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Estate Phase</label>
                                <select v-model="form.estate_phase_id" class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4">
                                    <option value="">All Phases / General</option>
                                    <option v-for="ph in availablePhases" :key="ph.id" :value="ph.id">{{ ph.name }} ({{ ph.code }})</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Financial & Syndication Parameters -->
                    <div class="border-t border-gray-100 pt-8">
                        <h3 class="text-base font-bold text-gray-900 mb-1">Financial &amp; Investment Parameters</h3>
                        <p class="text-xs text-gray-500 mb-6">Total NGN valuation, unit pricing, and investment limits</p>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Currency</label>
                                <input
                                    type="text"
                                    value="NGN (Nigerian Naira ₦)"
                                    readonly
                                    class="w-full text-sm border-gray-200 bg-gray-50 text-gray-700 rounded-xl py-2.5 px-4 font-mono font-semibold"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Total Property Valuation</label>
                                <input
                                    v-model="form.price_total"
                                    type="number"
                                    step="0.01"
                                    required
                                    placeholder="e.g. 150000000"
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500 font-mono"
                                />
                                <div v-if="form.errors.price_total" class="text-rose-500 text-xs mt-1">{{ form.errors.price_total }}</div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Price Per Unit</label>
                                <input
                                    v-model="form.price_per_unit"
                                    type="number"
                                    step="0.01"
                                    placeholder="e.g. 1500000"
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500 font-mono"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Total Fractional Units</label>
                                <input
                                    v-model="form.total_units"
                                    type="number"
                                    min="1"
                                    placeholder="e.g. 100"
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500 font-mono"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Min Investment Amount</label>
                                <input
                                    v-model="form.min_investment_amount"
                                    type="number"
                                    step="0.01"
                                    placeholder="e.g. 1500000"
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500 font-mono"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Projected Tenure (Months)</label>
                                <input
                                    v-model="form.projected_tenure_months"
                                    type="number"
                                    min="1"
                                    placeholder="e.g. 24"
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500 font-mono"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Land Size (sqm)</label>
                                <input v-model="form.land_size_sqm" type="number" step="0.01" placeholder="e.g. 600" class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 font-mono" />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Unit Size (sqm)</label>
                                <input v-model="form.unit_size_sqm" type="number" step="0.01" placeholder="e.g. 300" class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 font-mono" />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Expected ROI (%)</label>
                                <input v-model="form.expected_roi_percent" type="number" step="0.1" placeholder="e.g. 18.5" class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 font-mono" />
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-6 mt-5 text-xs font-semibold text-gray-700">
                            <label class="inline-flex items-center gap-2">
                                <input v-model="form.supports_outright" type="checkbox" class="rounded border-gray-300 text-indigo-600" /> Supports Outright Payment
                            </label>
                            <label class="inline-flex items-center gap-2">
                                <input v-model="form.supports_instalments" type="checkbox" class="rounded border-gray-300 text-indigo-600" /> Supports Instalment Plans
                            </label>
                            <label class="inline-flex items-center gap-2">
                                <input v-model="form.is_featured" type="checkbox" class="rounded border-gray-300 text-indigo-600" /> Feature on Marketplace Homepage
                            </label>
                        </div>
                    </div>

                    <!-- Location Details -->
                    <div class="border-t border-gray-100 pt-8">
                        <h3 class="text-base font-bold text-gray-900 mb-1">Geographic Location</h3>
                        <p class="text-xs text-gray-500 mb-6">Physical address, city, state, and geographic coordinates</p>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="md:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-4 p-4 bg-gray-50 rounded-xl border border-gray-100">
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

                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Street Address</label>
                                <input
                                    v-model="form.location_address"
                                    type="text"
                                    required
                                    placeholder="e.g. Plot 15, Admiralty Way, Lekki Phase 1"
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">City</label>
                                <input
                                    v-model="form.location_city"
                                    type="text"
                                    required
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">State</label>
                                <input
                                    v-model="form.location_state"
                                    type="text"
                                    required
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Latitude (Optional)</label>
                                <input
                                    v-model="form.latitude"
                                    type="number"
                                    step="0.0000001"
                                    placeholder="e.g. 6.4474000"
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500 font-mono"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Longitude (Optional)</label>
                                <input
                                    v-model="form.longitude"
                                    type="number"
                                    step="0.0000001"
                                    placeholder="e.g. 3.4723000"
                                    class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-4 focus:ring-indigo-500 focus:border-indigo-500 font-mono"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Description & Key Features -->
                    <div class="border-t border-gray-100 pt-8">
                        <h3 class="text-base font-bold text-gray-900 mb-1">Description & Key Features</h3>
                        <p class="text-xs text-gray-500 mb-6">Marketing narrative, investment highlights, and key amenities</p>

                        <div class="space-y-6">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Property Description</label>
                                <textarea
                                    v-model="form.description"
                                    rows="5"
                                    required
                                    placeholder="Provide a comprehensive description of the property, structural details, and investor thesis..."
                                    class="w-full text-sm border-gray-200 rounded-xl py-3 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                ></textarea>
                                <div v-if="form.errors.description" class="text-rose-500 text-xs mt-1">{{ form.errors.description }}</div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Key Highlights / Features</label>
                                <div class="flex gap-2 mb-3">
                                    <input
                                        v-model="featureInput"
                                        type="text"
                                        placeholder="Add a highlight (e.g. 24/7 Security, 12% Projected Yield)"
                                        @keydown.enter.prevent="addFeature"
                                        class="flex-1 text-sm border-gray-200 rounded-xl py-2 px-4 focus:ring-indigo-500 focus:border-indigo-500"
                                    />
                                    <button
                                        type="button"
                                        @click="addFeature"
                                        class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold text-xs rounded-xl"
                                    >
                                        Add
                                    </button>
                                </div>

                                <div class="flex flex-wrap gap-2">
                                    <span
                                        v-for="(f, idx) in form.features"
                                        :key="idx"
                                        class="inline-flex items-center gap-1.5 px-3 py-1 bg-indigo-50 text-indigo-700 rounded-full text-xs font-medium"
                                    >
                                        {{ f }}
                                        <button type="button" @click="removeFeature(idx)" class="hover:text-rose-600 font-bold">&times;</button>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="border-t border-gray-100 pt-6 flex justify-end gap-3">
                        <Link
                            :href="route('admin.properties.index')"
                            class="px-5 py-2.5 text-xs font-semibold text-gray-600 hover:bg-gray-50 rounded-xl"
                        >
                            Cancel
                        </Link>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-6 py-2.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-sm disabled:opacity-50"
                        >
                            {{ form.processing ? 'Creating Property...' : 'Save & Proceed to Media' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
