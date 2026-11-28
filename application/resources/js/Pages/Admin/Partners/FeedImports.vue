<script setup>
import FlashBanner from '@/Components/FlashBanner.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, ExternalLink, Search } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps({
    partner: { type: Object, required: true },
    feed: { type: Object, required: true },
    imports: { type: Object, required: true },
    filters: { type: Object, default: () => ({ status: 'all', search: '' }) },
    statuses: { type: Array, default: () => [] },
});

const statusFilter = ref(props.filters.status || 'all');
const search = ref(props.filters.search || '');

const applyFilters = (nextStatus = statusFilter.value) => {
    statusFilter.value = nextStatus;
    router.get(
        route('admin.partners.feeds.imports', [props.partner.id, props.feed.id]),
        {
            status: statusFilter.value,
            ...(search.value.trim() ? { search: search.value.trim() } : {}),
        },
        { preserveState: true, preserveScroll: true }
    );
};

const updateFeedStatus = (status) => {
    router.patch(
        route('admin.partners.feeds.status', [props.partner.id, props.feed.id]),
        { status },
        { preserveScroll: true }
    );
};
</script>

<template>
    <Head :title="`Feed Imports — ${feed.name}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <Link :href="route('admin.partners.index')" class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 hover:underline mb-1">
                        <ArrowLeft class="h-3.5 w-3.5" /> Back to Institutional Partners
                    </Link>
                    <h2 class="font-bold text-xl text-slate-900 leading-tight">
                        {{ partner.name }} — {{ feed.name }}
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Source: <span class="font-semibold">{{ feed.source_type }}</span>
                        · Feed Status: <span class="font-bold uppercase">{{ feed.status }}</span>
                        <span v-if="feed.last_ingested_at"> · Last Ingested: {{ feed.last_ingested_at }}</span>
                    </p>
                </div>

                <div class="flex items-center gap-2 text-xs">
                    <button v-if="feed.status !== 'active'" type="button" @click="updateFeedStatus('active')" class="px-3 py-1.5 rounded-xl bg-emerald-600 text-white font-bold">Activate</button>
                    <button v-if="feed.status !== 'paused'" type="button" @click="updateFeedStatus('paused')" class="px-3 py-1.5 rounded-xl bg-amber-500 text-white font-bold">Pause</button>
                    <button v-if="feed.status !== 'disabled'" type="button" @click="updateFeedStatus('disabled')" class="px-3 py-1.5 rounded-xl bg-rose-600 text-white font-bold">Disable</button>
                </div>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <FlashBanner />

            <!-- Summary Counts -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                <div class="bg-white p-4 rounded-2xl border border-slate-200/80">
                    <div class="text-slate-500 font-bold uppercase text-[10px]">Imported (Draft)</div>
                    <div class="text-xl font-bold text-emerald-600 mt-1">{{ feed.counts.imported }}</div>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-slate-200/80">
                    <div class="text-slate-500 font-bold uppercase text-[10px]">Updated (Draft)</div>
                    <div class="text-xl font-bold text-blue-600 mt-1">{{ feed.counts.updated }}</div>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-slate-200/80">
                    <div class="text-slate-500 font-bold uppercase text-[10px]">Skipped Unchanged</div>
                    <div class="text-xl font-bold text-slate-600 mt-1">{{ feed.counts.skipped_unchanged }}</div>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-slate-200/80">
                    <div class="text-slate-500 font-bold uppercase text-[10px]">Rejected / Quarantined</div>
                    <div class="text-xl font-bold text-rose-600 mt-1">{{ feed.counts.rejected }}</div>
                </div>
            </div>

            <!-- Filters -->
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex flex-wrap gap-1.5">
                    <button
                        type="button"
                        @click="applyFilters('all')"
                        class="px-3 py-1.5 rounded-xl font-bold"
                        :class="statusFilter === 'all' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'"
                    >
                        All
                    </button>
                    <button
                        v-for="s in statuses"
                        :key="s"
                        type="button"
                        @click="applyFilters(s)"
                        class="px-3 py-1.5 rounded-xl font-bold capitalize"
                        :class="statusFilter === s ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'"
                    >
                        {{ s.replace('_', ' ') }}
                    </button>
                </div>

                <form @submit.prevent="applyFilters(statusFilter)" class="flex items-center gap-2">
                    <div class="relative">
                        <Search class="h-3.5 w-3.5 text-slate-400 absolute left-3 top-2.5" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="External listing ID..."
                            class="pl-8 pr-3 py-1.5 text-xs rounded-xl border-slate-200"
                        />
                    </div>
                    <button type="submit" class="px-3 py-1.5 rounded-xl bg-blue-600 text-white font-bold">Filter</button>
                    <a
                        :href="route('admin.partners.feeds.imports.export', [partner.id, feed.id, { status: statusFilter, ...(search.trim() ? { search: search.trim() } : {}) }])"
                        class="px-3 py-1.5 rounded-xl bg-emerald-600 text-white font-bold"
                    >
                        Export CSV
                    </a>
                </form>
            </div>

            <!-- Imports Table -->
            <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">External ID</th>
                            <th class="px-4 py-3">Import Status</th>
                            <th class="px-4 py-3">Linked Property</th>
                            <th class="px-4 py-3">Rejection / Quarantine Reason</th>
                            <th class="px-4 py-3">Hash / Timestamp</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="!imports.data || imports.data.length === 0">
                            <td colspan="5" class="px-4 py-8 text-center text-slate-400">No import records match the current filter.</td>
                        </tr>
                        <tr v-for="row in imports.data" :key="row.id">
                            <td class="px-4 py-3 font-mono font-bold text-slate-800">{{ row.external_listing_id }}</td>
                            <td class="px-4 py-3">
                                <span
                                    class="px-2 py-0.5 rounded uppercase font-bold text-[10px]"
                                    :class="{
                                        'bg-emerald-100 text-emerald-700': row.status === 'imported',
                                        'bg-blue-100 text-blue-700': row.status === 'updated',
                                        'bg-slate-100 text-slate-700': row.status === 'skipped_unchanged',
                                        'bg-rose-100 text-rose-700': row.status === 'rejected',
                                    }"
                                >
                                    {{ row.status }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <div v-if="row.property" class="space-y-0.5">
                                    <Link :href="route('admin.properties.edit', row.property.uuid)" class="inline-flex items-center gap-1 font-bold text-blue-600 hover:underline">
                                        {{ row.property.title }} <ExternalLink class="h-3 w-3" />
                                    </Link>
                                    <div class="text-[10px] uppercase font-bold text-slate-500">Property Status: {{ row.property.status }}</div>
                                </div>
                                <span v-else class="text-slate-400">—</span>
                            </td>
                            <td class="px-4 py-3 text-rose-700 max-w-md">
                                <span v-if="row.error_message">{{ row.error_message }}</span>
                                <span v-else class="text-slate-400">—</span>
                            </td>
                            <td class="px-4 py-3 text-slate-500">
                                <div class="font-mono text-[10px]">{{ row.payload_hash }}</div>
                                <div class="text-[10px]">{{ row.imported_at || row.updated_at }}</div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div v-if="imports.links && imports.links.length > 3" class="flex flex-wrap justify-end gap-1 text-xs">
                <Link
                    v-for="(link, idx) in imports.links"
                    :key="idx"
                    :href="link.url || '#'"
                    preserve-scroll
                    class="px-3 py-1.5 rounded-xl border font-bold"
                    :class="link.active ? 'bg-blue-600 text-white border-blue-600' : (link.url ? 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' : 'bg-slate-100 text-slate-400 border-slate-200 pointer-events-none')"
                >
                    <span v-html="link.label" />
                </Link>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
