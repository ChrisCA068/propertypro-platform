<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    inspections: Object,
    properties: Array,
    guides: Array,
    statuses: Array,
    filters: Object,
});

const statusFilter = ref(props.filters.status || '');
const propertyFilter = ref(props.filters.property_id || '');
const dateFilter = ref(props.filters.date || '');
const assignmentFilter = ref(props.filters.assignment || '');

const selectedInspection = ref(null);

const updateForm = useForm({
    status: '',
    admin_notes: '',
    assigned_guide_id: null,
});

const applyFilters = () => {
    router.get(route('admin.inspections.index'), {
        status: statusFilter.value,
        property_id: propertyFilter.value,
        date: dateFilter.value,
        assignment: assignmentFilter.value,
    }, {
        preserveState: true,
        replace: true,
    });
};

const openStatusModal = (insp) => {
    selectedInspection.value = insp;
    updateForm.status = insp.status;
    updateForm.admin_notes = insp.admin_notes || '';
    updateForm.assigned_guide_id = insp.assigned_guide_id || null;
};

const submitStatusUpdate = () => {
    if (!selectedInspection.value) return;
    updateForm.patch(route('admin.inspections.update', selectedInspection.value.uuid), {
        onSuccess: () => {
            selectedInspection.value = null;
        },
    });
};
</script>

<template>
    <Head title="Site Inspection Operations Console" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 class="font-bold text-xl text-gray-900 leading-tight">Property Site Inspections Console</h2>
                    <p class="text-xs text-gray-500 mt-1">Review investor viewing requests, coordinate site agents, and confirm physical due diligence</p>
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
                                v-model="propertyFilter"
                                @change="applyFilters"
                                class="text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500 max-w-xs truncate"
                            >
                                <option value="">All Properties</option>
                                <option v-for="p in properties" :key="p.id" :value="p.id">{{ p.title }}</option>
                            </select>
                        </div>
                        <div>
                            <input
                                v-model="dateFilter"
                                type="date"
                                @change="applyFilters"
                                class="text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500 font-mono"
                            />
                        </div>
                        <div>
                            <select
                                v-model="assignmentFilter"
                                @change="applyFilters"
                                class="text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                            >
                                <option value="">All Assignments</option>
                                <option value="unassigned">Pending Regional Assignment</option>
                                <option value="assigned">Assigned</option>
                            </select>
                        </div>
                    </div>

                    <div class="text-xs text-gray-500 font-medium">
                        Showing {{ inspections.data.length }} of {{ inspections.total }} bookings
                    </div>
                </div>

                <!-- Inspections Table -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-gray-50 border-b border-gray-100 text-gray-500 uppercase tracking-wider font-semibold">
                                    <th class="py-4 px-6">Investor</th>
                                    <th class="py-4 px-6">Property</th>
                                    <th class="py-4 px-6">Date & Slot</th>
                                    <th class="py-4 px-6">Party Size</th>
                                    <th class="py-4 px-6">Status</th>
                                    <th class="py-4 px-6 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="insp in inspections.data" :key="insp.id" class="hover:bg-gray-50 transition-colors">
                                    <td class="py-4 px-6">
                                        <div class="font-bold text-gray-900 text-sm">{{ insp.user?.name }}</div>
                                        <div class="text-gray-500 text-[11px]">{{ insp.user?.email }} &bull; {{ insp.user?.phone ?? 'No phone' }}</div>
                                        <div v-if="insp.notes" class="text-gray-400 text-[10px] italic mt-1 max-w-xs truncate">
                                            "{{ insp.notes }}"
                                        </div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <div class="font-semibold text-gray-900 max-w-xs truncate">{{ insp.property?.title }}</div>
                                        <div class="text-gray-500 text-[11px]">{{ insp.property?.location_city }}, {{ insp.property?.location_state }}</div>
                                    </td>
                                    <td class="py-4 px-6 font-mono">
                                        <div class="font-bold text-gray-900">{{ insp.inspection_date }}</div>
                                        <div class="text-indigo-600 text-[11px]">{{ insp.time_slot }}</div>
                                    </td>
                                    <td class="py-4 px-6 font-mono">
                                        <span class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-700">
                                            👥 {{ insp.attendees_count }} attendee(s)
                                        </span>
                                    </td>
                                    <td class="py-4 px-6">
                                        <span
                                            class="inline-block px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider"
                                            :class="{
                                                'bg-emerald-50 text-emerald-700 border border-emerald-200': insp.status === 'confirmed',
                                                'bg-amber-50 text-amber-700 border border-amber-200': insp.status === 'pending',
                                                'bg-blue-50 text-blue-700': insp.status === 'attended',
                                                'bg-rose-50 text-rose-700': insp.status === 'cancelled',
                                            }"
                                        >
                                            {{ insp.status }}
                                        </span>
                                        <div v-if="insp.confirmed_by" class="text-[10px] text-gray-400 mt-1">
                                            by {{ insp.confirmed_by.name }}
                                        </div>
                                    </td>
                                    <td class="py-4 px-6 text-right">
                                        <button
                                            @click="openStatusModal(insp)"
                                            class="px-3 py-1.5 text-xs font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors"
                                        >
                                            Manage Status
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="inspections.data.length === 0">
                                    <td colspan="6" class="py-12 text-center text-gray-400">
                                        No inspection bookings found matching filters.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div v-if="inspections.links.length > 3" class="p-4 border-t border-gray-100 flex justify-between items-center text-xs">
                        <div class="text-gray-500">
                            Page {{ inspections.current_page }} of {{ inspections.last_page }}
                        </div>
                        <div class="flex gap-1">
                            <Component
                                :is="link.url ? Link : 'span'"
                                v-for="(link, i) in inspections.links"
                                :key="i"
                                :href="link.url"
                                v-html="link.label"
                                class="px-3 py-1.5 rounded-lg border text-xs"
                                :class="link.active ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Status Update Modal -->
        <div v-if="selectedInspection" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/50 backdrop-blur-sm">
            <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl border border-gray-100 space-y-6">
                <div>
                    <h3 class="font-bold text-base text-gray-900">Manage Site Inspection Booking</h3>
                    <p class="text-xs text-gray-500 mt-1">
                        {{ selectedInspection.user?.name }} &bull; {{ selectedInspection.property?.title }} &bull; {{ selectedInspection.inspection_date }}
                    </p>
                </div>

                <form @submit.prevent="submitStatusUpdate" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Update Operational Status</label>
                        <select
                            v-model="updateForm.status"
                            required
                            class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                        >
                            <option value="pending">Pending</option>
                            <option value="confirmed">Confirmed</option>
                            <option value="attended">Attended</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>

                    <div v-if="guides && guides.length > 0">
                        <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Assign Site Guide</label>
                        <select
                            v-model="updateForm.assigned_guide_id"
                            class="w-full text-sm border-gray-200 rounded-xl py-2.5 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                        >
                            <option :value="null">-- No Guide Assigned --</option>
                            <option v-for="g in guides" :key="g.id" :value="g.id">{{ g.name }} ({{ g.email }})</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">Administrative Feedback / Site Guide Notes</label>
                        <textarea
                            v-model="updateForm.admin_notes"
                            rows="3"
                            placeholder="Add meeting point instructions, assigned tour guide name, or reason for cancellation..."
                            class="w-full text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                        ></textarea>
                    </div>

                    <div class="flex justify-end gap-3 pt-4 border-t border-gray-100">
                        <button
                            type="button"
                            @click="selectedInspection = null"
                            class="px-4 py-2 text-xs font-semibold text-gray-600 hover:bg-gray-100 rounded-xl"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="updateForm.processing"
                            class="px-5 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-sm disabled:opacity-50"
                        >
                            {{ updateForm.processing ? 'Updating...' : 'Save Status' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
