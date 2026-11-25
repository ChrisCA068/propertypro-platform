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
                    class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden hover:shadow-md transition flex flex-col"
                >
                    <div class="h-48 bg-gray-200 relative">
                        <img
                            v-if="property.media?.length > 0"
                            :src="'/' + property.media[0].file_path"
                            :alt="property.title"
                            class="w-full h-full object-cover"
                        />
                        <div v-else class="w-full h-full flex items-center justify-center text-gray-400">
                            No Photo Available
                        </div>
                        <span class="absolute top-3 left-3 text-xs font-semibold px-2.5 py-1 bg-white/90 backdrop-blur rounded-full text-indigo-700 shadow-sm">
                            {{ property.investment_model === 'fractional' ? 'Fractional Shares' : 'Whole Property' }}
                        </span>
                    </div>

                    <div class="p-5 flex-1 flex flex-col justify-between">
                        <div>
                            <div class="text-xs text-gray-500 font-medium mb-1">
                                {{ property.location_city }}, {{ property.location_state }}, {{ property.location_country }}
                            </div>
                            <h3 class="text-lg font-bold text-gray-900 line-clamp-1 mb-2">{{ property.title }}</h3>
                            <p class="text-xs text-gray-600 line-clamp-2 mb-4">{{ property.description }}</p>
                        </div>

                        <div class="border-t border-gray-100 pt-4 flex items-center justify-between">
                            <div>
                                <span class="text-xs text-gray-400 block">Min. Investment</span>
                                <span class="text-base font-bold text-gray-900">
                                    {{ property.currency }} {{ Number(property.min_investment_amount).toLocaleString() }}
                                </span>
                            </div>
                            <Link
                                :href="route('properties.show', property.slug)"
                                class="text-xs font-semibold bg-gray-900 text-white px-3.5 py-2 rounded-lg hover:bg-gray-800 transition"
                            >
                                View Opportunity
                            </Link>
                        </div>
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
