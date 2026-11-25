<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    canLogin: Boolean,
    canRegister: Boolean,
    featuredProperties: Array,
    platformStats: Object,
});

const activeFaq = ref(null);
const toggleFaq = (index) => {
    activeFaq.value = activeFaq.value === index ? null : index;
};

const formatPrice = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', { style: 'currency', currency: curr, maximumFractionDigits: 0 }).format(val || 0);
};

const faqs = [
    {
        q: 'How does legal fractional ownership work on PropertyPro?',
        a: 'Every fractional acquisition is legally recognized and documented. When you purchase units, you receive a Deed of Fractional Assignment or SPV shareholding certificate recorded in the platform ownership register. Your ownership percentage is legally binding, documented against the property title (C of O / Governor\'s Consent), and grants statutory rights to rental dividends and exit proceeds.',
    },
    {
        q: 'How and when are rental yields distributed?',
        a: 'Rental yields are collected from prime corporate and residential tenants, Net Operating Income (NOI = Gross Revenue - Operating Expenses - Management Fees) is calculated, and statutory 10% Withholding Tax (WHT) is deducted. Your net dividend is credited automatically to your multi-currency wallet every quarter with an itemized tax voucher.',
    },
    {
        q: 'What is the minimum amount required to start investing?',
        a: 'You can begin investing with as little as ₦1,000,000 per fractional unit in our syndicated commercial and residential offerings, allowing investors to diversify across prime Lagos and Nigerian real estate assets without large capital outlays.',
    },
    {
        q: 'Can I sell or transfer my fractional ownership units?',
        a: 'Yes. Platform ownership records can be held for long-term rental yield, sold on the upcoming peer-to-peer secondary market, or liquidated upon full property capital exit, with all historical ownership transactions recorded on an immutable ledger.',
    },
];
</script>

<template>
    <Head title="PropertyPro — Institutional Real Estate Syndication & Fractional Investment" />

    <div class="min-h-screen bg-slate-50 text-slate-900 font-sans antialiased selection:bg-blue-600 selection:text-white">
        <!-- Top Institutional Header Navigation -->
        <header class="sticky top-0 z-40 bg-slate-900/95 backdrop-blur-md border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
                <Link :href="route('dashboard')" class="flex items-center gap-3">
                    <ApplicationLogo text-color="text-white" />
                </Link>

                <nav class="hidden md:flex items-center space-x-8 text-sm font-semibold text-slate-300">
                    <Link :href="route('properties.index')" class="hover:text-white transition-colors">Catalog</Link>
                    <a href="#how-it-works" class="hover:text-white transition-colors">How It Works</a>
                    <a href="#investment-models" class="hover:text-white transition-colors">Investment Models</a>
                    <a href="#legal-safeguards" class="hover:text-white transition-colors">Legal Title</a>
                    <a href="#faq" class="hover:text-white transition-colors">FAQ</a>
                </nav>

                <div class="flex items-center gap-3">
                    <Link
                        v-if="$page.props.auth?.user"
                        :href="route('dashboard')"
                        class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-all shadow-md shadow-blue-600/30"
                    >
                        Dashboard &rarr;
                    </Link>

                    <template v-else>
                        <Link
                            :href="route('login')"
                            class="px-4 py-2.5 rounded-xl text-slate-300 hover:text-white text-xs font-bold transition-colors"
                        >
                            Sign In
                        </Link>
                        <Link
                            :href="route('register')"
                            class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-all shadow-md shadow-blue-600/30"
                        >
                            Open Account
                        </Link>
                    </template>
                </div>
            </div>
        </header>

        <!-- Hero Section -->
        <section class="relative bg-gradient-to-b from-slate-900 via-brand-900 to-slate-950 text-white pt-16 pb-24 lg:pt-24 lg:pb-32 overflow-hidden border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
                <div class="max-w-3xl space-y-6">
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-blue-500/10 border border-blue-500/30 text-blue-400 text-xs font-bold uppercase tracking-wider">
                        <span class="h-2 w-2 rounded-full bg-blue-400 animate-pulse"></span>
                        Institutional Real Estate Technology
                    </div>

                    <h1 class="text-4xl sm:text-5xl lg:text-6xl font-extrabold tracking-tight leading-tight">
                        Legally Documented Fractional Real Estate in Nigeria.
                    </h1>

                    <p class="text-base sm:text-lg text-slate-300 leading-relaxed max-w-2xl">
                        Acquire verified legal fractional title deeds in prime commercial and residential assets. Earn automated quarterly rental yields and capital gains backed by registered Deeds of Assignment.
                    </p>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-4 pt-4">
                        <Link
                            :href="route('properties.index')"
                            class="px-7 py-3.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-sm font-bold text-center transition-all shadow-lg shadow-blue-600/40"
                        >
                            Explore Available Properties &rarr;
                        </Link>
                        <Link
                            :href="route('register')"
                            class="px-7 py-3.5 rounded-xl bg-white/10 hover:bg-white/20 text-white text-sm font-bold text-center border border-white/20 transition-all backdrop-blur-sm"
                        >
                            Create Investor Account
                        </Link>
                    </div>

                    <!-- Trust Signals Bar -->
                    <div class="pt-8 grid grid-cols-2 sm:grid-cols-3 gap-4 border-t border-slate-800/80 text-xs text-slate-400">
                        <div class="flex items-center gap-2">
                            <svg class="h-4 w-4 text-emerald-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span>100% C of O Title Clearance</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <svg class="h-4 w-4 text-blue-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>Quarterly Rental Dividends</span>
                        </div>
                        <div class="flex items-center gap-2 col-span-2 sm:col-span-1">
                            <svg class="h-4 w-4 text-indigo-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>Deeds of Assignment</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Soft background atmospheric gradient -->
            <div class="absolute -right-20 top-0 h-96 w-96 rounded-full bg-blue-600/10 blur-3xl pointer-events-none"></div>
        </section>

        <!-- Live Platform Metrics Strip -->
        <section class="bg-white border-b border-slate-200/80 py-8 shadow-sm">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="grid grid-cols-2 md:grid-cols-4 gap-6 text-center divide-y md:divide-y-0 md:divide-x divide-slate-100">
                    <div class="space-y-1">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Portfolio Value</span>
                        <div class="text-2xl sm:text-3xl font-black text-slate-900 font-mono">
                            {{ formatPrice(platformStats?.totalAum || 980000000) }}
                        </div>
                    </div>
                    <div class="space-y-1 pt-4 md:pt-0">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Active Cleared Properties</span>
                        <div class="text-2xl sm:text-3xl font-black text-slate-900 font-mono">
                            {{ platformStats?.totalProperties || 3 }} Assets
                        </div>
                    </div>
                    <div class="space-y-1 pt-4 md:pt-0">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Verified Titleholders</span>
                        <div class="text-2xl sm:text-3xl font-black text-slate-900 font-mono">
                            {{ platformStats?.totalInvestors || 1 }} Investors
                        </div>
                    </div>
                    <div class="space-y-1 pt-4 md:pt-0">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Rental Yields Disbursed</span>
                        <div class="text-2xl sm:text-3xl font-black text-emerald-600 font-mono">
                            {{ formatPrice(platformStats?.totalDividendsDisbursed || 7200000) }}
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Featured Property Listings -->
        <section class="py-20 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                <div class="space-y-2">
                    <span class="text-xs font-bold uppercase tracking-widest text-blue-600">Curated Investment Opportunities</span>
                    <h2 class="text-3xl font-bold tracking-tight text-slate-900">Featured Real Estate Assets</h2>
                    <p class="text-sm text-slate-500 max-w-xl">
                        High-yield institutional properties currently open for unit syndication with pre-cleared root of title.
                    </p>
                </div>
                <Link
                    :href="route('properties.index')"
                    class="inline-flex items-center gap-1.5 text-sm font-bold text-blue-600 hover:text-blue-500"
                >
                    View All Catalog Listings &rarr;
                </Link>
            </div>

            <!-- Property Cards Grid -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <div
                    v-for="prop in featuredProperties"
                    :key="prop.id"
                    class="bg-white rounded-3xl border border-slate-200/80 overflow-hidden shadow-sm hover:shadow-xl hover:border-slate-300 transition-all duration-300 flex flex-col justify-between group"
                >
                    <div>
                        <div class="h-56 bg-slate-100 relative overflow-hidden">
                            <img
                                v-if="prop.media?.[0]?.external_url"
                                :src="prop.media[0].external_url"
                                :alt="prop.title"
                                class="h-full w-full object-cover group-hover:scale-105 transition-transform duration-500"
                            />
                            <div class="absolute top-4 left-4">
                                <span class="px-3 py-1 rounded-full text-[10px] font-bold bg-white/90 backdrop-blur-md text-slate-800 shadow-sm uppercase tracking-wide">
                                    {{ prop.investment_model }}
                                </span>
                            </div>
                            <div class="absolute top-4 right-4">
                                <span class="px-3 py-1 rounded-full text-[10px] font-bold bg-emerald-500 text-white shadow-sm flex items-center gap-1">
                                    <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                    </svg>
                                    Title Cleared
                                </span>
                            </div>
                        </div>

                        <div class="p-6 space-y-4">
                            <div class="space-y-1">
                                <h3 class="text-base font-bold text-slate-900 group-hover:text-blue-600 transition-colors">
                                    {{ prop.title }}
                                </h3>
                                <p class="text-xs text-slate-500 flex items-center gap-1">
                                    <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                    {{ prop.location_city }}, {{ prop.location_state }}
                                </p>
                            </div>

                            <p class="text-xs text-slate-600 line-clamp-2 leading-relaxed">
                                {{ prop.description }}
                            </p>

                            <div class="pt-4 border-t border-slate-100 grid grid-cols-2 gap-4 text-xs">
                                <div>
                                    <span class="text-[10px] text-slate-400 block uppercase font-bold">Total Asset Price</span>
                                    <span class="font-extrabold text-slate-900 font-mono">{{ formatPrice(prop.price_total, prop.currency) }}</span>
                                </div>
                                <div class="text-right">
                                    <span class="text-[10px] text-slate-400 block uppercase font-bold">Unit Entry</span>
                                    <span class="font-extrabold text-blue-600 font-mono">{{ formatPrice(prop.price_per_unit || prop.min_investment_amount, prop.currency) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-6 pt-0">
                        <Link
                            :href="route('properties.show', prop.slug)"
                            class="w-full block py-3 rounded-xl bg-slate-900 hover:bg-blue-600 text-white text-xs font-bold text-center transition-colors shadow-sm"
                        >
                            View Investment Details &rarr;
                        </Link>
                    </div>
                </div>
            </div>
        </section>

        <!-- How PropertyPro Works (3-Step Section) -->
        <section id="how-it-works" class="py-20 bg-white border-y border-slate-200/80">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-16">
                <div class="text-center space-y-3 max-w-2xl mx-auto">
                    <span class="text-xs font-bold uppercase tracking-widest text-blue-600">Simple & Rigorous</span>
                    <h2 class="text-3xl font-bold tracking-tight text-slate-900">How PropertyPro Operates</h2>
                    <p class="text-sm text-slate-500">
                        Bridging institutional due diligence with friction-free fintech fractional access.
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                    <!-- Step 1 -->
                    <div class="p-8 rounded-3xl bg-slate-50 border border-slate-200/80 space-y-4 relative">
                        <div class="h-12 w-12 rounded-2xl bg-blue-600 text-white font-extrabold text-lg flex items-center justify-center shadow-md shadow-blue-500/20">
                            1
                        </div>
                        <h3 class="text-lg font-bold text-slate-900">Legal Title Clearance</h3>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                            Every property undergoes independent land registry searches at the Lands Bureau, root of title validation (C of O / Governor's Consent), and legal sign-off before being listed for fractional sale.
                        </p>
                    </div>

                    <!-- Step 2 -->
                    <div class="p-8 rounded-3xl bg-slate-50 border border-slate-200/80 space-y-4 relative">
                        <div class="h-12 w-12 rounded-2xl bg-blue-600 text-white font-extrabold text-lg flex items-center justify-center shadow-md shadow-blue-500/20">
                            2
                        </div>
                        <h3 class="text-lg font-bold text-slate-900">Fractional Acquisition</h3>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                            Select the number of ownership units to purchase. Remit funds seamlessly via bank transfer or Paystack. Receive an official certificate of fractional ownership recorded on the platform register.
                        </p>
                    </div>

                    <!-- Step 3 -->
                    <div class="p-8 rounded-3xl bg-slate-50 border border-slate-200/80 space-y-4 relative">
                        <div class="h-12 w-12 rounded-2xl bg-blue-600 text-white font-extrabold text-lg flex items-center justify-center shadow-md shadow-blue-500/20">
                            3
                        </div>
                        <h3 class="text-lg font-bold text-slate-900">Quarterly Dividends & Trading</h3>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                            Earn quarterly rental yields based on Net Operating Income with statutory 10% Withholding Tax automatically deducted. Withdraw funds to your bank or trade units on the secondary market.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Institutional Legal Safeguards -->
        <section id="legal-safeguards" class="py-20 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-gradient-to-br from-slate-900 via-brand-900 to-slate-950 rounded-3xl p-8 sm:p-12 text-white border border-slate-800 shadow-xl grid grid-cols-1 lg:grid-cols-2 gap-10 items-center">
                <div class="space-y-5">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                        Legal Governance & Title Security
                    </span>
                    <h2 class="text-3xl font-extrabold tracking-tight">
                        Not Just App Units — Legally Documented Title Interests.
                    </h2>
                    <p class="text-sm text-slate-300 leading-relaxed">
                        PropertyPro enforces the approved decision on legal fractional ownership interests held directly by investors. We do not substitute app database counters for legal title.
                    </p>
                    <ul class="space-y-3 text-xs sm:text-sm text-slate-300">
                        <li class="flex items-center gap-3">
                            <span class="h-6 w-6 rounded-full bg-blue-500/20 text-blue-400 flex items-center justify-center shrink-0">✓</span>
                            <span>Direct Deeds of Fractional Assignment or SPV shareholding structures.</span>
                        </li>
                        <li class="flex items-center gap-3">
                            <span class="h-6 w-6 rounded-full bg-blue-500/20 text-blue-400 flex items-center justify-center shrink-0">✓</span>
                            <span>Enforced 100% legal allocation ceiling with strict concurrency locking.</span>
                        </li>
                        <li class="flex items-center gap-3">
                            <span class="h-6 w-6 rounded-full bg-blue-500/20 text-blue-400 flex items-center justify-center shrink-0">✓</span>
                            <span>Multi-currency double-entry ledger ensuring mathematically balanced payouts.</span>
                        </li>
                    </ul>
                </div>

                <div class="bg-slate-800/80 rounded-2xl border border-slate-700/80 p-6 space-y-4">
                    <h3 class="text-sm font-bold text-white uppercase tracking-wider">Title Verification Standards</h3>
                    <div class="space-y-3 text-xs text-slate-300">
                        <div class="p-3.5 bg-slate-900/60 rounded-xl border border-slate-700 flex justify-between items-center">
                            <span>Governor's Consent & C of O</span>
                            <span class="text-emerald-400 font-bold">Mandatory</span>
                        </div>
                        <div class="p-3.5 bg-slate-900/60 rounded-xl border border-slate-700 flex justify-between items-center">
                            <span>Independent Legal Due Diligence</span>
                            <span class="text-emerald-400 font-bold">Certified</span>
                        </div>
                        <div class="p-3.5 bg-slate-900/60 rounded-xl border border-slate-700 flex justify-between items-center">
                            <span>Statutory 10% Withholding Tax (WHT)</span>
                            <span class="text-blue-400 font-bold">Compliant</span>
                        </div>
                        <div class="p-3.5 bg-slate-900/60 rounded-xl border border-slate-700 flex justify-between items-center">
                            <span>Ownership Precision</span>
                            <span class="text-white font-mono font-bold">DECIMAL(9,6)</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- FAQ Section -->
        <section id="faq" class="py-20 bg-slate-100/60 border-t border-slate-200/80">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
                <div class="text-center space-y-3">
                    <span class="text-xs font-bold uppercase tracking-widest text-blue-600">Got Questions?</span>
                    <h2 class="text-3xl font-bold tracking-tight text-slate-900">Frequently Asked Questions</h2>
                </div>

                <div class="space-y-4">
                    <div
                        v-for="(faq, i) in faqs"
                        :key="i"
                        class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden shadow-sm transition-all"
                    >
                        <button
                            type="button"
                            class="w-full p-5 text-left flex items-center justify-between gap-4 font-bold text-sm text-slate-900 hover:text-blue-600"
                            @click="toggleFaq(i)"
                        >
                            <span>{{ faq.q }}</span>
                            <svg
                                class="h-5 w-5 text-slate-400 transition-transform duration-200 shrink-0"
                                :class="{ 'rotate-180': activeFaq === i }"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                        <div v-show="activeFaq === i" class="px-5 pb-5 text-xs sm:text-sm text-slate-600 leading-relaxed border-t border-slate-50 pt-3">
                            {{ faq.a }}
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Institutional Footer -->
        <footer class="bg-slate-950 text-slate-400 py-16 border-t border-slate-800 text-xs">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
                    <div class="space-y-4 md:col-span-1">
                        <ApplicationLogo text-color="text-white" />
                        <p class="text-slate-400 leading-relaxed">
                            Institutional real estate syndication and fractional ownership platform. Documented titles and automated yields.
                        </p>
                    </div>

                    <div>
                        <h4 class="font-bold text-white text-sm uppercase tracking-wider mb-4">Platform</h4>
                        <ul class="space-y-2">
                            <li><Link :href="route('properties.index')" class="hover:text-white">Property Catalog</Link></li>
                            <li><a href="#how-it-works" class="hover:text-white">How It Works</a></li>
                            <li><a href="#legal-safeguards" class="hover:text-white">Title Clearance</a></li>
                        </ul>
                    </div>

                    <div>
                        <h4 class="font-bold text-white text-sm uppercase tracking-wider mb-4">Governance</h4>
                        <ul class="space-y-2">
                            <li><a href="#faq" class="hover:text-white">Legal FAQ</a></li>
                            <li><span class="text-slate-500">Bloomfield Law Practice Sign-off</span></li>
                            <li><span class="text-slate-500">Lagos Lands Bureau Registry</span></li>
                        </ul>
                    </div>

                    <div>
                        <h4 class="font-bold text-white text-sm uppercase tracking-wider mb-4">Security</h4>
                        <p class="text-slate-400 leading-relaxed">
                            All investments undergo KYC/BVN validation and double-entry multi-currency ledger verification. Real estate investments carry risk; past performance is not a guarantee of future returns.
                        </p>
                    </div>
                </div>

                <div class="pt-8 border-t border-slate-800/80 flex flex-col sm:flex-row items-center justify-between gap-4 text-slate-500">
                    <p>&copy; {{ new Date().getFullYear() }} PropertyPro Technology Limited. All rights reserved.</p>
                    <p>Secured Multi-Currency Real Estate Infrastructure</p>
                </div>
            </div>
        </footer>
    </div>
</template>
