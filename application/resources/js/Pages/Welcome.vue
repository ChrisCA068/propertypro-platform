<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import PlatformFooter from '@/Components/PlatformFooter.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { formatNgn } from '@/Utils/formatters';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowRight, Building2, CheckCircle2, HeartHandshake, Mail, MapPin, Phone, Search, ShieldCheck, Sparkles, TrendingUp, Users } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps({
    canLogin: Boolean,
    canRegister: Boolean,
    featuredProperties: {
        type: Array,
        default: () => [],
    },
    recentProperties: {
        type: Array,
        default: () => [],
    },
    featuredEstates: {
        type: Array,
        default: () => [],
    },
    platformStats: {
        type: Object,
        default: () => ({}),
    },
});

const searchKeyword = ref('');
const searchState = ref('');
const searchCategory = ref('');

const runMarketplaceSearch = () => {
    router.get(route('properties.index'), {
        keyword: searchKeyword.value || undefined,
        state: searchState.value || undefined,
        property_type: searchCategory.value || undefined,
    });
};

const activeFaq = ref(null);
const toggleFaq = (index) => {
    activeFaq.value = activeFaq.value === index ? null : index;
};

const testimonials = [
    {
        name: 'Tunde Adeyemi',
        role: 'Property Investor, Ikoyi',
        quote: 'Having verified C of O records, milestone escrow tracking, and automated NGN rental payouts in one dashboard changed how I invest in Lagos real estate.',
    },
    {
        name: 'Ngozi Chukwuemeka',
        role: 'Approved Partner Agent, Abuja',
        quote: 'My clients inspect estates, reserve numbered plots in seconds, and I can trace every referral attribution and commission payout transparently.',
    },
    {
        name: 'Ibrahim Musa',
        role: 'Portfolio Buyer, Victoria Island',
        quote: 'Comparing land size, title clearance status, and projected returns across multiple developments saved our family weeks of manual due diligence.',
    },
];

const faqs = [
    {
        q: 'How does legal fractional ownership work on PropertyPro?',
        a: 'Every fractional acquisition is legally documented through an approved holding structure (such as a Direct Deed of Fractional Assignment or SPV shareholding certificate recorded in the ownership register), granting clear rights to rental dividends and capital proceeds.',
    },
    {
        q: 'How and when are rental yields distributed?',
        a: 'Rental yields collected from tenants are calculated into Net Operating Income minus operating and management fees. Statutory withholding tax is documented on itemized vouchers, and net NGN dividends are credited to your platform wallet.',
    },
    {
        q: 'How do estate plot reservations work?',
        a: 'Verified investors can select available numbered plots directly on an estate plot layout to place a temporary 24-hour reservation lock while completing payment and administrative allocation approval.',
    },
    {
        q: 'Can I partner with PropertyPro as a Real Estate Agent?',
        a: 'Yes. Registered agents complete onboarding and KYC review to receive a verified partner profile, unique referral attribution links, and tiered commissions on referred investor acquisitions.',
    },
];
</script>

<template>
    <Head title="PropertyPro — Nigerian Real Estate Marketplace & Fractional Investment" />

    <div class="min-h-screen bg-slate-50 text-slate-900 font-sans antialiased selection:bg-blue-600 selection:text-white">
        <!-- Sticky Institutional Navigation -->
        <header class="sticky top-0 z-40 bg-slate-900/95 backdrop-blur-md border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between gap-4">
                <Link :href="route('welcome')" class="flex items-center gap-3 shrink-0">
                    <ApplicationLogo text-color="text-white" />
                </Link>

                <nav class="hidden md:flex items-center space-x-7 text-xs font-semibold text-slate-300">
                    <Link :href="route('properties.index')" class="hover:text-white transition-colors">Marketplace</Link>
                    <a href="#featured-estates" class="hover:text-white transition-colors">Estates</a>
                    <a href="#how-it-works" class="hover:text-white transition-colors">How It Works</a>
                    <a href="#become-agent" class="hover:text-white transition-colors">For Agents</a>
                    <a href="#faq" class="hover:text-white transition-colors">FAQ</a>
                    <a href="#contact" class="hover:text-white transition-colors">Contact</a>
                </nav>

                <div class="flex items-center gap-2.5">
                    <Link
                        v-if="$page.props.auth?.user"
                        :href="route('dashboard')"
                        class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition shadow-md shadow-blue-600/30"
                    >
                        Dashboard &rarr;
                    </Link>

                    <template v-else>
                        <Link :href="route('login')" class="px-3.5 py-2 rounded-xl text-slate-300 hover:text-white text-xs font-bold transition">
                            Sign In
                        </Link>
                        <Link :href="route('register')" class="px-4 sm:px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition shadow-md shadow-blue-600/30">
                            Open Account
                        </Link>
                    </template>
                </div>
            </div>
        </header>

        <!-- Hero + Integrated Marketplace Search -->
        <section class="relative bg-gradient-to-b from-slate-900 via-[#0B192C] to-slate-950 text-white pt-14 pb-20 lg:pt-20 lg:pb-28 overflow-hidden border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10 space-y-10">
                <div class="max-w-3xl space-y-5">
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-blue-500/10 border border-blue-500/30 text-blue-300 text-xs font-bold uppercase tracking-wider">
                        <Sparkles class="h-3.5 w-3.5 text-blue-400" />
                        Verified Nigerian Real Estate &amp; Investment
                    </div>

                    <h1 class="text-3xl sm:text-5xl lg:text-6xl font-extrabold tracking-tight leading-tight">
                        Discover Estates, Prime Plots &amp; Fractional Investments.
                    </h1>

                    <p class="text-sm sm:text-lg text-slate-300 leading-relaxed max-w-2xl">
                        Explore verified residential and commercial developments across Nigeria, inspect visual estate plot layouts, and invest transparently in Naira with audited title governance.
                    </p>
                </div>

                <!-- Searchable Marketplace Bar -->
                <form
                    @submit.prevent="runMarketplaceSearch"
                    class="bg-white text-slate-900 rounded-2xl sm:rounded-3xl p-3 sm:p-4 shadow-2xl border border-slate-200 grid grid-cols-1 md:grid-cols-4 gap-3 items-end"
                >
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Keyword / Estate</label>
                        <div class="relative">
                            <Search class="h-4 w-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" />
                            <input
                                v-model="searchKeyword"
                                type="text"
                                placeholder="e.g. Lekki, Maitama, C of O..."
                                class="w-full text-xs rounded-xl border-slate-200 pl-9 py-2.5 focus:border-blue-500 focus:ring-blue-500"
                            />
                        </div>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">State / Location</label>
                        <input
                            v-model="searchState"
                            type="text"
                            placeholder="e.g. Lagos, FCT Abuja, Rivers"
                            class="w-full text-xs rounded-xl border-slate-200 py-2.5 px-3 focus:border-blue-500 focus:ring-blue-500"
                        />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Property Category</label>
                        <select v-model="searchCategory" class="w-full text-xs rounded-xl border-slate-200 py-2.5 px-3 focus:border-blue-500 focus:ring-blue-500">
                            <option value="">All Categories</option>
                            <option value="residential_land">Residential Land</option>
                            <option value="commercial_land">Commercial Land</option>
                            <option value="residential_house">Residential House</option>
                            <option value="commercial_building">Commercial Building</option>
                            <option value="apartment">Apartment</option>
                            <option value="off_plan">Off-Plan Development</option>
                            <option value="rental_investment">Rental Investment</option>
                            <option value="fractional_opportunity">Fractional Opportunity</option>
                        </select>
                    </div>
                    <button
                        type="submit"
                        class="w-full py-3 px-5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold flex items-center justify-center gap-2 transition shadow-md"
                    >
                        <Search class="h-4 w-4" />
                        Search Marketplace
                    </button>
                </form>

                <!-- Quick Hero Actions -->
                <div class="flex flex-wrap items-center gap-4 text-xs font-bold">
                    <Link :href="route('properties.index')" class="inline-flex items-center gap-1.5 text-blue-300 hover:text-white transition">
                        Browse Full Catalog <ArrowRight class="h-4 w-4" />
                    </Link>
                    <span class="text-slate-600">|</span>
                    <Link :href="route('register')" class="inline-flex items-center gap-1.5 text-emerald-300 hover:text-white transition">
                        Investor Onboarding <ArrowRight class="h-4 w-4" />
                    </Link>
                    <span class="text-slate-600">|</span>
                    <Link :href="route('register.agent')" class="inline-flex items-center gap-1.5 text-amber-300 hover:text-white transition">
                        Join as Partner Agent <ArrowRight class="h-4 w-4" />
                    </Link>
                </div>
            </div>
        </section>

        <!-- Platform Metrics Strip -->
        <section class="bg-white border-b border-slate-200/80 py-8 shadow-sm">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-2 md:grid-cols-4 gap-6 text-center">
                <div class="space-y-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Active Portfolio Valuation</span>
                    <div class="text-xl sm:text-3xl font-black text-slate-900 font-mono">{{ formatNgn(platformStats?.totalAum || 0, 0) }}</div>
                </div>
                <div class="space-y-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Active Cleared Properties</span>
                    <div class="text-xl sm:text-3xl font-black text-slate-900 font-mono">{{ platformStats?.totalProperties ?? 0 }} Assets</div>
                </div>
                <div class="space-y-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Registered Investors</span>
                    <div class="text-xl sm:text-3xl font-black text-slate-900 font-mono">{{ platformStats?.totalInvestors ?? 0 }}</div>
                </div>
                <div class="space-y-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Rental Yields Disbursed</span>
                    <div class="text-xl sm:text-3xl font-black text-emerald-600 font-mono">{{ formatNgn(platformStats?.totalDividendsDisbursed || 0, 0) }}</div>
                </div>
            </div>
        </section>

        <!-- Featured Estates -->
        <section v-if="featuredEstates.length > 0" id="featured-estates" class="py-16 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                <div>
                    <span class="text-xs font-bold uppercase tracking-widest text-blue-600">Master-Planned Developments</span>
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1">Featured Estates</h2>
                </div>
                <Link :href="route('properties.index')" class="text-xs font-bold text-blue-600 hover:underline">Explore All Estates &rarr;</Link>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                <div v-for="estate in featuredEstates" :key="estate.id" class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-sm hover:shadow-lg transition flex flex-col justify-between space-y-4">
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 font-mono font-bold text-[10px]">{{ estate.code }}</span>
                            <Building2 class="h-4 w-4 text-blue-600" />
                        </div>
                        <h3 class="font-extrabold text-base text-slate-900">{{ estate.name }}</h3>
                        <p class="text-xs text-slate-500 flex items-center gap-1">
                            <MapPin class="h-3.5 w-3.5 text-slate-400" /> {{ estate.city }}, {{ estate.state }}
                        </p>
                        <p class="text-xs text-slate-600 line-clamp-2">{{ estate.description || 'Serviced gated development with verified title documentation.' }}</p>
                    </div>
                    <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-slate-500 font-semibold">{{ estate.phases_count }} Phases &bull; {{ estate.properties_count }} Listings</span>
                        <Link :href="route('properties.index', { estate_id: estate.id })" class="font-bold text-blue-600 hover:underline">View &rarr;</Link>
                    </div>
                </div>
            </div>
        </section>

        <!-- Featured Investment Opportunities -->
        <section class="py-16 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                <div>
                    <span class="text-xs font-bold uppercase tracking-widest text-blue-600">Pre-Cleared Institutional Assets</span>
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1">Featured Investment Opportunities</h2>
                </div>
                <Link :href="route('properties.index')" class="inline-flex items-center gap-1.5 text-xs font-bold text-blue-600 hover:text-blue-500">
                    View Full Catalog &rarr;
                </Link>
            </div>

            <div v-if="featuredProperties.length > 0" class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <div
                    v-for="prop in featuredProperties"
                    :key="prop.id"
                    class="bg-white rounded-3xl border border-slate-200/80 overflow-hidden shadow-sm hover:shadow-xl transition flex flex-col justify-between group"
                >
                    <div>
                        <div class="h-52 bg-slate-100 relative overflow-hidden">
                            <img
                                v-if="prop.media?.[0]?.external_url || prop.media?.[0]?.file_path"
                                :src="prop.media[0].external_url || `/storage/${prop.media[0].file_path}`"
                                :alt="prop.title"
                                class="h-full w-full object-cover group-hover:scale-105 transition-transform duration-500"
                            />
                            <div v-else class="h-full w-full flex items-center justify-center text-slate-400">
                                <Building2 class="h-10 w-10" />
                            </div>
                            <div class="absolute top-3 left-3">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-white/95 text-slate-800 uppercase">
                                    {{ String(prop.property_type || '').replace(/_/g, ' ') }}
                                </span>
                            </div>
                            <div class="absolute top-3 right-3">
                                <StatusBadge :status="prop.legal_clearance_status" size="sm" pulse />
                            </div>
                        </div>

                        <div class="p-6 space-y-3">
                            <h3 class="text-base font-extrabold text-slate-900 line-clamp-1 group-hover:text-blue-600">{{ prop.title }}</h3>
                            <p class="text-xs text-slate-500 flex items-center gap-1">
                                <MapPin class="h-3.5 w-3.5" /> {{ prop.location_city }}, {{ prop.location_state }}
                            </p>
                            <p class="text-xs text-slate-600 line-clamp-2">{{ prop.description }}</p>

                            <div class="pt-3 border-t border-slate-100 grid grid-cols-2 gap-4 text-xs">
                                <div>
                                    <span class="text-[10px] text-slate-400 block uppercase font-bold">Total Valuation</span>
                                    <span class="font-extrabold text-slate-900 font-mono">{{ formatNgn(prop.price_total, 0) }}</span>
                                </div>
                                <div class="text-right">
                                    <span class="text-[10px] text-slate-400 block uppercase font-bold">Minimum Entry</span>
                                    <span class="font-extrabold text-blue-600 font-mono">{{ formatNgn(prop.price_per_unit || prop.min_investment_amount, 0) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-6 pt-0">
                        <Link :href="route('properties.show', prop.slug)" class="w-full block py-3 rounded-xl bg-slate-900 hover:bg-blue-600 text-white text-xs font-bold text-center transition">
                            View Property &amp; Plots &rarr;
                        </Link>
                    </div>
                </div>
            </div>

            <div v-else class="text-center py-14 bg-white rounded-3xl border border-slate-200/80 p-8 space-y-3">
                <h3 class="font-bold text-base text-slate-800">Featured Cleared Properties Updating</h3>
                <p class="text-xs text-slate-500 max-w-md mx-auto">Browse all active listings across Nigeria in the PropertyPro marketplace.</p>
                <Link :href="route('properties.index')" class="inline-block px-5 py-2.5 bg-blue-600 text-white text-xs font-bold rounded-xl">
                    Browse Full Catalog
                </Link>
            </div>
        </section>

        <!-- Recently Added Properties -->
        <section v-if="recentProperties.length > 0" class="py-14 bg-white border-y border-slate-200/80">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <div class="flex items-end justify-between">
                    <div>
                        <span class="text-xs font-bold uppercase tracking-widest text-blue-600">Latest Releases</span>
                        <h2 class="text-2xl font-extrabold text-slate-900 mt-1">Recently Added Properties</h2>
                    </div>
                    <Link :href="route('properties.index', { sort: 'newest' })" class="text-xs font-bold text-blue-600 hover:underline">See Newest &rarr;</Link>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    <Link
                        v-for="item in recentProperties.slice(0, 3)"
                        :key="`recent-${item.id}`"
                        :href="route('properties.show', item.slug)"
                        class="p-5 rounded-2xl bg-slate-50 border border-slate-200/80 hover:border-blue-400 transition flex flex-col justify-between space-y-3"
                    >
                        <div>
                            <div class="flex items-center justify-between text-[10px] font-bold uppercase text-slate-500">
                                <span>{{ item.location_city }}, {{ item.location_state }}</span>
                                <span v-if="item.expected_roi_percent" class="text-emerald-700 font-mono">Est. {{ item.expected_roi_percent }}% ROI</span>
                            </div>
                            <h3 class="font-extrabold text-sm text-slate-900 mt-1">{{ item.title }}</h3>
                        </div>
                        <div class="flex items-center justify-between text-xs pt-2 border-t border-slate-200/70">
                            <span class="font-mono font-bold text-blue-600">{{ formatNgn(item.price_per_unit || item.min_investment_amount, 0) }}</span>
                            <span class="text-slate-600 font-semibold">Inspect &rarr;</span>
                        </div>
                    </Link>
                </div>
            </div>
        </section>

        <!-- How PropertyPro Works & Benefits -->
        <section id="how-it-works" class="py-20 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">
            <div class="text-center max-w-2xl mx-auto space-y-2">
                <span class="text-xs font-bold uppercase tracking-widest text-blue-600">Why PropertyPro</span>
                <h2 class="text-3xl font-extrabold text-slate-900">Built for Security, Transparency &amp; Returns</h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <div class="bg-white p-7 rounded-3xl border border-slate-200/80 shadow-sm space-y-3">
                    <div class="h-11 w-11 rounded-2xl bg-blue-600 text-white flex items-center justify-center">
                        <ShieldCheck class="h-5 w-5" />
                    </div>
                    <h3 class="font-extrabold text-base text-slate-900">Title &amp; Survey Verification</h3>
                    <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">Root of title checks across C of O, Governor's Consent, Gazette, and Registered Survey records before fractional clearance.</p>
                </div>
                <div class="bg-white p-7 rounded-3xl border border-slate-200/80 shadow-sm space-y-3">
                    <div class="h-11 w-11 rounded-2xl bg-blue-600 text-white flex items-center justify-center">
                        <TrendingUp class="h-5 w-5" />
                    </div>
                    <h3 class="font-extrabold text-base text-slate-900">Plot &amp; Fractional Flexibility</h3>
                    <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">Reserve individual numbered estate plots via visual layouts or co-own high-yield commercial buildings in Naira.</p>
                </div>
                <div class="bg-white p-7 rounded-3xl border border-slate-200/80 shadow-sm space-y-3">
                    <div class="h-11 w-11 rounded-2xl bg-blue-600 text-white flex items-center justify-center">
                        <CheckCircle2 class="h-5 w-5" />
                    </div>
                    <h3 class="font-extrabold text-base text-slate-900">Double-Entry NGN Accounting</h3>
                    <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">Immutable ledger journals, allocation logs, and itemized dividend settlements guarantee audit-grade financial integrity.</p>
                </div>
            </div>
        </section>

        <!-- Dual CTA: Investor + Become an Agent -->
        <section id="become-agent" class="py-12 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="rounded-3xl bg-slate-900 text-white p-8 sm:p-10 space-y-5 border border-slate-800 shadow-lg">
                    <span class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-blue-400">
                        <Users class="h-4 w-4" /> For Property Investors
                    </span>
                    <h3 class="text-2xl font-extrabold">Start Building Your Nigerian Real Estate Portfolio</h3>
                    <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                        Complete digital KYC verification, reserve numbered estate plots, monitor rental distributions, and access legal deeds from your Wealth Portal.
                    </p>
                    <Link :href="route('register')" class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition">
                        Start Investor Onboarding <ArrowRight class="h-4 w-4" />
                    </Link>
                </div>

                <div class="rounded-3xl bg-gradient-to-br from-blue-600 to-indigo-800 text-white p-8 sm:p-10 space-y-5 shadow-lg">
                    <span class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-blue-100">
                        <HeartHandshake class="h-4 w-4" /> Partner &amp; Affiliate Program
                    </span>
                    <h3 class="text-2xl font-extrabold">Become a Verified PropertyPro Agent</h3>
                    <p class="text-xs sm:text-sm text-blue-100 leading-relaxed">
                        Receive personalized referral links, earn multi-tier commissions on verified property sales, and track conversions in real time.
                    </p>
                    <Link :href="route('register.agent')" class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-white text-slate-900 hover:bg-slate-100 text-xs font-bold transition">
                        Register as Partner Agent <ArrowRight class="h-4 w-4" />
                    </Link>
                </div>
            </div>
        </section>

        <!-- Testimonials -->
        <section class="py-16 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
            <div class="text-center">
                <span class="text-xs font-bold uppercase tracking-widest text-blue-600">Community Trust</span>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1">What Investors &amp; Partners Say</h2>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div v-for="(item, idx) in testimonials" :key="idx" class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-sm space-y-4">
                    <p class="text-xs sm:text-sm text-slate-600 leading-relaxed italic">&ldquo;{{ item.quote }}&rdquo;</p>
                    <div class="pt-3 border-t border-slate-100">
                        <div class="font-bold text-slate-900 text-sm">{{ item.name }}</div>
                        <div class="text-[11px] text-blue-600 font-semibold">{{ item.role }}</div>
                    </div>
                </div>
            </div>
        </section>

        <!-- FAQ Section -->
        <section id="faq" class="py-16 bg-slate-100/70 border-y border-slate-200/80">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <div class="text-center space-y-2">
                    <span class="text-xs font-bold uppercase tracking-widest text-blue-600">Clarity First</span>
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900">Frequently Asked Questions</h2>
                </div>
                <div class="space-y-3">
                    <div v-for="(faq, i) in faqs" :key="i" class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden shadow-sm">
                        <button type="button" class="w-full p-5 text-left flex items-center justify-between font-bold text-sm text-slate-900 hover:text-blue-600" @click="toggleFaq(i)">
                            <span>{{ faq.q }}</span>
                            <span class="text-lg text-slate-400">{{ activeFaq === i ? '−' : '+' }}</span>
                        </button>
                        <div v-show="activeFaq === i" class="px-5 pb-5 text-xs sm:text-sm text-slate-600 leading-relaxed border-t border-slate-100 pt-3">
                            {{ faq.a }}
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Contact & Support -->
        <section id="contact" class="py-16 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white rounded-3xl border border-slate-200/80 p-8 sm:p-10 shadow-sm grid grid-cols-1 md:grid-cols-3 gap-6 items-center">
                <div class="md:col-span-2 space-y-2">
                    <span class="text-xs font-bold uppercase tracking-widest text-blue-600">Contact &amp; Advisory Desk</span>
                    <h3 class="text-2xl font-extrabold text-slate-900">Speak With Our Real Estate Investment Team</h3>
                    <p class="text-xs sm:text-sm text-slate-600">Need help reviewing survey references, booking physical estate inspections, or registering corporate investments?</p>
                </div>
                <div class="space-y-3 text-xs font-semibold text-slate-700">
                    <div class="flex items-center gap-2.5">
                        <Mail class="h-4 w-4 text-blue-600" />
                        <span>support@propertypro.ng</span>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <Phone class="h-4 w-4 text-blue-600" />
                        <span>+234 800 PROPERTY (Lagos &amp; Abuja)</span>
                    </div>
                    <Link :href="route('properties.index')" class="inline-block mt-2 px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-blue-600 text-white font-bold transition">
                        Explore Properties &rarr;
                    </Link>
                </div>
            </div>
        </section>

        <!-- Footer -->
        <footer class="bg-slate-950 text-slate-400 py-14 border-t border-slate-800 text-xs">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
                    <div class="space-y-3">
                        <ApplicationLogo text-color="text-white" />
                        <p class="leading-relaxed">Nigerian Real Estate Marketplace, Referral Partner Network, and Audited NGN Fractional Investment Platform.</p>
                    </div>
                    <div>
                        <h4 class="font-bold text-white uppercase tracking-wider mb-3">Marketplace</h4>
                        <ul class="space-y-2">
                            <li><Link :href="route('properties.index')" class="hover:text-white">Property Catalog</Link></li>
                            <li><a href="#featured-estates" class="hover:text-white">Featured Estates</a></li>
                            <li><Link :href="route('properties.compare')" class="hover:text-white">Compare Assets</Link></li>
                        </ul>
                    </div>
                    <div>
                        <h4 class="font-bold text-white uppercase tracking-wider mb-3">Accounts</h4>
                        <ul class="space-y-2">
                            <li><Link :href="route('login')" class="hover:text-white">Sign In</Link></li>
                            <li><Link :href="route('register')" class="hover:text-white">Investor Registration</Link></li>
                            <li><Link :href="route('register.agent')" class="hover:text-white">Agent Registration</Link></li>
                        </ul>
                    </div>
                    <div>
                        <h4 class="font-bold text-white uppercase tracking-wider mb-3">Disclosures</h4>
                        <p class="leading-relaxed">All investments carry risk. Assumed yields are projections, not guaranteed returns. Transactions operate strictly in Nigerian Naira (NGN).</p>
                    </div>
                </div>
                <div class="pt-6 border-t border-slate-800/80 flex flex-col sm:flex-row items-center justify-between gap-3 text-slate-500">
                    <p>&copy; {{ new Date().getFullYear() }} PropertyPro Technology Limited. All rights reserved.</p>
                    <p>NGN Real Estate Infrastructure</p>
                </div>
            </div>
        </footer>
        <PlatformFooter />
    </div>
</template>
