<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link, router } from '@inertiajs/vue3';

const props = defineProps({
    inspections: {
        type: Object,
        default: () => ({ data: [] }),
    },
});

const isCancellable = (status) => {
    return ['pending', 'confirmed'].includes(status);
};

const cancelInspection = (insp) => {
    if (confirm('Are you sure you want to cancel your scheduled property inspection appointment?')) {
        router.patch(route('investor.inspections.cancel', insp.uuid));
    }
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    return new Date(dateStr).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
};
</script>

<template>
    <Head title="My Property Inspections" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Physical Property Inspections</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Track scheduled physical site visits, view verified guide instructions, and manage your property appointments.
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <Link
                        :href="route('properties.index')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition shadow-sm shadow-blue-500/20"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Browse Properties to Visit
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
                <!-- Flash Notification -->
                <div v-if="$page.props.flash?.success" class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl text-xs font-bold flex items-center gap-2">
                    <svg class="h-4 w-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    {{ $page.props.flash.success }}
                </div>
                <div v-if="$page.props.errors?.inspection" class="p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl text-xs font-bold">
                    {{ $page.props.errors.inspection }}
                </div>

                <!-- Inspections List -->
                <div v-if="inspections.data && inspections.data.length > 0" class="space-y-4">
                    <div
                        v-for="insp in inspections.data"
                        :key="insp.id"
                        class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-6 flex flex-col md:flex-row justify-between items-start md:items-center gap-6 hover:border-slate-300 transition"
                    >
                        <div class="flex items-start gap-4">
                            <div class="w-16 h-16 rounded-2xl bg-slate-100 overflow-hidden shrink-0 flex items-center justify-center border border-slate-200">
                                <img
                                    v-if="insp.property?.media?.[0]?.external_url || insp.property?.media?.[0]?.file_path"
                                    :src="insp.property.media[0].external_url || `/storage/${insp.property.media[0].file_path}`"
                                    :alt="insp.property.title"
                                    class="w-full h-full object-cover"
                                />
                                <span v-else class="text-2xl">🏡</span>
                            </div>

                            <div class="space-y-1">
                                <div class="flex items-center gap-2">
                                    <h3 class="font-bold text-sm text-slate-900">{{ insp.property?.title }}</h3>
                                    <StatusBadge :status="insp.status" size="sm" />
                                </div>
                                <p class="text-xs text-slate-500">
                                    {{ insp.property?.location_address }}, {{ insp.property?.location_city }}
                                </p>

                                <div class="flex flex-wrap items-center gap-4 text-xs font-mono mt-3 text-slate-700">
                                    <div class="flex items-center gap-1.5 bg-slate-50 px-2.5 py-1 rounded-lg border border-slate-200/60">
                                        <span>🗓️</span>
                                        <span class="font-bold text-slate-900">{{ formatDate(insp.inspection_date) }}</span>
                                    </div>
                                    <div class="flex items-center gap-1.5 bg-slate-50 px-2.5 py-1 rounded-lg border border-slate-200/60">
                                        <span>⏰</span>
                                        <span class="text-blue-600 font-bold">{{ insp.time_slot }}</span>
                                    </div>
                                    <div class="flex items-center gap-1.5 bg-slate-50 px-2.5 py-1 rounded-lg border border-slate-200/60">
                                        <span>👥</span>
                                        <span>{{ insp.attendees_count }} Attendee(s)</span>
                                    </div>
                                </div>

                                <div v-if="insp.admin_notes" class="mt-3 p-3 bg-blue-50/60 rounded-xl text-xs text-blue-900 border border-blue-100">
                                    <span class="font-bold">Site Guide Instructions:</span> {{ insp.admin_notes }}
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2.5 w-full md:w-auto justify-end border-t md:border-t-0 pt-4 md:pt-0 border-slate-100">
                            <Link
                                v-if="insp.property?.slug"
                                :href="route('properties.show', insp.property.slug)"
                                class="px-3.5 py-2 text-xs font-bold text-slate-700 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 transition"
                            >
                                View Property
                            </Link>

                            <button
                                v-if="isCancellable(insp.status)"
                                @click="cancelInspection(insp)"
                                class="px-3.5 py-2 text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200/80 rounded-xl transition"
                            >
                                Cancel Appointment
                            </button>
                        </div>
                    </div>

                    <!-- Pagination -->
                    <div v-if="inspections.links && inspections.links.length > 3" class="pt-4 flex justify-between items-center text-xs text-slate-500">
                        <div>
                            Showing {{ inspections.from || 0 }} to {{ inspections.to || 0 }} of {{ inspections.total || 0 }} inspections
                        </div>
                        <div class="flex items-center gap-1">
                            <Component
                                :is="link.url ? Link : 'span'"
                                v-for="(link, idx) in inspections.links"
                                :key="idx"
                                :href="link.url"
                                v-html="link.label"
                                :class="[
                                    'px-2.5 py-1 rounded-lg text-xs font-medium transition',
                                    link.active ? 'bg-blue-600 text-white font-bold' : link.url ? 'text-slate-700 hover:bg-slate-200' : 'text-slate-300 pointer-events-none'
                                ]"
                            />
                        </div>
                    </div>
                </div>

                <!-- Empty State -->
                <div v-else class="bg-white rounded-3xl border border-slate-200/80 p-12 text-center space-y-4 shadow-sm">
                    <div class="h-16 w-16 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto text-2xl">
                        🏡
                    </div>
                    <div class="space-y-1">
                        <h3 class="text-base font-bold text-slate-900">No Property Site Visits Scheduled</h3>
                        <p class="text-xs text-slate-500 max-w-md mx-auto leading-relaxed">
                            Interested in inspecting a physical property asset in person? You can schedule a guided physical site visit from any active property listing.
                        </p>
                    </div>
                    <Link
                        :href="route('properties.index')"
                        class="inline-flex px-4 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-500 shadow-sm shadow-blue-500/20"
                    >
                        Browse Real Estate Marketplace
                    </Link>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
