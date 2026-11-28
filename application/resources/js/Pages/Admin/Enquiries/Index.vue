<script setup>
import FlashBanner from '@/Components/FlashBanner.vue';
import Modal from '@/Components/Modal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    enquiries: { type: Object, required: true },
    agents: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({ assignment: 'all', status: '' }) },
});

const assignmentFilter = ref(props.filters.assignment || 'all');
const statusFilter = ref(props.filters.status || '');
const selectedEnquiry = ref(null);

const assignForm = useForm({
    assigned_agent_id: '',
    admin_notes: '',
});

const applyFilters = () => {
    router.get(
        route('admin.enquiries.index'),
        {
            assignment: assignmentFilter.value,
            ...(statusFilter.value ? { status: statusFilter.value } : {}),
        },
        { preserveState: true, replace: true }
    );
};

const openAssignModal = (enquiry) => {
    selectedEnquiry.value = enquiry;
    assignForm.assigned_agent_id = enquiry.assigned_agent_id || '';
    assignForm.admin_notes = enquiry.admin_notes || '';
    assignForm.clearErrors();
};

const submitAssignment = () => {
    if (!selectedEnquiry.value) return;
    assignForm.patch(route('admin.enquiries.assign', selectedEnquiry.value.uuid), {
        preserveScroll: true,
        onSuccess: () => {
            selectedEnquiry.value = null;
        },
    });
};
</script>

<template>
    <Head title="Property Enquiries — Regional Assignment Console" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h2 class="font-bold text-xl text-slate-900 leading-tight">Property Enquiries &amp; Regional Routing</h2>
                <p class="text-xs text-slate-500 mt-1">Monitor automatic regional assignments and manually route unassigned leads.</p>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <FlashBanner />

            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 flex flex-wrap gap-3 items-center text-xs">
                <select v-model="assignmentFilter" @change="applyFilters" class="text-xs rounded-xl border-slate-200">
                    <option value="all">All Enquiries</option>
                    <option value="unassigned">Pending Regional Assignment</option>
                    <option value="assigned">Assigned</option>
                </select>

                <select v-model="statusFilter" @change="applyFilters" class="text-xs rounded-xl border-slate-200">
                    <option value="">All Statuses</option>
                    <option v-for="s in statuses" :key="s" :value="s">{{ s.toUpperCase() }}</option>
                </select>

                <a
                    :href="route('admin.enquiries.export', { assignment: assignmentFilter, ...(statusFilter ? { status: statusFilter } : {}) })"
                    class="ml-auto px-3 py-1.5 rounded-xl bg-emerald-600 text-white font-bold"
                >
                    Export CSV
                </a>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Prospect</th>
                            <th class="px-4 py-3">Property</th>
                            <th class="px-4 py-3">Assigned Agent</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="!enquiries.data || enquiries.data.length === 0">
                            <td colspan="5" class="px-4 py-8 text-center text-slate-400">No enquiries match the current filter.</td>
                        </tr>
                        <tr v-for="e in enquiries.data" :key="e.id">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ e.first_name }} {{ e.last_name }}</div>
                                <div class="text-[11px] text-slate-500">{{ e.email }}</div>
                            </td>
                            <td class="px-4 py-3 font-medium text-slate-700">{{ e.property?.title || '—' }}</td>
                            <td class="px-4 py-3">
                                <span v-if="e.assigned_agent" class="font-bold text-emerald-700">{{ e.assigned_agent.name }}</span>
                                <span v-else class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-bold text-[10px] uppercase">Pending Regional Assignment</span>
                            </td>
                            <td class="px-4 py-3 uppercase font-bold text-[10px] text-slate-600">{{ e.status }}</td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" @click="openAssignModal(e)" class="text-blue-600 font-bold hover:underline">
                                    {{ e.assigned_agent ? 'Reassign' : 'Assign Agent' }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="enquiries.links && enquiries.links.length > 3" class="flex flex-wrap justify-end gap-1 text-xs">
                <Link
                    v-for="(link, idx) in enquiries.links"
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

        <Modal :show="Boolean(selectedEnquiry)" max-width="md" @close="selectedEnquiry = null">
            <div v-if="selectedEnquiry" class="p-6 space-y-4 text-xs">
                <h3 class="text-base font-bold text-slate-900">Assign Regional Agent</h3>
                <form @submit.prevent="submitAssignment" class="space-y-3">
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Approved Agent *</label>
                        <select v-model="assignForm.assigned_agent_id" required class="w-full text-xs rounded-xl border-slate-200">
                            <option value="">Select Agent</option>
                            <option v-for="a in agents" :key="a.id" :value="a.id">{{ a.name }} ({{ a.email }})</option>
                        </select>
                        <div v-if="assignForm.errors.assigned_agent_id" class="text-rose-600 mt-1">{{ assignForm.errors.assigned_agent_id }}</div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Admin Notes</label>
                        <textarea v-model="assignForm.admin_notes" rows="3" class="w-full text-xs rounded-xl border-slate-200" />
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="selectedEnquiry = null" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Cancel</button>
                        <button type="submit" :disabled="assignForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold">Save Assignment</button>
                    </div>
                </form>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
