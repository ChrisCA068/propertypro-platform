<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import FlashBanner from '@/Components/FlashBanner.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { useCompareStore } from '@/Utils/compareStore';
import { formatNgn } from '@/Utils/formatters';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, CheckCircle2, Layers, MapPin, Scale, X, XCircle } from 'lucide-vue-next';
import { onMounted, watch } from 'vue';

const props = defineProps({
    properties: {
        type: Array,
        default: () => [],
    },
});

const {
    compareSlugs,
    syncFromStorage,
    setCompareSlugs,
    removeCompare,
    pruneInvalidSlugs,
} = useCompareStore();

const syncWithServerProps = () => {
    syncFromStorage();
    const search = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : null;
    const requestedIds = search?.get('ids');
    const returnedSlugs = props.properties.map((p) => p.slug);

    if (requestedIds) {
        // Persist valid server-verified active slugs while discarding stale or unavailable entries.
        setCompareSlugs(returnedSlugs);
    } else if (compareSlugs.value.length > 0 && returnedSlugs.length === 0) {
        // Hydrate /properties/compare cleanly when navigated without explicit ?ids query param.
        router.get(route('properties.compare', { ids: compareSlugs.value.join(',') }), {}, {
            preserveScroll: true,
            replace: true,
        });
    } else if (returnedSlugs.length > 0) {
        pruneInvalidSlugs(returnedSlugs);
    }
};

onMounted(() => {
    syncWithServerProps();
});

watch(
    () => props.properties,
    () => {
        if (typeof window !== 'undefined') {
            const search = new URLSearchParams(window.location.search);
            if (search.get('ids')) {
                setCompareSlugs(props.properties.map((p) => p.slug));
            }
        }
    },
    { deep: true },
);

const removePropertyFromComparison = (slug) => {
    const remaining = props.properties
        .map((p) => p.slug)
        .filter((s) => s !== slug);

    removeCompare(slug);
    setCompareSlugs(remaining);

    router.get(
        route('properties.compare'),
        remaining.length > 0 ? { ids: remaining.join(',') } : {},
        { preserveScroll: true, replace: true },
    );
};

const comparisonRows = [
    { key: 'location', label: 'Location' },
    { key: 'category', label: 'Property Category' },
    { key: 'valuation', label: 'Total Valuation' },
    { key: 'entry', label: 'Minimum Entry / Unit Price' },
    { key: 'size', label: 'Land / Unit Size' },
    { key: 'title', label: 'Title Instrument & Clearance' },
    { key: 'payment', label: 'Payment Plans Supported' },
    { key: 'roi', label: 'Projected ROI (Annualized)' },
    { key: 'duration', label: 'Investment Duration' },
    { key: 'inventory', label: 'Available Units / Plots' },
];
</script>

<template>
    <Head title="Compare Properties — PropertyPro Marketplace" />

    <div class="min-h-screen bg-slate-50 text-slate-900 flex flex-col justify-between">
        <header class="sticky top-0 z-40 bg-slate-900/95 backdrop-blur-md border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <Link :href="route('welcome')" class="flex items-center gap-3">
                        <ApplicationLogo text-color="text-white" />
                    </Link>
                    <Link :href="route('properties.index')" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-300 hover:text-white">
                        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                        Back to Marketplace
                    </Link>
                </div>

                <div class="flex items-center gap-3">
                    <Link
                        v-if="$page.props.auth?.user"
                        :href="route('dashboard')"
                        class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold"
                    >
                        Dashboard
                    </Link>
                    <Link v-else :href="route('login')" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold">
                        Sign In
                    </Link>
                </div>
            </div>
        </header>

        <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 w-full flex-1 space-y-8">
            <FlashBanner :error-keys="['ids']" />

            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                <div>
                    <span class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-widest text-blue-600">
                        <Scale class="h-4 w-4" aria-hidden="true" /> Side-by-Side Comparison
                    </span>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1">Property Investment Matrix</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">
                        Compare up to 4 verified Nigerian properties across pricing, title documentation, payment flexibility, and projected returns.
                    </p>
                </div>
                <Link :href="route('properties.index')" class="px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-blue-600 text-white text-xs font-bold transition self-start">
                    Browse More Properties
                </Link>
            </div>

            <div v-if="properties.length > 0" class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs min-w-[680px]">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50/90">
                                <th class="p-4 sm:p-5 w-44 sm:w-52 text-[11px] font-bold uppercase tracking-wider text-slate-500 align-bottom sticky left-0 z-10 bg-slate-50 border-r border-slate-200/80">
                                    Criteria
                                </th>
                                <th v-for="prop in properties" :key="prop.id" class="p-4 sm:p-5 align-top min-w-[220px]">
                                    <div class="space-y-3">
                                        <div class="flex justify-end">
                                            <button
                                                type="button"
                                                @click="removePropertyFromComparison(prop.slug)"
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-rose-50 text-slate-600 hover:text-rose-700 text-[11px] font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                                                :aria-label="`Remove ${prop.title} from comparison`"
                                            >
                                                <X class="h-3.5 w-3.5" aria-hidden="true" />
                                                Remove
                                            </button>
                                        </div>
                                        <div class="h-32 rounded-2xl bg-slate-200 overflow-hidden">
                                            <img
                                                v-if="prop.media?.[0]?.external_url || prop.media?.[0]?.file_path"
                                                :src="prop.media[0].external_url || `/storage/${prop.media[0].file_path}`"
                                                :alt="prop.title"
                                                class="w-full h-full object-cover"
                                            />
                                            <div v-else class="w-full h-full flex items-center justify-center text-slate-400">
                                                <Layers class="h-8 w-8" aria-hidden="true" />
                                            </div>
                                        </div>
                                        <div>
                                            <span v-if="prop.property_code" class="text-[10px] font-mono font-bold text-blue-600">{{ prop.property_code }}</span>
                                            <h3 class="text-sm font-extrabold text-slate-900 line-clamp-2">{{ prop.title }}</h3>
                                        </div>
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="row in comparisonRows" :key="row.key" class="hover:bg-slate-50/50">
                                <td class="p-4 sm:px-5 font-bold text-slate-600 bg-slate-50/95 sticky left-0 z-10 border-r border-slate-200/80">{{ row.label }}</td>
                                <td v-for="prop in properties" :key="`${row.key}-${prop.id}`" class="p-4 sm:px-5 text-slate-800">
                                    <template v-if="row.key === 'location'">
                                        <span class="inline-flex items-center gap-1 font-medium">
                                            <MapPin class="h-3.5 w-3.5 text-slate-400 shrink-0" aria-hidden="true" />
                                            {{ prop.location_city }}, {{ prop.location_state }}
                                        </span>
                                    </template>
                                    <template v-else-if="row.key === 'category'">
                                        <span class="capitalize font-semibold">{{ String(prop.property_type || '').replace(/_/g, ' ') }}</span>
                                    </template>
                                    <template v-else-if="row.key === 'valuation'">
                                        <span class="font-mono font-extrabold text-slate-900">{{ formatNgn(prop.price_total, 0) }}</span>
                                    </template>
                                    <template v-else-if="row.key === 'entry'">
                                        <span class="font-mono font-extrabold text-blue-600">{{ formatNgn(prop.price_per_unit || prop.min_investment_amount, 0) }}</span>
                                    </template>
                                    <template v-else-if="row.key === 'size'">
                                        <span class="font-mono font-semibold">
                                            {{ prop.land_size_sqm ? `${prop.land_size_sqm} sqm (Land)` : (prop.unit_size_sqm ? `${prop.unit_size_sqm} sqm (Unit)` : 'Standard Allocation') }}
                                        </span>
                                    </template>
                                    <template v-else-if="row.key === 'title'">
                                        <div class="space-y-1.5">
                                            <div class="font-semibold">{{ prop.title_document_type || prop.estate?.title_document_type || 'Root of Title Reviewed' }}</div>
                                            <StatusBadge :status="prop.legal_clearance_status" size="sm" />
                                        </div>
                                    </template>
                                    <template v-else-if="row.key === 'payment'">
                                        <div class="flex flex-wrap gap-1.5">
                                            <span v-if="prop.supports_outright" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold text-[10px]">
                                                <CheckCircle2 class="h-3 w-3" aria-hidden="true" /> Outright
                                            </span>
                                            <span v-if="prop.supports_instalments" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 font-bold text-[10px]">
                                                <CheckCircle2 class="h-3 w-3" aria-hidden="true" /> Instalments
                                            </span>
                                            <span v-if="!prop.supports_outright && !prop.supports_instalments" class="inline-flex items-center gap-1 text-slate-400">
                                                <XCircle class="h-3 w-3" aria-hidden="true" /> Consult Team
                                            </span>
                                        </div>
                                    </template>
                                    <template v-else-if="row.key === 'roi'">
                                        <span class="font-mono font-bold text-emerald-700">
                                            {{ prop.expected_roi_percent ? `${prop.expected_roi_percent}% p.a. (Est.)` : 'Capital Appreciation' }}
                                        </span>
                                    </template>
                                    <template v-else-if="row.key === 'duration'">
                                        <span class="font-mono">{{ prop.projected_tenure_months ? `${prop.projected_tenure_months} Months` : 'Open / Flexible' }}</span>
                                    </template>
                                    <template v-else-if="row.key === 'inventory'">
                                        <div class="space-y-0.5 font-mono">
                                            <div v-if="prop.plots_total_count > 0" class="font-bold text-emerald-700">
                                                {{ prop.plots_available_count }} / {{ prop.plots_total_count }} Plots Open
                                            </div>
                                            <div v-if="prop.total_units" class="text-slate-600">
                                                {{ prop.available_units ?? 0 }} / {{ prop.total_units }} Units Left
                                            </div>
                                        </div>
                                    </template>
                                </td>
                            </tr>
                            <tr>
                                <td class="p-4 sm:px-5 font-bold text-slate-600 bg-slate-50/95 sticky left-0 z-10 border-r border-slate-200/80">Action</td>
                                <td v-for="prop in properties" :key="`action-${prop.id}`" class="p-4 sm:px-5">
                                    <Link
                                        :href="route('properties.show', prop.slug)"
                                        class="inline-block w-full text-center py-2.5 px-4 rounded-xl bg-slate-900 hover:bg-blue-600 text-white text-xs font-bold transition"
                                    >
                                        Inspect Property &rarr;
                                    </Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-else class="bg-white rounded-3xl border border-slate-200/80 p-12 text-center space-y-4">
                <div class="h-12 w-12 rounded-2xl bg-blue-50 text-blue-600 mx-auto flex items-center justify-center">
                    <Scale class="h-6 w-6" aria-hidden="true" />
                </div>
                <h3 class="text-lg font-bold text-slate-900">No Properties Selected for Comparison</h3>
                <p class="text-xs text-slate-500 max-w-md mx-auto">
                    Select up to 4 active listings in the property marketplace using the Compare button to examine returns, pricing, and title documents side by side.
                </p>
                <Link :href="route('properties.index')" class="inline-block px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                    Open Property Marketplace
                </Link>
            </div>
        </main>

        <footer class="bg-slate-950 text-slate-400 py-10 border-t border-slate-800 text-xs">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4">
                <p>&copy; {{ new Date().getFullYear() }} PropertyPro Technology Limited.</p>
                <p>NGN Real Estate Comparison &amp; Due Diligence Matrix</p>
            </div>
        </footer>
    </div>
</template>
