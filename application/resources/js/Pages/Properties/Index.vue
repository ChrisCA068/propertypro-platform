<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import ComparisonTray from '@/Components/ComparisonTray.vue';
import FlashBanner from '@/Components/FlashBanner.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { useCompareStore } from '@/Utils/compareStore';
import { formatNgn } from '@/Utils/formatters';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowUpDown, Building2, Heart, Layers, Loader2, MapPin, Scale, Search, SlidersHorizontal } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    properties: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    currencies: {
        type: Array,
        default: () => [],
    },
    filterOptions: {
        type: Object,
        default: () => ({
            countries: [],
            states: [],
            propertyTypes: [],
            investmentModels: [],
            titleStatuses: [],
            sortOptions: [],
        }),
    },
    favouritedIds: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const isAuthenticated = computed(() => Boolean(page.props.auth?.user));

const showAdvancedFilters = ref(false);
const isFiltering = ref(false);
const favouritingSlug = ref('');

const {
    compareLimitWarning,
    syncFromStorage,
    isCompared,
    toggleCompare,
    clearCompareWarning,
} = useCompareStore();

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
    syncFromStorage();
    if (formFilters.value.country_id) {
        geoStates.value = await fetchGeo('geography.states', { country_id: formFilters.value.country_id });
    }
    if (formFilters.value.state_id) {
        geoLgas.value = await fetchGeo('geography.lgas', { state_id: formFilters.value.state_id });
        geoLocalities.value = await fetchGeo('geography.localities', {
            state_id: formFilters.value.state_id,
            ...(formFilters.value.lga_id ? { lga_id: formFilters.value.lga_id } : {}),
        });
    }
    if (formFilters.value.locality_id) {
        geoDistricts.value = await fetchGeo('geography.districts', { locality_id: formFilters.value.locality_id });
    }
});

const formFilters = ref({
    keyword: props.filters.keyword || '',
    country_id: props.filters.country_id || '',
    state_id: props.filters.state_id || '',
    lga_id: props.filters.lga_id || '',
    locality_id: props.filters.locality_id || '',
    district_id: props.filters.district_id || '',
    state: props.filters.state || '',
    city: props.filters.city || '',
    location: props.filters.location || '',
    property_type: props.filters.property_type || '',
    investment_model: props.filters.investment_model || '',
    payment_method: props.filters.payment_method || '',
    min_price: props.filters.min_price || '',
    max_price: props.filters.max_price || '',
    min_roi: props.filters.min_roi || '',
    duration: props.filters.duration || '',
    min_size: props.filters.min_size || '',
    title_status: props.filters.title_status || '',
    estate_id: props.filters.estate_id || '',
    sort: props.filters.sort || 'newest',
});

const onGeoCountryChange = async () => {
    formFilters.value.state_id = '';
    formFilters.value.lga_id = '';
    formFilters.value.locality_id = '';
    formFilters.value.district_id = '';
    geoStates.value = [];
    geoLgas.value = [];
    geoLocalities.value = [];
    geoDistricts.value = [];
    if (formFilters.value.country_id) {
        geoStates.value = await fetchGeo('geography.states', { country_id: formFilters.value.country_id });
    }
};

const onGeoStateChange = async () => {
    formFilters.value.lga_id = '';
    formFilters.value.locality_id = '';
    formFilters.value.district_id = '';
    geoLgas.value = [];
    geoLocalities.value = [];
    geoDistricts.value = [];
    if (formFilters.value.state_id) {
        [geoLgas.value, geoLocalities.value] = await Promise.all([
            fetchGeo('geography.lgas', { state_id: formFilters.value.state_id }),
            fetchGeo('geography.localities', { state_id: formFilters.value.state_id }),
        ]);
    }
};

const onGeoLgaChange = async () => {
    formFilters.value.locality_id = '';
    formFilters.value.district_id = '';
    geoDistricts.value = [];
    if (formFilters.value.state_id) {
        geoLocalities.value = await fetchGeo('geography.localities', {
            state_id: formFilters.value.state_id,
            ...(formFilters.value.lga_id ? { lga_id: formFilters.value.lga_id } : {}),
        });
    }
};

const onGeoLocalityChange = async () => {
    formFilters.value.district_id = '';
    geoDistricts.value = [];
    if (formFilters.value.locality_id) {
        geoDistricts.value = await fetchGeo('geography.districts', { locality_id: formFilters.value.locality_id });
    }
};

const applyFilters = () => {
    const cleanParams = {};
    for (const [k, v] of Object.entries(formFilters.value)) {
        if (v !== '' && v !== null && v !== undefined) {
            cleanParams[k] = v;
        }
    }
    router.get(route('properties.index'), cleanParams, {
        preserveState: true,
        replace: true,
        onStart: () => {
            isFiltering.value = true;
        },
        onFinish: () => {
            isFiltering.value = false;
        },
    });
};

const resetFilters = () => {
    Object.keys(formFilters.value).forEach((key) => {
        formFilters.value[key] = key === 'sort' ? 'newest' : '';
    });
    router.get(route('properties.index'), {}, {
        preserveState: true,
        replace: true,
        onStart: () => {
            isFiltering.value = true;
        },
        onFinish: () => {
            isFiltering.value = false;
        },
    });
};

const isFavourited = (propertyId) => props.favouritedIds.includes(propertyId);

const toggleFavourite = (property) => {
    if (!isAuthenticated.value) {
        router.visit(route('login'));
        return;
    }
    if (favouritingSlug.value) return;
    favouritingSlug.value = property.slug;
    router.post(
        route('properties.favourite.toggle', property.slug),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                favouritingSlug.value = '';
            },
        },
    );
};
</script>

<template>
    <Head title="Property Marketplace — PropertyPro" />

    <div class="min-h-screen bg-slate-50 text-slate-900 font-sans antialiased flex flex-col justify-between">
        <header class="sticky top-0 z-40 bg-slate-900/95 backdrop-blur-md border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <Link :href="route('welcome')" class="flex items-center gap-3">
                        <ApplicationLogo text-color="text-white" />
                    </Link>
                    <span class="hidden sm:inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-500/20 text-blue-300 border border-blue-500/30 uppercase tracking-wider">
                        NGN Marketplace
                    </span>
                </div>

                <nav class="hidden md:flex items-center space-x-6 text-xs font-semibold text-slate-300">
                    <Link :href="route('welcome')" class="hover:text-white">Home</Link>
                    <Link :href="route('properties.index')" class="text-white font-bold">Marketplace</Link>
                    <Link v-if="isAuthenticated" :href="route('favourites.index')" class="hover:text-white">Saved</Link>
                    <Link :href="route('properties.compare')" class="hover:text-white">Compare</Link>
                </nav>

                <div class="flex items-center gap-3">
                    <Link v-if="isAuthenticated" :href="route('dashboard')" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold">
                        Dashboard &rarr;
                    </Link>
                    <template v-else>
                        <Link :href="route('login')" class="px-3 py-2 text-slate-300 hover:text-white text-xs font-bold">Sign In</Link>
                        <Link :href="route('register')" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold">Open Account</Link>
                    </template>
                </div>
            </div>
        </header>

        <section class="bg-gradient-to-b from-slate-900 via-[#0B192C] to-slate-950 text-white py-10 sm:py-14 border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-3">
                <h1 class="text-2xl sm:text-4xl font-black tracking-tight">Nigerian Real Estate &amp; Plot Marketplace</h1>
                <p class="text-xs sm:text-sm text-slate-300 max-w-2xl">
                    Filter verified land parcels, estates, residential builds, and fractional offerings by state, title clearance, size, payment option, and projected returns.
                </p>
            </div>
        </section>

        <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full flex-1 space-y-8">
            <FlashBanner
                :local-warning="compareLimitWarning"
                @dismiss-warning="clearCompareWarning"
            />

            <!-- Primary Search + Sort + Filter Drawer -->
            <div class="bg-white p-5 rounded-3xl border border-slate-200/80 shadow-sm space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                    <div class="md:col-span-2">
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Keyword / Code / Estate</label>
                        <div class="relative">
                            <Search class="h-4 w-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" />
                            <input
                                v-model="formFilters.keyword"
                                type="text"
                                placeholder="Title, code, street, or estate name..."
                                class="w-full text-xs rounded-xl border-slate-200 pl-9 py-2.5"
                                @keyup.enter="applyFilters"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">State</label>
                        <select v-model="formFilters.state" @change="applyFilters" class="w-full text-xs rounded-xl border-slate-200 py-2.5">
                            <option value="">All States</option>
                            <option v-for="st in filterOptions.states" :key="st" :value="st">{{ st }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Category</label>
                        <select v-model="formFilters.property_type" @change="applyFilters" class="w-full text-xs rounded-xl border-slate-200 py-2.5">
                            <option value="">All Categories</option>
                            <option v-for="t in filterOptions.propertyTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1 flex items-center gap-1">
                            <ArrowUpDown class="h-3 w-3" /> Sort By
                        </label>
                        <select v-model="formFilters.sort" @change="applyFilters" class="w-full text-xs rounded-xl border-slate-200 py-2.5 font-semibold">
                            <option v-for="opt in filterOptions.sortOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                        </select>
                    </div>
                </div>

                <!-- Advanced Facets Toggle -->
                <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="showAdvancedFilters = !showAdvancedFilters"
                        class="inline-flex items-center gap-1.5 text-xs font-bold text-blue-600 hover:text-blue-700"
                    >
                        <SlidersHorizontal class="h-3.5 w-3.5" />
                        {{ showAdvancedFilters ? 'Hide Advanced Filters' : 'More Filters (ROI, Size, Payment Plan, Title Status)' }}
                    </button>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="applyFilters"
                            :disabled="isFiltering"
                            class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition inline-flex items-center gap-1.5 disabled:opacity-60"
                        >
                            <Loader2 v-if="isFiltering" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                            <span>{{ isFiltering ? 'Filtering...' : 'Apply Filters' }}</span>
                        </button>
                        <button
                            type="button"
                            @click="resetFilters"
                            :disabled="isFiltering"
                            class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold rounded-xl transition disabled:opacity-60"
                        >
                            Reset
                        </button>
                    </div>
                </div>

                <!-- Expandable Advanced Facets -->
                <div v-show="showAdvancedFilters" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-3 border-t border-slate-100 text-xs">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Country</label>
                        <select v-model="formFilters.country_id" @change="onGeoCountryChange" class="w-full text-xs rounded-xl border-slate-200">
                            <option value="">All Countries</option>
                            <option v-for="c in filterOptions.countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Geo State</label>
                        <select v-model="formFilters.state_id" @change="onGeoStateChange" :disabled="!formFilters.country_id" class="w-full text-xs rounded-xl border-slate-200 disabled:bg-slate-50">
                            <option value="">All States</option>
                            <option v-for="s in geoStates" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">LGA</label>
                        <select v-model="formFilters.lga_id" @change="onGeoLgaChange" :disabled="!formFilters.state_id" class="w-full text-xs rounded-xl border-slate-200 disabled:bg-slate-50">
                            <option value="">All LGAs</option>
                            <option v-for="l in geoLgas" :key="l.id" :value="l.id">{{ l.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Locality</label>
                        <select v-model="formFilters.locality_id" @change="onGeoLocalityChange" :disabled="!formFilters.state_id" class="w-full text-xs rounded-xl border-slate-200 disabled:bg-slate-50">
                            <option value="">All Localities</option>
                            <option v-for="loc in geoLocalities" :key="loc.id" :value="loc.id">{{ loc.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">District</label>
                        <select v-model="formFilters.district_id" :disabled="!formFilters.locality_id" class="w-full text-xs rounded-xl border-slate-200 disabled:bg-slate-50">
                            <option value="">All Districts</option>
                            <option v-for="d in geoDistricts" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">City</label>
                        <input v-model="formFilters.city" type="text" placeholder="e.g. Lekki, Abuja" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Specific Location</label>
                        <input v-model="formFilters.location" type="text" placeholder="District or Road" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Investment Model</label>
                        <select v-model="formFilters.investment_model" class="w-full text-xs rounded-xl border-slate-200">
                            <option value="">All Models</option>
                            <option v-for="m in filterOptions.investmentModels" :key="m.value" :value="m.value">{{ m.label }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Payment Method</label>
                        <select v-model="formFilters.payment_method" class="w-full text-xs rounded-xl border-slate-200">
                            <option value="">Any Payment Method</option>
                            <option value="outright">Outright Payment</option>
                            <option value="instalments">Instalment Plans</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Min Entry (NGN)</label>
                        <input v-model="formFilters.min_price" type="number" min="0" placeholder="500000" class="w-full text-xs rounded-xl border-slate-200 font-mono" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Max Entry (NGN)</label>
                        <input v-model="formFilters.max_price" type="number" min="0" placeholder="50000000" class="w-full text-xs rounded-xl border-slate-200 font-mono" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Min Projected ROI (%)</label>
                        <input v-model="formFilters.min_roi" type="number" step="0.5" min="0" placeholder="15" class="w-full text-xs rounded-xl border-slate-200 font-mono" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Max Tenure (Months)</label>
                        <input v-model="formFilters.duration" type="number" min="1" placeholder="24" class="w-full text-xs rounded-xl border-slate-200 font-mono" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Min Land / Unit Size (sqm)</label>
                        <input v-model="formFilters.min_size" type="number" min="0" placeholder="300" class="w-full text-xs rounded-xl border-slate-200 font-mono" />
                    </div>
                    <div class="sm:col-span-2 lg:col-span-3">
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Title Clearance Status</label>
                        <select v-model="formFilters.title_status" class="w-full text-xs rounded-xl border-slate-200">
                            <option value="">All Clearance Statuses</option>
                            <option v-for="ts in filterOptions.titleStatuses" :key="ts.value" :value="ts.value">{{ ts.label }}</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Property Cards Grid -->
            <div
                v-if="properties.data && properties.data.length > 0"
                :class="['grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-7 transition-opacity duration-200', isFiltering ? 'opacity-60 pointer-events-none' : 'opacity-100']"
            >
                <div
                    v-for="property in properties.data"
                    :key="property.id"
                    class="bg-white rounded-3xl shadow-sm border border-slate-200/80 overflow-hidden hover:shadow-xl transition flex flex-col justify-between group"
                >
                    <div>
                        <div class="h-52 bg-slate-100 relative overflow-hidden">
                            <img
                                v-if="property.media?.length > 0 && (property.media[0].external_url || property.media[0].file_path)"
                                :src="property.media[0].external_url || `/storage/${property.media[0].file_path}`"
                                :alt="property.title"
                                class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                            />
                            <div v-else class="w-full h-full flex items-center justify-center text-slate-400">
                                <Building2 class="h-10 w-10" />
                            </div>

                            <div class="absolute top-3 left-3 flex items-center gap-1.5">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-white/95 text-slate-800 uppercase">
                                    {{ String(property.property_type || '').replace(/_/g, ' ') }}
                                </span>
                            </div>

                            <div class="absolute top-3 right-3 flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click.prevent="toggleFavourite(property)"
                                    :disabled="favouritingSlug === property.slug"
                                    :aria-pressed="isFavourited(property.id)"
                                    :aria-label="isFavourited(property.id) ? `Remove ${property.title} from saved properties` : `Save ${property.title} to favourites`"
                                    class="h-8 w-8 rounded-full bg-white/95 shadow flex items-center justify-center hover:scale-105 transition disabled:opacity-50"
                                    :title="isFavourited(property.id) ? 'Remove from Saved' : 'Save to Favourites'"
                                >
                                    <Loader2 v-if="favouritingSlug === property.slug" class="h-4 w-4 animate-spin text-blue-600" aria-hidden="true" />
                                    <Heart v-else :class="isFavourited(property.id) ? 'h-4 w-4 text-rose-500 fill-rose-500' : 'h-4 w-4 text-slate-600'" aria-hidden="true" />
                                </button>
                            </div>

                            <div class="absolute bottom-3 left-3 right-3 flex items-center justify-between gap-2">
                                <StatusBadge :status="property.legal_clearance_status" size="sm" pulse />
                                <span v-if="property.plots_available_count > 0" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-600 text-white shadow">
                                    {{ property.plots_available_count }} Plots Open
                                </span>
                            </div>
                        </div>

                        <div class="p-5 space-y-3">
                            <div>
                                <div class="text-[11px] text-slate-500 font-medium flex items-center gap-1">
                                    <MapPin class="h-3.5 w-3.5 text-slate-400" />
                                    <span>{{ property.location_city }}, {{ property.location_state }}</span>
                                    <span v-if="property.estate" class="text-blue-600 font-semibold">&bull; {{ property.estate.name }}</span>
                                </div>
                                <h3 class="text-base font-extrabold text-slate-900 mt-1 line-clamp-1 group-hover:text-blue-600">{{ property.title }}</h3>
                            </div>

                            <p class="text-xs text-slate-600 line-clamp-2 leading-relaxed">{{ property.description }}</p>

                            <div class="flex flex-wrap gap-1.5 text-[10px] font-bold">
                                <span v-if="property.expected_roi_percent" class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 font-mono">
                                    Est. {{ property.expected_roi_percent }}% ROI
                                </span>
                                <span v-if="property.land_size_sqm || property.unit_size_sqm" class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-mono">
                                    {{ property.land_size_sqm || property.unit_size_sqm }} sqm
                                </span>
                                <span v-if="property.supports_instalments" class="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700">
                                    Instalments Available
                                </span>
                            </div>

                            <div class="border-t border-slate-100 pt-3 grid grid-cols-2 gap-3 text-xs">
                                <div>
                                    <span class="text-[10px] text-slate-400 block uppercase font-bold">Total Valuation</span>
                                    <span class="text-sm font-extrabold text-slate-900 font-mono">{{ formatNgn(property.price_total, 0) }}</span>
                                </div>
                                <div class="text-right">
                                    <span class="text-[10px] text-slate-400 block uppercase font-bold">Min Entry</span>
                                    <span class="text-sm font-extrabold text-blue-600 font-mono">{{ formatNgn(property.price_per_unit || property.min_investment_amount, 0) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-5 pt-0 flex items-center gap-2">
                        <Link :href="route('properties.show', property.slug)" class="flex-1 py-2.5 rounded-xl bg-slate-900 hover:bg-blue-600 text-white text-xs font-bold text-center transition">
                            Inspect &amp; Reserve &rarr;
                        </Link>
                        <button
                            type="button"
                            @click="toggleCompare(property.slug)"
                            :aria-pressed="isCompared(property.slug)"
                            :aria-label="isCompared(property.slug) ? `Remove ${property.title} from comparison` : `Add ${property.title} to comparison`"
                            :class="isCompared(property.slug) ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-700 border-slate-200 hover:border-blue-400'"
                            class="px-3 py-2.5 rounded-xl border text-xs font-bold flex items-center gap-1 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                            :title="isCompared(property.slug) ? 'Remove from Compare' : 'Add to Comparison (Max 4)'"
                        >
                            <Scale class="h-3.5 w-3.5" aria-hidden="true" />
                            <span>{{ isCompared(property.slug) ? 'Added' : 'Compare' }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Empty State -->
            <div v-else class="text-center py-20 bg-white rounded-3xl border border-slate-200/80 p-8 space-y-3">
                <Layers class="h-10 w-10 text-slate-400 mx-auto" />
                <h3 class="font-bold text-base text-slate-800">No Matching Properties Found</h3>
                <p class="text-xs text-slate-500 max-w-sm mx-auto">Adjust your state, price range, ROI, or category filters to explore other verified listings.</p>
                <button type="button" @click="resetFilters" class="px-5 py-2.5 bg-slate-900 text-white text-xs font-bold rounded-xl">Reset Filters</button>
            </div>

            <!-- Pagination -->
            <div v-if="properties.links && properties.links.length > 3" class="mt-10 flex justify-center">
                <nav aria-label="Marketplace pagination" class="flex flex-wrap items-center gap-1.5 p-1.5 bg-white rounded-2xl border border-slate-200/80 shadow-sm text-xs">
                    <template v-for="(link, i) in properties.links" :key="i">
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
        </main>

        <!-- Persistent Comparison Tray -->
        <ComparisonTray />

        <footer class="bg-slate-950 text-slate-400 py-10 border-t border-slate-800 text-xs mt-12">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4">
                <p>&copy; {{ new Date().getFullYear() }} PropertyPro Technology Limited.</p>
                <p>Institutional NGN Real Estate Infrastructure</p>
            </div>
        </footer>
    </div>
</template>
