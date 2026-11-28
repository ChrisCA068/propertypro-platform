<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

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
});

const keyword = ref(props.filters.keyword || '');
const city = ref(props.filters.city || '');
const investmentModel = ref(props.filters.investment_model || '');

const applyFilters = () => {
    router.get(
        route('properties.index'),
        {
            keyword: keyword.value,
            city: city.value,
            investment_model: investmentModel.value,
        },
        { preserveState: true, replace: true },
    );
};

const resetFilters = () => {
    keyword.value = '';
    city.value = '';
    investmentModel.value = '';
    router.get(route('properties.index'), {}, { preserveState: true, replace: true });
};

const formatPrice = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', { style: 'currency', currency: curr, maximumFractionDigits: 0 }).format(val || 0);
};
</script>

<template>
    <Head title="Property Catalog — Institutional Asset Register" />

    <div class="min-h-screen bg-slate-50 text-slate-900 font-sans antialiased selection:bg-blue-600 selection:text-white flex flex-col justify-between">
        <!-- Top Institutional Header -->
        <header class="sticky top-0 z-40 bg-slate-900/95 backdrop-blur-md border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <Link :href="route('welcome')" class="flex items-center gap-3">
                        <ApplicationLogo text-color="text-white" />
                    </Link>
                    <span class="hidden sm:inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-500/20 text-blue-400 border border-blue-500/30 uppercase tracking-wider">
                        Asset Catalog
                    </span>
                </div>

                <nav class="hidden md:flex items-center space-x-6 text-xs font-semibold text-slate-300">
                    <Link :href="route('welcome')" class="hover:text-white transition-colors">Home</Link>
                    <Link :href="route('properties.index')" class="text-white font-bold">Properties</Link>
                    <a href="/#how-it-works" class="hover:text-white transition-colors">How It Works</a>
                    <a href="/#faq" class="hover:text-white transition-colors">FAQ</a>
                </nav>

                <div class="flex items-center gap-3">
                    <Link
                        v-if="$page.props.auth?.user"
                        :href="route('dashboard')"
                        class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-all shadow-md shadow-blue-600/30"
                    >
                        My Dashboard &rarr;
                    </Link>

                    <template v-else>
                        <Link
                            :href="route('login')"
                            class="px-4 py-2 rounded-xl text-slate-300 hover:text-white text-xs font-bold transition-colors"
                        >
                            Sign In
                        </Link>
                        <Link
                            :href="route('register')"
                            class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-all shadow-md shadow-blue-600/30"
                        >
                            Open Account
                        </Link>
                    </template>
                </div>
            </div>
        </header>

        <!-- Catalog Hero Banner -->
        <section class="bg-gradient-to-b from-slate-900 via-brand-900 to-slate-950 text-white py-12 sm:py-16 border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-blue-500/10 border border-blue-500/20 text-blue-400 text-xs font-bold uppercase tracking-wider">
                    Institutional Asset Register
                </div>
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-black tracking-tight leading-tight">
                    Pre-Cleared Fractional & Whole Real Estate.
                </h1>
                <p class="text-sm sm:text-base text-slate-400 max-w-2xl leading-relaxed">
                    Explore legally validated commercial and residential assets with verified root of title, automated rental distribution engines, and double-entry ledger allocation.
                </p>
            </div>
        </section>

        <!-- Main Content Area -->
        <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 w-full flex-1">
            <!-- Institutional Filter Bar -->
            <div class="bg-white p-5 rounded-3xl border border-slate-200/80 shadow-sm mb-10 space-y-4">
                <div class="flex flex-col lg:flex-row gap-4 items-stretch lg:items-center justify-between">
                    <!-- Keyword Search -->
                    <div class="flex-1 min-w-[240px]">
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1.5">Asset Keyword</label>
                        <div class="relative">
                            <input
                                v-model="keyword"
                                type="text"
                                placeholder="Search by title, location or keywords..."
                                class="w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500 py-2.5 pl-9 pr-3"
                                @keyup.enter="applyFilters"
                            />
                            <svg class="h-4 w-4 text-slate-400 absolute left-3 top-3 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                    </div>

                    <!-- City Filter -->
                    <div class="w-full sm:w-56">
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1.5">City / Region</label>
                        <input
                            v-model="city"
                            type="text"
                            placeholder="e.g. Lagos, Abuja"
                            class="w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500 py-2.5 px-3"
                            @keyup.enter="applyFilters"
                        />
                    </div>

                    <!-- Investment Model Dropdown -->
                    <div class="w-full sm:w-56">
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1.5">Syndication Model</label>
                        <select
                            v-model="investmentModel"
                            class="w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500 py-2.5 px-3"
                            @change="applyFilters"
                        >
                            <option value="">All Investment Models</option>
                            <option value="fractional">Fractional Units</option>
                            <option value="whole">Whole Syndication</option>
                            <option value="hybrid">Hybrid</option>
                        </select>
                    </div>

                    <!-- Filter Actions -->
                    <div class="flex items-center gap-2 self-end pt-2 lg:pt-0">
                        <button
                            type="button"
                            @click="applyFilters"
                            class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition shadow-sm"
                        >
                            Filter
                        </button>
                        <button
                            type="button"
                            @click="resetFilters"
                            class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold rounded-xl transition"
                        >
                            Reset
                        </button>
                    </div>
                </div>
            </div>

            <!-- Property Cards Grid -->
            <div v-if="properties.data && properties.data.length > 0" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                <div
                    v-for="property in properties.data"
                    :key="property.id"
                    class="bg-white rounded-3xl shadow-sm border border-slate-200/80 overflow-hidden hover:shadow-xl hover:border-slate-300 transition-all duration-300 flex flex-col justify-between group"
                >
                    <div>
                        <!-- Thumbnail Viewport -->
                        <div class="h-56 bg-slate-100 relative overflow-hidden">
                            <img
                                v-if="property.media?.length > 0 && (property.media[0].external_url || property.media[0].file_path)"
                                :src="property.media[0].external_url || (`/storage/` + property.media[0].file_path)"
                                :alt="property.title"
                                class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                            />
                            <div v-else class="w-full h-full flex items-center justify-center text-slate-400">
                                🏢 No Photo Available
                            </div>

                            <div class="absolute top-4 left-4">
                                <span class="px-3 py-1 rounded-full text-[10px] font-bold bg-white/95 backdrop-blur-md text-slate-800 shadow-sm uppercase tracking-wide">
                                    {{ property.investment_model === 'fractional' ? 'Fractional Units' : 'Whole Syndication' }}
                                </span>
                            </div>

                            <div class="absolute top-4 right-4">
                                <StatusBadge :status="property.legal_clearance_status" size="sm" pulse />
                            </div>
                        </div>

                        <!-- Card Content -->
                        <div class="p-6 space-y-4">
                            <div class="space-y-1">
                                <div class="text-xs text-slate-500 font-medium flex items-center gap-1.5">
                                    <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                    <span>{{ property.location_city }}, {{ property.location_state }}</span>
                                    <span v-if="property.property_type" class="text-slate-300">•</span>
                                    <span v-if="property.property_type" class="capitalize text-slate-600">{{ property.property_type }}</span>
                                </div>

                                <h3 class="text-base font-bold text-slate-900 group-hover:text-blue-600 transition-colors line-clamp-1">
                                    {{ property.title }}
                                </h3>

                                <p class="text-xs text-slate-600 line-clamp-2 leading-relaxed">
                                    {{ property.description }}
                                </p>
                            </div>

                            <!-- Pricing Matrix -->
                            <div class="border-t border-slate-100 pt-4 grid grid-cols-2 gap-4 text-xs">
                                <div>
                                    <span class="text-[10px] text-slate-400 block uppercase font-bold tracking-wider">Total Valuation</span>
                                    <span class="text-sm font-extrabold text-slate-900 font-mono">
                                        {{ formatPrice(property.price_total, property.currency) }}
                                    </span>
                                </div>
                                <div class="text-right">
                                    <span class="text-[10px] text-slate-400 block uppercase font-bold tracking-wider">Unit Entry</span>
                                    <span class="text-sm font-extrabold text-blue-600 font-mono">
                                        {{ formatPrice(property.price_per_unit || property.min_investment_amount, property.currency) }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer Action -->
                    <div class="p-6 pt-0">
                        <Link
                            :href="route('properties.show', property.slug)"
                            class="w-full block py-3 rounded-xl bg-slate-900 hover:bg-blue-600 text-white text-xs font-bold text-center transition-colors shadow-sm"
                        >
                            View Investment Details &rarr;
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Empty State -->
            <div v-else class="text-center py-20 bg-white rounded-3xl border border-slate-200/80 p-8 space-y-3">
                <div class="h-12 w-12 rounded-2xl bg-slate-100 flex items-center justify-center text-2xl mx-auto text-slate-400">
                    🔍
                </div>
                <h3 class="font-bold text-base text-slate-800">No Properties Found</h3>
                <p class="text-xs text-slate-500 max-w-sm mx-auto leading-relaxed">
                    No active property records match your current filter parameters. Try broadening your keywords or resetting filters.
                </p>
                <div class="pt-2">
                    <button
                        type="button"
                        @click="resetFilters"
                        class="px-5 py-2.5 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl transition shadow-sm"
                    >
                        Reset All Filters
                    </button>
                </div>
            </div>

            <!-- Pagination Bar -->
            <div v-if="properties.links && properties.links.length > 3" class="mt-12 flex justify-center">
                <nav class="flex items-center gap-1.5 p-1.5 bg-white rounded-2xl border border-slate-200/80 shadow-sm text-xs">
                    <template v-for="(link, i) in properties.links" :key="i">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            :class="[
                                'px-3.5 py-2 rounded-xl font-bold transition-colors',
                                link.active ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                            ]"
                        ><span v-html="link.label" /></Link>
                        <span
                            v-else
                            class="px-3 py-2 text-slate-300 font-medium select-none"
                            v-html="link.label"
                        />
                    </template>
                </nav>
            </div>
        </main>

        <!-- Institutional Footer -->
        <footer class="bg-slate-950 text-slate-400 py-12 border-t border-slate-800 text-xs mt-16">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4">
                <p>&copy; {{ new Date().getFullYear() }} PropertyPro Technology Limited. All rights reserved.</p>
                <p class="text-slate-500">Institutional NGN Real Estate Infrastructure</p>
            </div>
        </footer>
    </div>
</template>
