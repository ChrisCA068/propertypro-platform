<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    properties: Object,
    filters: Object,
    statuses: Array,
    types: Array,
    models: Array,
    estates: Array,
});

const statusFilter = ref(props.filters.status || '');
const typeFilter = ref(props.filters.property_type || '');
const modelFilter = ref(props.filters.investment_model || '');
const estateFilter = ref(props.filters.estate_id || '');

const applyFilters = () => {
    router.get(route('admin.properties.index'), {
        status: statusFilter.value,
        property_type: typeFilter.value,
        investment_model: modelFilter.value,
        estate_id: estateFilter.value,
    }, {
        preserveState: true,
        replace: true,
    });
};

const deleteProperty = (prop) => {
    if (confirm(`Are you sure you want to delete property [${prop.title}]?`)) {
        router.delete(route('admin.properties.destroy', prop.uuid));
    }
};

const formatPrice = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', { style: 'currency', currency: curr, maximumFractionDigits: 0 }).format(val);
};
</script>

<template>
    <Head title="Property Portfolio Management" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 class="font-bold text-xl text-gray-900 leading-tight">Property Asset Portfolio</h2>
                    <p class="text-xs text-gray-500 mt-1">Create, catalog, and configure real estate properties, media vaults, and unit syndications</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <Link
                        :href="route('admin.estates.index')"
                        class="px-4 py-2 text-xs font-semibold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm"
                    >
                        Estates &amp; Phases
                    </Link>
                    <Link
                        :href="route('admin.legal.clearance.index')"
                        class="px-4 py-2 text-xs font-semibold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm"
                    >
                        Legal Clearance Console
                    </Link>
                    <Link
                        :href="route('admin.properties.create')"
                        class="px-4 py-2 text-xs font-semibold text-white bg-indigo-600 rounded-xl hover:bg-indigo-700 shadow-sm flex items-center gap-2"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Add New Property
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <!-- Filters Bar -->
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-gray-100 flex flex-wrap gap-4 items-center justify-between">
                    <div class="flex flex-wrap gap-3 items-center">
                        <div>
                            <select
                                v-model="statusFilter"
                                @change="applyFilters"
                                class="text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                            >
                                <option value="">All Statuses</option>
                                <option v-for="s in statuses" :key="s" :value="s">{{ s.replace('_', ' ').toUpperCase() }}</option>
                            </select>
                        </div>
                        <div>
                            <select
                                v-model="typeFilter"
                                @change="applyFilters"
                                class="text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                            >
                                <option value="">All Types</option>
                                <option v-for="t in types" :key="t" :value="t">{{ t.replace('_', ' ').toUpperCase() }}</option>
                            </select>
                        </div>
                        <div>
                            <select
                                v-model="modelFilter"
                                @change="applyFilters"
                                class="text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                            >
                                <option value="">All Models</option>
                                <option v-for="m in models" :key="m" :value="m">{{ m.toUpperCase() }}</option>
                            </select>
                        </div>
                        <div v-if="estates?.length">
                            <select
                                v-model="estateFilter"
                                @change="applyFilters"
                                class="text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                            >
                                <option value="">All Estates</option>
                                <option v-for="e in estates" :key="e.id" :value="e.id">{{ e.name }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="text-xs text-gray-500 font-medium">
                        Showing {{ properties.data.length }} of {{ properties.total }} properties
                    </div>
                </div>

                <!-- Properties Table -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-gray-50 border-b border-gray-100 text-gray-500 uppercase tracking-wider font-semibold">
                                    <th class="py-4 px-6">Property</th>
                                    <th class="py-4 px-6">Type & Model</th>
                                    <th class="py-4 px-6">Pricing & Units</th>
                                    <th class="py-4 px-6">Status & Clearance</th>
                                    <th class="py-4 px-6">Media / Visits</th>
                                    <th class="py-4 px-6 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="prop in properties.data" :key="prop.id" class="hover:bg-gray-50 transition-colors">
                                    <td class="py-4 px-6">
                                        <div class="font-bold text-gray-900 text-sm">{{ prop.title }}</div>
                                        <div class="text-gray-500 text-[11px]">{{ prop.location_city }}, {{ prop.location_state }}</div>
                                        <div class="text-indigo-600 font-mono text-[10px] mt-0.5">/properties/{{ prop.slug }}</div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <span class="inline-block px-2.5 py-1 rounded-full text-[10px] font-semibold bg-blue-50 text-blue-700 capitalize">
                                            {{ prop.property_type }}
                                        </span>
                                        <div class="text-gray-500 font-mono text-[10px] mt-1 capitalize">{{ prop.investment_model }}</div>
                                    </td>
                                    <td class="py-4 px-6 font-mono">
                                        <div class="font-bold text-gray-900">{{ formatPrice(prop.price_total, prop.currency) }}</div>
                                        <div v-if="prop.price_per_unit" class="text-gray-500 text-[11px]">
                                            {{ formatPrice(prop.price_per_unit, prop.currency) }} / unit
                                        </div>
                                        <div class="text-gray-400 text-[10px] mt-0.5">
                                            {{ prop.available_units ?? 0 }} / {{ prop.total_units ?? '—' }} units left
                                        </div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <span
                                            class="inline-block px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider"
                                            :class="{
                                                'bg-emerald-50 text-emerald-700 border border-emerald-200': prop.status === 'active',
                                                'bg-gray-100 text-gray-600': prop.status === 'draft',
                                                'bg-purple-50 text-purple-700 border border-purple-200': prop.status === 'fully_funded',
                                                'bg-amber-50 text-amber-700': prop.status === 'coming_soon',
                                            }"
                                        >
                                            {{ prop.status }}
                                        </span>
                                        <div class="mt-1">
                                            <span
                                                class="text-[10px] font-semibold"
                                                :class="prop.legal_clearance_status === 'cleared_for_fractional_sale' ? 'text-emerald-600' : 'text-amber-600'"
                                            >
                                                {{ prop.legal_clearance_status === 'cleared_for_fractional_sale' ? '✓ Legally Cleared' : '⏳ Clearance Pending' }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <div class="flex items-center gap-3 text-gray-600 text-xs">
                                            <span title="Attached Media Assets" class="flex items-center gap-1">
                                                📷 {{ prop.media_count ?? 0 }}
                                            </span>
                                            <span title="Site Inspections Booked" class="flex items-center gap-1">
                                                🗓️ {{ prop.inspections_count ?? 0 }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="py-4 px-6 text-right space-x-2">
                                        <Link
                                            :href="route('properties.show', prop.slug)"
                                            target="_blank"
                                            class="px-2.5 py-1.5 text-xs font-semibold text-gray-600 hover:text-indigo-600"
                                        >
                                            View
                                        </Link>
                                        <Link
                                            :href="route('admin.properties.plots.index', prop.uuid)"
                                            class="px-3 py-1.5 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg"
                                        >
                                            Plots ({{ prop.plots_count ?? 0 }})
                                        </Link>
                                        <Link
                                            :href="route('admin.properties.edit', prop.uuid)"
                                            class="px-3 py-1.5 text-xs font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-lg"
                                        >
                                            Edit &amp; Media
                                        </Link>
                                        <button
                                            @click="deleteProperty(prop)"
                                            class="px-3 py-1.5 text-xs font-semibold text-rose-600 hover:text-rose-700"
                                        >
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="properties.data.length === 0">
                                    <td colspan="6" class="py-12 text-center text-gray-400">
                                        No properties found matching current criteria.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div v-if="properties.links.length > 3" class="p-4 border-t border-gray-100 flex justify-between items-center text-xs">
                        <div class="text-gray-500">
                            Page {{ properties.current_page }} of {{ properties.last_page }}
                        </div>
                        <div class="flex gap-1">
                            <template v-for="(link, i) in properties.links" :key="i">
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    class="px-3 py-1.5 rounded-lg border text-xs"
                                    :class="link.active ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
                                ><span v-html="link.label" /></Link>
                                <span
                                    v-else
                                    class="px-3 py-1.5 rounded-lg border text-xs bg-white text-gray-400 border-gray-200"
                                    v-html="link.label"
                                />
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
