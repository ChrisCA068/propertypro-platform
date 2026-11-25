<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';

const props = defineProps({
    inspections: Object,
});

const cancelInspection = (insp) => {
    if (confirm('Are you sure you want to cancel your scheduled property inspection?')) {
        router.patch(route('investor.inspections.cancel', insp.uuid));
    }
};
</script>

<template>
    <Head title="My Property Inspections" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 class="font-bold text-xl text-gray-900 leading-tight">My Property Site Inspections</h2>
                    <p class="text-xs text-gray-500 mt-1">Track scheduled physical site visits, view confirmations, and meet your on-ground property guides</p>
                </div>
                <div>
                    <Link
                        :href="route('properties.index')"
                        class="px-4 py-2 text-xs font-semibold text-white bg-indigo-600 rounded-xl hover:bg-indigo-700 shadow-sm"
                    >
                        Browse Properties to Visit
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <!-- Inspections List -->
                <div v-if="inspections.data.length > 0" class="space-y-4">
                    <div
                        v-for="insp in inspections.data"
                        :key="insp.id"
                        class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 flex flex-col md:flex-row justify-between items-start md:items-center gap-6"
                    >
                        <div class="flex items-start gap-4">
                            <div class="w-16 h-16 rounded-xl bg-gray-100 overflow-hidden flex-shrink-0 flex items-center justify-center">
                                <img
                                    v-if="insp.property?.media?.[0]?.file_path"
                                    :src="`/storage/${insp.property.media[0].file_path}`"
                                    :alt="insp.property.title"
                                    class="w-full h-full object-cover"
                                />
                                <span v-else class="text-2xl">🏡</span>
                            </div>

                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="font-bold text-base text-gray-900">{{ insp.property?.title }}</h3>
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider"
                                        :class="{
                                            'bg-emerald-50 text-emerald-700 border border-emerald-200': insp.status === 'confirmed',
                                            'bg-amber-50 text-amber-700 border border-amber-200': insp.status === 'pending',
                                            'bg-blue-50 text-blue-700': insp.status === 'attended',
                                            'bg-rose-50 text-rose-700': insp.status === 'cancelled',
                                        }"
                                    >
                                        {{ insp.status }}
                                    </span>
                                </div>
                                <div class="text-xs text-gray-500 mt-0.5">{{ insp.property?.location_address }}, {{ insp.property?.location_city }}</div>

                                <div class="flex flex-wrap gap-4 text-xs font-mono mt-3 text-gray-700">
                                    <div class="flex items-center gap-1">
                                        🗓️ <span class="font-semibold">{{ insp.inspection_date }}</span>
                                    </div>
                                    <div class="flex items-center gap-1">
                                        ⏰ <span class="text-indigo-600 font-semibold">{{ insp.time_slot }}</span>
                                    </div>
                                    <div class="flex items-center gap-1">
                                        👥 <span>{{ insp.attendees_count }} person(s)</span>
                                    </div>
                                </div>

                                <div v-if="insp.admin_notes" class="mt-3 p-3 bg-indigo-50/60 rounded-xl text-xs text-indigo-900 border border-indigo-100/50">
                                    <span class="font-bold">Site Guide Instructions:</span> {{ insp.admin_notes }}
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-3 w-full md:w-auto justify-end border-t md:border-t-0 pt-4 md:pt-0 border-gray-100">
                            <Link
                                :href="route('properties.show', insp.property?.slug)"
                                class="px-4 py-2 text-xs font-semibold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50"
                            >
                                View Property
                            </Link>

                            <button
                                v-if="['pending', 'confirmed'].includes(insp.status)"
                                @click="cancelInspection(insp)"
                                class="px-4 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 rounded-xl"
                            >
                                Cancel Visit
                            </button>
                        </div>
                    </div>
                </div>

                <div v-else class="bg-white rounded-2xl shadow-sm border border-gray-100 p-12 text-center">
                    <span class="text-4xl block mb-3">📍</span>
                    <h3 class="font-bold text-base text-gray-900">No Scheduled Site Visits</h3>
                    <p class="text-xs text-gray-500 mt-1 max-w-sm mx-auto">
                        Experience our prime properties in person before investing. Book a guided physical site inspection with certified on-ground consultants.
                    </p>
                    <Link
                        :href="route('properties.index')"
                        class="mt-6 inline-block px-5 py-2.5 text-xs font-bold text-white bg-indigo-600 rounded-xl hover:bg-indigo-700 shadow-sm"
                    >
                        Explore Properties
                    </Link>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
