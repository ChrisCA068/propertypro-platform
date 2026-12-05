<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import ComparisonTray from '@/Components/ComparisonTray.vue';
import EstatePlotMap from '@/Components/EstatePlotMap.vue';
import FinCard from '@/Components/FinCard.vue';
import FlashBanner from '@/Components/FlashBanner.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import StepperModal from '@/Components/StepperModal.vue';
import { useCompareStore } from '@/Utils/compareStore';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Bell, Heart, Scale } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    property: {
        type: Object,
        required: true,
    },
    plots: {
        type: Array,
        default: () => [],
    },
    referralCode: {
        type: String,
        default: '',
    },
    isFavourited: {
        type: Boolean,
        default: false,
    },
    notifyOnAvailability: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();
const isAuthenticated = computed(() => Boolean(page.props.auth?.user));
const canReservePlots = computed(() => Boolean(page.props.auth?.user?.email_verified));
const reservingUuid = ref('');
const favouriteProcessing = ref(false);
const alertProcessing = ref(false);

const {
    compareLimitWarning,
    syncFromStorage,
    isCompared,
    appendCompare,
    removeCompare,
    clearCompareWarning,
} = useCompareStore();

onMounted(() => {
    syncFromStorage();
});

const handleCompareToggle = () => {
    if (isCompared(props.property.slug)) {
        removeCompare(props.property.slug);
        return;
    }
    appendCompare(props.property.slug);
};

const toggleFavourite = () => {
    if (!isAuthenticated.value) {
        router.visit(route('login'));
        return;
    }
    if (favouriteProcessing.value) return;
    favouriteProcessing.value = true;
    router.post(
        route('properties.favourite.toggle', props.property.slug),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                favouriteProcessing.value = false;
            },
        },
    );
};

const toggleAvailabilityAlert = () => {
    if (alertProcessing.value) return;
    alertProcessing.value = true;
    router.patch(
        route('properties.favourite.alert', props.property.slug),
        { notify_on_availability: !props.notifyOnAvailability },
        {
            preserveScroll: true,
            onFinish: () => {
                alertProcessing.value = false;
            },
        },
    );
};

const reservePlot = (plot) => {
    if (!canReservePlots.value || reservingUuid.value) return;
    reservingUuid.value = plot.uuid;
    router.post(
        route('properties.plots.reserve', [props.property.slug, plot.uuid]),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                reservingUuid.value = '';
            },
        },
    );
};

const unitsToBuy = ref(1);
const selectedMediaIndex = ref(0);
const showInspectionModal = ref(false);

const isClearedForSale = computed(() => {
    return props.property.legal_clearance_status === 'cleared_for_fractional_sale' && props.property.status === 'active';
});

const unitPrice = computed(() => {
    return Number(props.property.price_per_unit || props.property.price_total || 0);
});

const totalCommitment = computed(() => {
    return unitPrice.value * (unitsToBuy.value || 1);
});

const investForm = useForm({
    units_count: 1,
    investment_model: props.property.investment_model,
    payment_plan: 'outright',
    instalment_count: 3,
});

const submitInvestment = () => {
    if (!isClearedForSale.value) return;
    investForm.units_count = unitsToBuy.value;
    investForm.post(route('investor.invest', props.property.slug));
};

const incrementUnits = () => {
    const max = props.property.available_units || 1000;
    if (unitsToBuy.value < max) {
        unitsToBuy.value++;
    }
};

const decrementUnits = () => {
    if (unitsToBuy.value > 1) {
        unitsToBuy.value--;
    }
};

const enquiryForm = useForm({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    message: 'I am interested in this investment opportunity. Please provide additional investment details.',
    referral_code: props.referralCode || '',
});

const submitEnquiry = () => {
    enquiryForm.post(route('properties.enquire', props.property.slug), {
        onSuccess: () => enquiryForm.reset('first_name', 'last_name', 'email', 'phone', 'message'),
    });
};

const inspectionForm = useForm({
    inspection_date: '',
    time_slot: '10:00 AM - 12:00 PM',
    attendees_count: 1,
    notes: '',
});

const submitInspection = () => {
    inspectionForm.post(route('properties.inspections.store', props.property.slug), {
        onSuccess: () => {
            showInspectionModal.value = false;
            inspectionForm.reset('inspection_date', 'notes');
        },
    });
};

const formatCurrency = (val, curr = props.property.currency || 'NGN') => {
    return new Intl.NumberFormat('en-NG', { style: 'currency', currency: curr, maximumFractionDigits: 0 }).format(val || 0);
};
</script>

<template>
    <Head :title="`${property.title} — PropertyPro Prospectus`" />

    <div class="min-h-screen bg-slate-50 text-slate-900 font-sans antialiased selection:bg-blue-600 selection:text-white flex flex-col justify-between">
        <!-- Top Institutional Navigation -->
        <header class="sticky top-0 z-40 bg-slate-900/95 backdrop-blur-md border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <Link :href="route('welcome')" class="flex items-center gap-3">
                        <ApplicationLogo text-color="text-white" />
                    </Link>
                    <span class="hidden sm:inline-block text-slate-500">/</span>
                    <Link :href="route('properties.index')" class="hidden sm:inline-flex items-center gap-1.5 text-xs text-slate-300 hover:text-white font-semibold transition-colors">
                        &larr; Return to Catalog
                    </Link>
                </div>

                <div class="flex items-center gap-2 sm:gap-3">
                    <button
                        type="button"
                        @click="toggleFavourite"
                        :disabled="favouriteProcessing"
                        :aria-pressed="isFavourited"
                        :aria-label="isFavourited ? 'Remove property from saved list' : 'Save property to favourites'"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold transition disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400"
                    >
                        <Heart :class="isFavourited ? 'h-3.5 w-3.5 text-rose-400 fill-rose-400' : 'h-3.5 w-3.5 text-slate-300'" aria-hidden="true" />
                        <span class="hidden sm:inline">{{ favouriteProcessing ? 'Saving...' : (isFavourited ? 'Saved' : 'Save') }}</span>
                    </button>

                    <button
                        type="button"
                        @click="handleCompareToggle"
                        :aria-pressed="isCompared(property.slug)"
                        :aria-label="isCompared(property.slug) ? 'Remove property from comparison' : 'Add property to comparison'"
                        :class="isCompared(property.slug) ? 'bg-blue-600 text-white hover:bg-blue-500' : 'bg-white/10 hover:bg-white/20 text-white'"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400"
                    >
                        <Scale class="h-3.5 w-3.5" aria-hidden="true" />
                        <span class="hidden sm:inline">{{ isCompared(property.slug) ? 'Comparing' : 'Compare' }}</span>
                    </button>

                    <StatusBadge :status="property.legal_clearance_status" size="sm" pulse />

                    <Link
                        v-if="$page.props.auth?.user"
                        :href="route('dashboard')"
                        class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-all shadow-md shadow-blue-600/30"
                    >
                        Dashboard
                    </Link>
                    <Link
                        v-else
                        :href="route('login')"
                        class="px-4 py-2 rounded-xl text-slate-300 hover:text-white text-xs font-bold transition-colors"
                    >
                        Sign In
                    </Link>
                </div>
            </div>
        </header>

        <!-- Main Property Viewport -->
        <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full flex-1">
            <!-- Top-Level Feedback & Validation Banner -->
            <div class="mb-6">
                <FlashBanner
                    :error-keys="['favourite', 'notify_on_availability']"
                    :local-warning="compareLimitWarning"
                    @dismiss-warning="clearCompareWarning"
                />
            </div>

            <!-- Mobile Breadcrumb Link -->
            <div class="sm:hidden mb-4">
                <Link :href="route('properties.index')" class="inline-flex items-center gap-1 text-xs text-blue-600 font-bold">
                    &larr; Back to Property Catalog
                </Link>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Left 2 Columns: Media, Specifications, Legal Clearance & Enquiry -->
                <div class="lg:col-span-2 space-y-8">
                    <!-- Gallery Viewport & Thumbnails -->
                    <div class="bg-white rounded-3xl shadow-sm border border-slate-200/80 overflow-hidden">
                        <div class="h-96 sm:h-[420px] bg-slate-950 relative overflow-hidden flex items-center justify-center">
                            <template v-if="property.media && property.media.length > 0">
                                <img
                                    v-if="property.media[selectedMediaIndex]?.file_path"
                                    :src="`/storage/${property.media[selectedMediaIndex].file_path}`"
                                    :alt="property.media[selectedMediaIndex].title || property.title"
                                    class="w-full h-full object-cover"
                                />
                                <img
                                    v-else-if="property.media[selectedMediaIndex]?.external_url && !property.media[selectedMediaIndex]?.external_url.includes('youtube') && !property.media[selectedMediaIndex]?.external_url.includes('matterport')"
                                    :src="property.media[selectedMediaIndex].external_url"
                                    :alt="property.media[selectedMediaIndex].title || property.title"
                                    class="w-full h-full object-cover"
                                />
                                <div v-else-if="property.media[selectedMediaIndex]?.external_url" class="text-center p-8 text-white space-y-4 max-w-md">
                                    <div class="h-14 w-14 rounded-2xl bg-blue-600/30 text-blue-400 flex items-center justify-center text-3xl mx-auto ring-1 ring-blue-500/40">
                                        🌐
                                    </div>
                                    <h4 class="font-extrabold text-lg text-white">Interactive 3D Virtual Tour</h4>
                                    <p class="text-xs text-slate-300">
                                        Explore high-resolution architectural walkthroughs and property topography.
                                    </p>
                                    <a
                                        :href="property.media[selectedMediaIndex].external_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-block px-5 py-2.5 bg-blue-600 rounded-xl text-xs font-bold text-white hover:bg-blue-500 transition shadow-lg shadow-blue-600/40"
                                    >
                                        Launch Virtual Tour in New Window &rarr;
                                    </a>
                                </div>
                            </template>
                            <div v-else class="text-slate-400 text-center space-y-2">
                                <div class="text-4xl">🏢</div>
                                <p class="text-xs font-semibold">Institutional Property Presentation</p>
                            </div>

                            <!-- Model Pill Overlay -->
                            <div class="absolute top-4 left-4">
                                <span class="px-3 py-1 rounded-full text-[10px] font-bold bg-slate-900/90 text-white backdrop-blur-md shadow-md uppercase tracking-wider">
                                    {{ property.investment_model === 'fractional' ? 'Fractional Units' : 'Whole Property Purchase' }}
                                </span>
                            </div>
                        </div>

                        <!-- Thumbnails Bar -->
                        <div v-if="property.media && property.media.length > 1" class="p-3 bg-slate-50 border-t border-slate-100 flex gap-2 overflow-x-auto">
                            <button
                                v-for="(m, idx) in property.media"
                                :key="m.id || idx"
                                @click="selectedMediaIndex = idx"
                                class="w-20 h-14 rounded-xl overflow-hidden border-2 shrink-0 transition-all bg-slate-200"
                                :class="selectedMediaIndex === idx ? 'border-blue-600 shadow-md ring-2 ring-blue-500/30' : 'border-transparent opacity-70 hover:opacity-100'"
                            >
                                <img v-if="m.file_path" :src="`/storage/${m.file_path}`" class="w-full h-full object-cover" />
                                <img v-else-if="m.external_url && !m.external_url.includes('youtube')" :src="m.external_url" class="w-full h-full object-cover" />
                                <div v-else class="w-full h-full flex items-center justify-center text-xs bg-slate-900 text-white font-bold">3D</div>
                            </button>
                        </div>

                        <!-- Property Summary Header -->
                        <div class="p-6 sm:p-8 space-y-6">
                            <div class="space-y-2">
                                <div class="flex flex-wrap items-center gap-2 text-xs font-bold uppercase tracking-wider text-blue-600">
                                    <span>{{ String(property.property_type || '').replace(/_/g, ' ') }}</span>
                                    <span>&bull;</span>
                                    <span>{{ property.location_city }}, {{ property.location_state }}, {{ property.location_country }}</span>
                                    <span v-if="property.property_code" class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-mono">{{ property.property_code }}</span>
                                    <span v-if="property.estate" class="px-2 py-0.5 rounded bg-blue-50 text-blue-700">{{ property.estate.name }}</span>
                                </div>
                                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight leading-snug">
                                    {{ property.title }}
                                </h1>
                                <p class="text-xs sm:text-sm text-slate-500 flex items-center gap-1.5">
                                    <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                    <span>{{ property.location_address || `${property.location_city}, ${property.location_state}` }}</span>
                                </p>
                            </div>

                            <div v-if="isAuthenticated && isFavourited" class="flex items-center justify-between p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 text-xs">
                                <div class="flex items-center gap-2 text-slate-700 font-semibold">
                                    <Bell class="h-4 w-4 text-blue-600" />
                                    <span>Availability notifications for this property</span>
                                </div>
                                <button
                                    type="button"
                                    @click="toggleAvailabilityAlert"
                                    :disabled="alertProcessing"
                                    :aria-pressed="notifyOnAvailability"
                                    :class="notifyOnAvailability ? 'bg-blue-600 text-white' : 'bg-slate-200 text-slate-700'"
                                    class="px-3 py-1 rounded-lg text-[11px] font-bold transition disabled:opacity-50"
                                >
                                    {{ alertProcessing ? 'Updating...' : (notifyOnAvailability ? 'Subscribed' : 'Off') }}
                                </button>
                            </div>

                            <p class="text-sm text-slate-700 leading-relaxed whitespace-pre-line">
                                {{ property.description }}
                            </p>

                            <!-- Financial Valuation Strip -->
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 bg-slate-50 p-5 rounded-2xl border border-slate-100 text-center">
                                <div>
                                    <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block mb-1">Total Valuation</span>
                                    <span class="text-sm sm:text-base font-extrabold text-slate-900 font-mono">{{ formatCurrency(property.price_total) }}</span>
                                </div>
                                <div v-if="property.price_per_unit">
                                    <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block mb-1">Unit Price</span>
                                    <span class="text-sm sm:text-base font-extrabold text-blue-600 font-mono">{{ formatCurrency(property.price_per_unit) }}</span>
                                </div>
                                <div v-if="property.expected_roi_percent">
                                    <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block mb-1">Projected ROI</span>
                                    <span class="text-sm sm:text-base font-extrabold text-emerald-700 font-mono">{{ property.expected_roi_percent }}% p.a.</span>
                                </div>
                                <div v-else-if="property.available_units !== null">
                                    <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block mb-1">Available Units</span>
                                    <span class="text-sm sm:text-base font-extrabold text-slate-900 font-mono">{{ property.available_units }} / {{ property.total_units }}</span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block mb-1">Tenure Horizon</span>
                                    <span class="text-sm sm:text-base font-extrabold text-slate-900 font-mono">{{ property.projected_tenure_months || 36 }} Months</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Interactive Estate Plot Map (when property has physical plots) -->
                    <FinCard
                        v-if="plots && plots.length > 0"
                        title="Visual Estate Plot Layout"
                        subtitle="Inspect available numbered parcels, plot dimensions, and reserve an available plot."
                    >
                        <FlashBanner :include-flash="false" :error-keys="['plot']" class="mb-4" />
                        <EstatePlotMap
                            :plots="plots"
                            mode="public"
                            :can-reserve="canReservePlots"
                            :reserving-uuid="reservingUuid"
                            @reserve="reservePlot"
                        />
                    </FinCard>

                    <!-- Specifications & Legal Due Diligence Matrix -->
                    <FinCard title="Legal Clearance & Asset Specifications" subtitle="Audited title instruments and land registry clearance records.">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                            <div class="p-4 rounded-xl bg-slate-50 border border-slate-100 space-y-1">
                                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Legal Clearance Status</span>
                                <div class="pt-1">
                                    <StatusBadge :status="property.legal_clearance_status" size="sm" pulse />
                                </div>
                            </div>

                            <div class="p-4 rounded-xl bg-slate-50 border border-slate-100 space-y-1">
                                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Title Instrument Type</span>
                                <p class="text-xs font-bold text-slate-800">
                                    {{ property.title_document_type || 'Direct Deed of Assignment / SPV Equity' }}
                                </p>
                            </div>

                            <div class="p-4 rounded-xl bg-slate-50 border border-slate-100 space-y-1">
                                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Title Registration Number</span>
                                <p class="text-xs font-bold font-mono text-slate-800">
                                    {{ property.title_registration_number || 'Pending Registry Endorsement' }}
                                </p>
                            </div>

                            <div class="p-4 rounded-xl bg-slate-50 border border-slate-100 space-y-1">
                                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Issuing Land Registry</span>
                                <p class="text-xs font-bold text-slate-800">
                                    {{ property.issuing_land_registry || 'Lagos State Lands Bureau' }}
                                </p>
                            </div>
                        </div>

                        <!-- Regulatory Framework Notes if present -->
                        <div v-if="property.regulatory_framework_notes" class="mt-4 p-4 rounded-xl bg-blue-50/60 border border-blue-100 text-xs text-blue-900 leading-relaxed">
                            <span class="font-bold block mb-1">Legal Counsel Sign-off Notes:</span>
                            {{ property.regulatory_framework_notes }}
                        </div>
                    </FinCard>

                    <!-- Enquiry Form -->
                    <FinCard title="Inquire About This Investment" subtitle="Have questions regarding title deeds, legal holding structure, or payout schedules?">
                        <form @submit.prevent="submitEnquiry" class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                            <div>
                                <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">First Name *</label>
                                <input v-model="enquiryForm.first_name" type="text" required class="w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500 py-2.5 px-3" />
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Last Name *</label>
                                <input v-model="enquiryForm.last_name" type="text" required class="w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500 py-2.5 px-3" />
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Email Address *</label>
                                <input v-model="enquiryForm.email" type="email" required class="w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500 py-2.5 px-3" />
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Phone Number (Optional)</label>
                                <input v-model="enquiryForm.phone" type="text" class="w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500 py-2.5 px-3" />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Inquiry Details *</label>
                                <textarea v-model="enquiryForm.message" rows="3" required class="w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500 py-2 px-3"></textarea>
                            </div>
                            <div v-if="Object.keys(enquiryForm.errors).length > 0" class="sm:col-span-2 p-3 bg-rose-50 text-rose-700 text-xs rounded-xl border border-rose-200">
                                <ul class="list-disc pl-4 space-y-0.5">
                                    <li v-for="(err, key) in enquiryForm.errors" :key="key">{{ err }}</li>
                                </ul>
                            </div>

                            <div class="sm:col-span-2 pt-2">
                                <button
                                    type="submit"
                                    :disabled="enquiryForm.processing"
                                    class="w-full py-3 bg-slate-900 hover:bg-blue-600 text-white text-xs font-bold rounded-xl transition shadow-sm disabled:opacity-50"
                                >
                                    {{ enquiryForm.processing ? 'Submitting...' : 'Send Inquiry to Legal & Investment Team' }}
                                </button>
                            </div>
                        </form>
                    </FinCard>
                </div>

                <!-- Right Column: Sticky Investment Order Entry & Site Inspection -->
                <div class="space-y-6">
                    <!-- Investment Allocation Widget -->
                    <div class="bg-white p-6 sm:p-7 rounded-3xl shadow-sm border border-slate-200/80 sticky top-24 space-y-6">
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-widest text-blue-600 block mb-1">Capital Investment</span>
                            <h3 class="text-xl font-extrabold text-slate-900 tracking-tight">Invest in Asset</h3>
                        </div>

                        <!-- RULE 6 ENFORCEMENT: Check legal clearance eligibility -->
                        <div v-if="isClearedForSale" class="space-y-5">
                            <div class="space-y-3 text-xs divide-y divide-slate-100">
                                <div class="flex justify-between py-1.5">
                                    <span class="text-slate-500">Investment Model</span>
                                    <span class="font-bold text-slate-900 capitalize">{{ property.investment_model }}</span>
                                </div>
                                <div class="flex justify-between py-1.5">
                                    <span class="text-slate-500">Unit Price</span>
                                    <span class="font-bold font-mono text-slate-900">{{ formatCurrency(unitPrice) }}</span>
                                </div>
                                <div class="flex justify-between py-1.5">
                                    <span class="text-slate-500">Available Allocation</span>
                                    <span class="font-bold font-mono text-slate-900">{{ property.available_units }} Units</span>
                                </div>
                            </div>

                            <!-- Unit Incrementer -->
                            <div class="space-y-2">
                                <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider">Number of Fractional Units</label>
                                <div class="flex items-center gap-3">
                                    <button
                                        type="button"
                                        @click="decrementUnits"
                                        :disabled="unitsToBuy <= 1"
                                        class="h-10 w-10 rounded-xl bg-slate-100 hover:bg-slate-200 disabled:opacity-40 text-slate-700 font-extrabold text-base flex items-center justify-center transition"
                                    >
                                        -
                                    </button>
                                    <input
                                        v-model.number="unitsToBuy"
                                        type="number"
                                        min="1"
                                        :max="property.available_units || 1000"
                                        class="flex-1 text-center font-mono font-extrabold text-base rounded-xl border-slate-200 py-2 focus:border-blue-500 focus:ring-blue-500"
                                    />
                                    <button
                                        type="button"
                                        @click="incrementUnits"
                                        :disabled="unitsToBuy >= (property.available_units || 1000)"
                                        class="h-10 w-10 rounded-xl bg-slate-100 hover:bg-slate-200 disabled:opacity-40 text-slate-700 font-extrabold text-base flex items-center justify-center transition"
                                    >
                                        +
                                    </button>
                                </div>
                            </div>

                            <!-- Commitment Calculation Banner -->
                            <div class="p-4 rounded-2xl bg-blue-50/80 border border-blue-100 space-y-1">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-blue-700">Total Commitment</span>
                                <div class="text-2xl font-black font-mono text-blue-900">
                                    {{ formatCurrency(totalCommitment) }}
                                </div>
                                <span class="text-[10px] text-blue-600 block">
                                    Allocation is secured upon payment confirmation &amp; title execution.
                                </span>
                            </div>

                            <!-- Optional Instalment Plan Selection -->
                            <div v-if="property.supports_instalments" class="space-y-3 p-4 rounded-2xl bg-slate-50 border border-slate-200/80">
                                <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider">Payment Structure</label>
                                <div class="grid grid-cols-2 gap-2 text-xs">
                                    <button
                                        type="button"
                                        @click="investForm.payment_plan = 'outright'"
                                        :class="[
                                            investForm.payment_plan === 'outright'
                                                ? 'bg-blue-600 text-white border-blue-600'
                                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100',
                                            'py-2 px-3 rounded-xl border font-bold transition'
                                        ]"
                                    >
                                        Outright
                                    </button>
                                    <button
                                        type="button"
                                        @click="investForm.payment_plan = 'instalments'"
                                        :class="[
                                            investForm.payment_plan === 'instalments'
                                                ? 'bg-blue-600 text-white border-blue-600'
                                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100',
                                            'py-2 px-3 rounded-xl border font-bold transition'
                                        ]"
                                    >
                                        Instalments
                                    </button>
                                </div>
                                <div v-if="investForm.payment_plan === 'instalments'" class="space-y-1.5">
                                    <label class="block text-[11px] font-semibold text-slate-600">Monthly Schedule Duration</label>
                                    <select
                                        v-model.number="investForm.instalment_count"
                                        class="w-full rounded-xl border-slate-200 text-xs font-semibold focus:border-blue-500 focus:ring-blue-500"
                                    >
                                        <option :value="3">3 Monthly Instalments (~{{ formatCurrency(totalCommitment / 3) }}/mo)</option>
                                        <option :value="6">6 Monthly Instalments (~{{ formatCurrency(totalCommitment / 6) }}/mo)</option>
                                        <option :value="12">12 Monthly Instalments (~{{ formatCurrency(totalCommitment / 12) }}/mo)</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Action Button -->
                            <div v-if="investForm.errors.investment || investForm.errors.units_count" class="p-3 bg-rose-50 text-rose-700 text-xs rounded-xl border border-rose-200">
                                {{ investForm.errors.investment || investForm.errors.units_count }}
                            </div>

                            <div v-if="$page.props.auth?.user">
                                <button
                                    type="button"
                                    @click="submitInvestment"
                                    :disabled="investForm.processing"
                                    class="w-full py-3.5 bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold rounded-xl transition-all shadow-md shadow-blue-600/30 disabled:opacity-50"
                                >
                                    {{ investForm.processing ? 'Processing...' : 'Proceed to Secure Checkout &rarr;' }}
                                </button>
                            </div>
                            <div v-else class="text-center space-y-2">
                                <Link
                                    :href="route('login')"
                                    class="w-full block py-3.5 bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold rounded-xl transition-all shadow-md shadow-blue-600/30"
                                >
                                    Sign In to Invest
                                </Link>
                                <p class="text-[11px] text-slate-400">
                                    Registration and compliance clearance required.
                                </p>
                            </div>
                        </div>

                        <!-- RULE 6 INACTIVE STATE: Property under legal hold / due diligence -->
                        <div v-else class="space-y-4">
                            <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200/80 space-y-2 text-xs text-amber-900">
                                <div class="flex items-center gap-2 font-bold text-amber-800">
                                    <span>⚠️</span>
                                    <span>Asset Under Legal Review</span>
                                </div>
                                <p class="leading-relaxed">
                                    This property is currently undergoing root of title due diligence and land registry validation. In accordance with platform governance, public investment checkout is closed until full legal sign-off is granted.
                                </p>
                            </div>

                            <button
                                type="button"
                                disabled
                                class="w-full py-3.5 bg-slate-200 text-slate-400 text-xs font-bold rounded-xl cursor-not-allowed select-none"
                            >
                                Orders Inactive — Due Diligence Pending
                            </button>
                        </div>
                    </div>

                    <!-- Physical Site Inspection Widget -->
                    <div class="bg-white p-6 sm:p-7 rounded-3xl shadow-sm border border-slate-200/80 space-y-4">
                        <div class="flex items-center gap-2.5">
                            <span class="text-2xl">🗓️</span>
                            <div>
                                <h4 class="font-extrabold text-sm text-slate-900">Schedule Site Inspection</h4>
                                <p class="text-xs text-slate-500">Visit the physical premises in person</p>
                            </div>
                        </div>
                        <p class="text-xs text-slate-600 leading-relaxed">
                            Tour this property in person with a certified PropertyPro guide before finalizing your investment commitment.
                        </p>

                        <div v-if="$page.props.auth?.user">
                            <button
                                type="button"
                                @click="showInspectionModal = true"
                                class="w-full py-3 px-4 bg-white border border-blue-600 text-blue-600 hover:bg-blue-50 text-xs font-bold rounded-xl transition flex items-center justify-center gap-2 shadow-sm"
                            >
                                Schedule In-Person Visit
                            </button>
                        </div>
                        <div v-else>
                            <Link
                                :href="route('login')"
                                class="block text-center w-full py-3 px-4 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl transition"
                            >
                                Sign In to Book a Visit
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </main>

        <!-- Site Inspection Booking Modal -->
        <StepperModal
            :show="showInspectionModal"
            title="Book Physical Site Inspection"
            :subtitle="`${property.title} • ${property.location_city}`"
            max-width="lg"
            @close="showInspectionModal = false"
        >
            <div v-if="inspectionForm.errors.inspection" class="p-3 bg-rose-50 text-rose-700 text-xs rounded-xl border border-rose-200">
                {{ inspectionForm.errors.inspection }}
            </div>

            <form @submit.prevent="submitInspection" class="space-y-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Inspection Date *</label>
                    <input
                        v-model="inspectionForm.inspection_date"
                        type="date"
                        required
                        :min="new Date().toISOString().split('T')[0]"
                        class="w-full text-xs border-slate-200 rounded-xl py-2 px-3 font-mono focus:border-blue-500 focus:ring-blue-500"
                    />
                </div>

                <div>
                    <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Preferred Time Window *</label>
                    <select
                        v-model="inspectionForm.time_slot"
                        required
                        class="w-full text-xs border-slate-200 rounded-xl py-2 px-3 focus:border-blue-500 focus:ring-blue-500"
                    >
                        <option value="10:00 AM - 12:00 PM">Morning: 10:00 AM - 12:00 PM</option>
                        <option value="12:00 PM - 02:00 PM">Midday: 12:00 PM - 02:00 PM</option>
                        <option value="02:00 PM - 04:00 PM">Afternoon: 02:00 PM - 04:00 PM</option>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Number of Attendees *</label>
                    <input
                        v-model.number="inspectionForm.attendees_count"
                        type="number"
                        min="1"
                        max="10"
                        required
                        class="w-full text-xs border-slate-200 rounded-xl py-2 px-3 font-mono focus:border-blue-500 focus:ring-blue-500"
                    />
                </div>

                <div>
                    <label class="block font-bold text-slate-700 uppercase tracking-wider text-[10px] mb-1">Special Requests / Notes</label>
                    <textarea
                        v-model="inspectionForm.notes"
                        rows="2"
                        placeholder="Need directions, transport pickup, or technical survey questions..."
                        class="w-full text-xs border-slate-200 rounded-xl py-2 px-3 focus:border-blue-500 focus:ring-blue-500"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
                    <button
                        type="button"
                        @click="showInspectionModal = false"
                        class="px-4 py-2.5 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="inspectionForm.processing"
                        class="px-5 py-2.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-sm transition disabled:opacity-50"
                    >
                        {{ inspectionForm.processing ? 'Booking...' : 'Confirm Inspection Request' }}
                    </button>
                </div>
            </form>
        </StepperModal>

        <!-- Persistent Comparison Tray -->
        <ComparisonTray />

        <!-- Institutional Footer -->
        <footer class="bg-slate-950 text-slate-400 py-12 border-t border-slate-800 text-xs mt-16">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4">
                <p>&copy; {{ new Date().getFullYear() }} PropertyPro Technology Limited. All rights reserved.</p>
                <p class="text-slate-500">Secured Real Estate Investment Infrastructure</p>
            </div>
        </footer>
    </div>
</template>
