<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    properties: Object,
    filters: Object,
    currencies: Array,
});

const keyword = ref(props.filters.keyword || '');
const city = ref(props.filters.city || '');
const investmentModel = ref(props.filters.investment_model || '');

const applyFilters = () => {
    router.get(route('properties.index'), {
        keyword: keyword.value,
        city: city.value,
        investment_model: investmentModel.value,
    }, { preserveState: true, replace: true });
};
</script>

<template>
    <Head title="Property Discovery Catalog" />

    <div class="min-h-screen bg-gray-50">
        <!-- Navigation Header -->
        <header class="bg-white border-b border-gray-200 sticky top-0 z-30">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex items-center justify-between">
                <div class="flex items-center space-x-3">
                    <Link :href="route('dashboard')" class="text-2xl font-bold tracking-tight text-indigo-600">PropertyPro</Link>
                    <span class="text-xs bg-indigo-100 text-indigo-800 font-semibold px-2 py-0.5 rounded">Discovery</span>
                </div>
                <div class="flex items-center space-x-4">
                    <Link v-if="$page.props.auth.user" :href="route('dashboard')" class="text-sm font-medium text-gray-700 hover:text-indigo-600">Dashboard</Link>
                    <Link v-if="!$page.props.auth.user" :href="route('login')" class="text-sm font-medium text-gray-700 hover:text-indigo-600">Sign in</Link>
                    <Link v-if="!$page.props.auth.user" :href="route('register')" class="text-sm font-medium bg-indigo-600 text-white px-3 py-1.5 rounded-md hover:bg-indigo-500">Register</Link>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
            <!-- Filter Bar -->
            <div class="bg-white p-4 rounded-xl shadow-sm border border-gray-100 mb-8 flex flex-wrap gap-4 items-center">
                <input
                    v-model="keyword"
                    type="text"
                    placeholder="Search by title, location or keywords..."
                    class="flex-1 min-w-[240px] text-sm rounded-lg border-gray-300 focus:ring-indigo-500 focus:border-indigo-500"
                    @keyup.enter="applyFilters"
                />
                <input
                    v-model="city"
                    type="text"
                    placeholder="City (e.g. Austin)"
                    class="w-48 text-sm rounded-lg border-gray-300 focus:ring-indigo-500 focus:border-indigo-500"
                    @keyup.enter="applyFilters"
                />
                <select
                    v-model="investmentModel"
                    class="w-48 text-sm rounded-lg border-gray-300 focus:ring-indigo-500 focus:border-indigo-500"
                    @change="applyFilters"
                >
                    <option value="">All Investment Models</option>
                    <option value="fractional">Fractional Units</option>
                    <option value="whole">Whole Syndication</option>
                    <option value="hybrid">Hybrid</option>
                </select>
                <button
                    @click="applyFilters"
                    class="bg-indigo-600 text-white text-sm font-medium px-4 py-2 rounded-lg hover:bg-indigo-500 transition"
                >
                    Apply Filters
                </button>
            </div>

            <!-- Property Cards Grid -->
            <div v-if="properties.data.length > 0" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <div
                    v-for="property in properties.data"
                    :key="property.id"
                    class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden hover:shadow-xl hover:border-slate-300 transition-all duration-300 flex flex-col justify-between group"
                >
                    <div>
                        <div class="h-52 bg-slate-100 relative overflow-hidden">
                            <img
                                v-if="property.media?.length > 0"
                                :src="property.media[0].external_url || ('/' + property.media[0].file_path)"
                                :alt="property.title"
                                class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                            />
                            <div v-else class="w-full h-full flex items-center justify-center text-slate-400">
                                🏢 No Photo Available
                            </div>
                            <div class="absolute top-3 left-3">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-white/90 backdrop-blur-md text-slate-800 shadow-sm uppercase tracking-wide">
                                    {{ property.investment_model === 'fractional' ? 'Fractional Units' : 'Whole Property' }}
                                </span>
                            </div>
                            <div class="absolute top-3 right-3">
                                <span v-if="property.legal_clearance_status === 'cleared_for_fractional_sale'" class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-500 text-white shadow-sm flex items-center gap-1">
                                    <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                    </svg>
                                    Title Cleared
                                </span>
                                <span v-else class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-500 text-white shadow-sm">
                                    Pending Legal
                                </span>
                            </div>
                        </div>

                        <div class="p-6 flex-1 flex flex-col justify-between space-y-3">
                            <div class="space-y-1">
                                <div class="text-xs text-slate-500 font-medium flex items-center gap-1">
                                    <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                    {{ property.location_city }}, {{ property.location_state }}
                                </div>
                                <h3 class="text-base font-bold text-slate-900 group-hover:text-blue-600 transition-colors line-clamp-1">
                                    {{ property.title }}
                                </h3>
                                <p class="text-xs text-slate-600 line-clamp-2 leading-relaxed">{{ property.description }}</p>
                            </div>

                            <div class="border-t border-slate-100 pt-4 flex items-center justify-between text-xs">
                                <div>
                                    <span class="text-[10px] text-slate-400 block uppercase font-bold">Total Valuation</span>
                                    <span class="text-sm font-extrabold text-slate-900 font-mono">
                                        {{ property.currency }} {{ Number(property.price_total).toLocaleString() }}
                                    </span>
                                </div>
                                <div class="text-right">
                                    <span class="text-[10px] text-slate-400 block uppercase font-bold">Min. Entry</span>
                                    <span class="text-sm font-bold text-blue-600 font-mono">
                                        {{ property.currency }} {{ Number(property.price_per_unit || property.min_investment_amount).toLocaleString() }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-6 pt-0">
                        <Link
                            :href="route('properties.show', property.slug)"
                            class="w-full block py-2.5 rounded-xl bg-slate-900 hover:bg-blue-600 text-white text-xs font-bold text-center transition-colors shadow-sm"
                        >
                            View Investment Details &rarr;
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Empty State -->
            <div v-else class="text-center py-16 bg-white rounded-xl border border-gray-100">
                <p class="text-gray-500 text-sm">No properties matching your selected filter criteria were found.</p>
            </div>
        </main>
    </div>
</template>
