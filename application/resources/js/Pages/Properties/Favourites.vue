<script setup>
import FlashBanner from '@/Components/FlashBanner.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { formatNgn } from '@/Utils/formatters';
import { Head, Link, router } from '@inertiajs/vue3';
import { Bell, BellOff, Heart, Layers, MapPin, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps({
    favourites: {
        type: Object,
        required: true,
    },
});

const togglingAlertSlug = ref('');
const removingSlug = ref('');

const toggleAlert = (fav) => {
    const slug = fav.property?.slug;
    if (!slug || togglingAlertSlug.value || removingSlug.value) return;
    togglingAlertSlug.value = slug;
    router.patch(
        route('properties.favourite.alert', slug),
        { notify_on_availability: !fav.notify_on_availability },
        {
            preserveScroll: true,
            onFinish: () => {
                togglingAlertSlug.value = '';
            },
        },
    );
};

const removeFavourite = (fav) => {
    const slug = fav.property?.slug;
    if (!slug || removingSlug.value || togglingAlertSlug.value) return;
    removingSlug.value = slug;
    router.post(
        route('properties.favourite.toggle', slug),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                removingSlug.value = '';
            },
        },
    );
};
</script>

<template>
    <Head title="Saved Properties & Availability Alerts" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 class="font-bold text-xl text-slate-900 leading-tight flex items-center gap-2">
                        <Heart class="h-5 w-5 text-rose-500 fill-rose-500" aria-hidden="true" />
                        Saved Properties &amp; Availability Alerts
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Track favourite investments and receive instant NGN listing &amp; released-plot availability alerts
                    </p>
                </div>
                <Link
                    :href="route('properties.index')"
                    class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-sm self-start"
                >
                    Browse Marketplace &rarr;
                </Link>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <FlashBanner :include-flash="false" :error-keys="['favourite', 'notify_on_availability']" />

            <div v-if="favourites.data && favourites.data.length > 0" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <div
                    v-for="fav in favourites.data"
                    :key="fav.id"
                    class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden flex flex-col justify-between"
                >
                    <div>
                        <div class="h-44 bg-slate-100 relative overflow-hidden">
                            <img
                                v-if="fav.property?.media?.[0]?.external_url || fav.property?.media?.[0]?.file_path"
                                :src="fav.property.media[0].external_url || `/storage/${fav.property.media[0].file_path}`"
                                :alt="fav.property?.title"
                                class="w-full h-full object-cover"
                            />
                            <div v-else class="w-full h-full flex items-center justify-center text-slate-400">
                                <Layers class="h-10 w-10" aria-hidden="true" />
                            </div>
                            <div class="absolute top-3 right-3">
                                <StatusBadge :status="fav.property?.status" size="sm" />
                            </div>
                        </div>

                        <div class="p-5 space-y-3">
                            <div>
                                <div class="text-[11px] text-slate-500 flex items-center gap-1">
                                    <MapPin class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                                    {{ fav.property?.location_city }}, {{ fav.property?.location_state }}
                                </div>
                                <h3 class="font-extrabold text-base text-slate-900 mt-1 line-clamp-1">{{ fav.property?.title }}</h3>
                            </div>

                            <div class="grid grid-cols-2 gap-3 pt-3 border-t border-slate-100 text-xs">
                                <div>
                                    <span class="text-[10px] font-bold text-slate-400 uppercase block">Minimum Entry</span>
                                    <span class="font-mono font-extrabold text-blue-600">
                                        {{ formatNgn(fav.property?.price_per_unit || fav.property?.min_investment_amount, 0) }}
                                    </span>
                                </div>
                                <div class="text-right">
                                    <span class="text-[10px] font-bold text-slate-400 uppercase block">Available Plots</span>
                                    <span class="font-mono font-bold text-emerald-700">
                                        {{ fav.property?.plots_available_count ?? 0 }} Plots
                                    </span>
                                </div>
                            </div>

                            <!-- Availability Notification Toggle -->
                            <div class="flex items-center justify-between bg-slate-50 rounded-xl p-3 border border-slate-100">
                                <div class="flex items-center gap-2 text-xs">
                                    <Bell v-if="fav.notify_on_availability" class="h-4 w-4 text-blue-600" aria-hidden="true" />
                                    <BellOff v-else class="h-4 w-4 text-slate-400" aria-hidden="true" />
                                    <span class="font-semibold text-slate-700">Availability Alerts</span>
                                </div>
                                <button
                                    type="button"
                                    @click="toggleAlert(fav)"
                                    :disabled="togglingAlertSlug === fav.property?.slug || removingSlug === fav.property?.slug"
                                    :aria-pressed="Boolean(fav.notify_on_availability)"
                                    :class="fav.notify_on_availability ? 'bg-blue-600 text-white' : 'bg-slate-200 text-slate-700'"
                                    class="px-3 py-1 rounded-lg text-[11px] font-bold transition disabled:opacity-50"
                                >
                                    {{ togglingAlertSlug === fav.property?.slug ? 'Saving...' : (fav.notify_on_availability ? 'Enabled' : 'Paused') }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="px-5 pb-5 flex items-center gap-2">
                        <Link
                            :href="route('properties.show', fav.property.slug)"
                            class="flex-1 py-2.5 text-center rounded-xl bg-slate-900 hover:bg-blue-600 text-white text-xs font-bold transition"
                        >
                            View Property &rarr;
                        </Link>
                        <button
                            type="button"
                            @click="removeFavourite(fav)"
                            :disabled="removingSlug === fav.property?.slug || togglingAlertSlug === fav.property?.slug"
                            class="p-2.5 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 transition disabled:opacity-50"
                            title="Remove from Saved Properties"
                            :aria-label="`Remove ${fav.property?.title} from saved properties`"
                        >
                            <Trash2 class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </div>

            <div v-else class="bg-white rounded-3xl border border-slate-200/80 p-12 text-center space-y-4">
                <div class="h-12 w-12 rounded-2xl bg-rose-50 text-rose-500 mx-auto flex items-center justify-center">
                    <Heart class="h-6 w-6" aria-hidden="true" />
                </div>
                <h3 class="text-lg font-bold text-slate-900">Your Watchlist Is Empty</h3>
                <p class="text-xs text-slate-500 max-w-md mx-auto">
                    Save any property from the marketplace to track unit allocations, plot releases, and availability updates.
                </p>
                <Link :href="route('properties.index')" class="inline-block px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                    Discover Properties
                </Link>
            </div>

            <!-- Favourites Pagination -->
            <div v-if="favourites.links && favourites.links.length > 3" class="flex justify-center pt-2">
                <nav aria-label="Saved properties pagination" class="flex flex-wrap items-center gap-1.5 p-1.5 bg-white rounded-2xl border border-slate-200/80 shadow-sm text-xs">
                    <template v-for="(link, i) in favourites.links" :key="i">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            :class="['px-3 py-1.5 rounded-xl font-bold', link.active ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100']"
                        ><span v-html="link.label" /></Link>
                        <span v-else class="px-3 py-1.5 text-slate-300" v-html="link.label" />
                    </template>
                </nav>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
