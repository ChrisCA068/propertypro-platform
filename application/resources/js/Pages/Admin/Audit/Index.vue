<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    logs: Object,
    filters: Object,
});

const search = ref(props.filters?.search || '');

const applyFilter = () => {
    router.get(route('admin.audit.index'), { search: search.value }, { preserveState: true, replace: true });
};
</script>

<template>
    <Head title="Audit Logs & Activity Explorer — PropertyPro" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Audit Logs & Activity Explorer</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Immutable platform audit trail across investments, instalments, KYC, and administrative actions.
                    </p>
                </div>

                <form @submit.prevent="applyFilter" class="flex items-center gap-2">
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Filter by action or model..."
                        class="rounded-xl border-slate-200 text-xs px-3 py-2 w-64 focus:border-indigo-500 focus:ring-indigo-500"
                    />
                    <button
                        type="submit"
                        class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold transition-colors"
                    >
                        Search
                    </button>
                </form>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div v-if="!logs?.data?.length" class="p-6 text-xs text-slate-500">
                    No audit log entries found.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase font-semibold">
                            <tr>
                                <th class="px-6 py-3 text-left">Timestamp</th>
                                <th class="px-6 py-3 text-left">Actor</th>
                                <th class="px-6 py-3 text-left">Action</th>
                                <th class="px-6 py-3 text-left">Target</th>
                                <th class="px-6 py-3 text-left">IP Address</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            <tr v-for="log in logs.data" :key="log.id">
                                <td class="px-6 py-3.5 whitespace-nowrap">{{ log.created_at }}</td>
                                <td class="px-6 py-3.5 font-semibold text-slate-900">{{ log.user?.name || 'System' }}</td>
                                <td class="px-6 py-3.5 font-mono text-indigo-600">{{ log.action }}</td>
                                <td class="px-6 py-3.5">{{ log.auditable_type || '—' }} #{{ log.auditable_id || '—' }}</td>
                                <td class="px-6 py-3.5 font-mono text-slate-400">{{ log.ip_address || '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
