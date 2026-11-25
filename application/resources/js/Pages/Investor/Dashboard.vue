<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({
    metrics: Object,
    wallets: Array,
    holdings: Array,
    recentSettlements: Array,
    recentInspections: Array,
    recommendedProperties: Array,
    kycStatus: String,
});

const formatPrice = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', { style: 'currency', currency: curr, maximumFractionDigits: 0 }).format(val || 0);
};

const primaryWallet = computed(() => {
    return props.wallets?.find(w => w.currency === 'NGN') || props.wallets?.[0] || { balance: 0, currency: 'NGN', symbol: '₦' };
});
</script>

<script>
import { computed } from 'vue';
export default {
    name: 'InvestorDashboard'
}
</script>

<template>
    <Head title="Investor Portfolio Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Investor Wealth Dashboard</h1>
                    <p class="text-xs text-slate-500 mt-1">Real-time valuation of your fractional real estate holdings, cash reserves, and rental yields.</p>
                </div>
                <div class="flex items-center gap-3">
                    <span v-if="kycStatus === 'approved'" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <svg class="h-3.5 w-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                        Tier-3 KYC Verified
                    </span>
                    <span v-else class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                        KYC Action Required
                    </span>

                    <Link :href="route('properties.index')" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-all shadow-sm shadow-blue-500/20">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        New Investment
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- Welcome Banner -->
                <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-slate-900 via-brand-900 to-blue-950 p-6 sm:p-8 text-white shadow-lg border border-slate-800">
                    <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
                        <div class="space-y-2 max-w-2xl">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-500/20 text-blue-300 border border-blue-500/30">
                                Institutional Portfolio
                            </span>
                            <h2 class="text-xl sm:text-2xl font-bold tracking-tight">
                                Welcome back, {{ $page.props.auth.user.name }}
                            </h2>
                            <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                                Your legally documented property portfolio is producing verified quarterly rental yields. Track your certificates, tax withholding remittances, and liquid wallet balances below.
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 shrink-0">
                            <Link :href="route('investor.portfolio')" class="px-4 py-2.5 rounded-xl bg-white text-slate-900 hover:bg-slate-100 text-xs font-bold transition-colors shadow-sm">
                                View Full Portfolio &rarr;
                            </Link>
                            <Link :href="route('investor.dividends.index')" class="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold border border-white/20 transition-colors">
                                Dividend Vouchers
                            </Link>
                        </div>
                    </div>

                    <!-- Subtle background decoration grid -->
                    <div class="absolute -right-10 -bottom-10 h-64 w-64 rounded-full bg-blue-500/10 blur-3xl pointer-events-none"></div>
                </div>

                <!-- 4 KPI Metrics Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                    <!-- 1. Total Portfolio Value -->
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm shadow-slate-100 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Portfolio Value</span>
                            <div class="h-9 w-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                </svg>
                            </div>
                        </div>
                        <div class="mt-4">
                            <span class="text-2xl sm:text-3xl font-extrabold text-slate-900 font-mono tracking-tight">
                                {{ formatPrice(metrics.portfolio_value) }}
                            </span>
                        </div>
                        <div class="mt-3 flex items-center justify-between text-xs text-slate-500 pt-3 border-t border-slate-100">
                            <span>Fractional Holdings</span>
                            <span class="font-bold text-slate-700 font-mono">{{ metrics.units_held }} Units</span>
                        </div>
                    </div>

                    <!-- 2. Available Liquid Wallet -->
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm shadow-slate-100 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Liquid Wallet Cash</span>
                            <div class="h-9 w-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                                </svg>
                            </div>
                        </div>
                        <div class="mt-4">
                            <span class="text-2xl sm:text-3xl font-extrabold text-slate-900 font-mono tracking-tight">
                                {{ formatPrice(primaryWallet.balance, primaryWallet.currency) }}
                            </span>
                        </div>
                        <div class="mt-3 flex items-center justify-between text-xs pt-3 border-t border-slate-100">
                            <Link :href="route('withdrawals.index')" class="font-semibold text-blue-600 hover:text-blue-500">
                                Withdraw Funds &rarr;
                            </Link>
                            <span class="text-slate-400 font-mono">{{ primaryWallet.currency }}</span>
                        </div>
                    </div>

                    <!-- 3. All-Time Rental Income -->
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm shadow-slate-100 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Rental Yield Earned</span>
                            <div class="h-9 w-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                        </div>
                        <div class="mt-4">
                            <span class="text-2xl sm:text-3xl font-extrabold text-slate-900 font-mono tracking-tight">
                                {{ formatPrice(metrics.rental_yield_earned) }}
                            </span>
                        </div>
                        <div class="mt-3 flex items-center justify-between text-xs text-slate-500 pt-3 border-t border-slate-100">
                            <span>10% WHT Remitted</span>
                            <span class="font-bold text-emerald-600 font-mono">{{ formatPrice(metrics.tax_withheld) }}</span>
                        </div>
                    </div>

                    <!-- 4. Pending Dividends -->
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm shadow-slate-100 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Pending Dividends</span>
                            <div class="h-9 w-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                        </div>
                        <div class="mt-4">
                            <span class="text-2xl sm:text-3xl font-extrabold text-slate-900 font-mono tracking-tight">
                                {{ formatPrice(metrics.pending_dividends) }}
                            </span>
                        </div>
                        <div class="mt-3 flex items-center justify-between text-xs text-slate-500 pt-3 border-t border-slate-100">
                            <span>Clearing Pipeline</span>
                            <span :class="metrics.pending_dividends > 0 ? 'text-amber-600 font-bold' : 'text-slate-400'">
                                {{ metrics.pending_dividends > 0 ? 'Staged for Release' : 'Up to Date' }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions Strip -->
                <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex flex-wrap items-center justify-between gap-4">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-500 px-2">Quick Navigation</span>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <Link :href="route('properties.index')" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition-colors flex items-center gap-1.5">
                            <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            Catalog
                        </Link>
                        <Link :href="route('investor.ownership.index')" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition-colors flex items-center gap-1.5">
                            <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Legal Deeds
                        </Link>
                        <Link :href="route('investor.inspections.index')" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition-colors flex items-center gap-1.5">
                            <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            Book Inspection
                        </Link>
                        <Link :href="route('withdrawals.index')" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition-colors flex items-center gap-1.5">
                            <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            Withdrawal Desk
                        </Link>
                    </div>
                </div>

                <!-- Two Column Section: Active Holdings & Recent Yield Distributions -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Left (2 Cols): Active Property Holdings -->
                    <div class="lg:col-span-2 space-y-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-base font-bold text-slate-900">My Legal Property Holdings</h3>
                                <p class="text-xs text-slate-500">Documented ownership records registered to your profile</p>
                            </div>
                            <Link :href="route('investor.ownership.index')" class="text-xs font-bold text-blue-600 hover:text-blue-500">
                                View Register &rarr;
                            </Link>
                        </div>

                        <!-- Holdings Cards -->
                        <div v-if="holdings?.length > 0" class="space-y-4">
                            <div
                                v-for="record in holdings"
                                :key="record.id"
                                class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm hover:border-slate-300 transition-all flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4"
                            >
                                <div class="flex items-center gap-4">
                                    <div class="h-16 w-16 rounded-xl bg-slate-100 overflow-hidden shrink-0 border border-slate-200">
                                        <img
                                            v-if="record.property?.media?.[0]?.external_url"
                                            :src="record.property.media[0].external_url"
                                            :alt="record.property.title"
                                            class="h-full w-full object-cover"
                                        />
                                        <div v-else class="h-full w-full flex items-center justify-center text-slate-400">
                                            🏢
                                        </div>
                                    </div>
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs font-bold text-slate-900">{{ record.property?.title }}</span>
                                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                Confirmed Title
                                            </span>
                                        </div>
                                        <p class="text-xs text-slate-500">{{ record.property?.location_city }}, {{ record.property?.location_state }}</p>
                                        <p class="text-[11px] font-mono text-slate-400">Cert: {{ record.certificate_number }}</p>
                                    </div>
                                </div>

                                <div class="flex sm:flex-col items-end justify-between w-full sm:w-auto gap-2 pt-3 sm:pt-0 border-t sm:border-t-0 border-slate-100">
                                    <div class="text-right">
                                        <span class="text-sm font-black text-slate-900 font-mono">{{ Number(record.ownership_percentage).toFixed(2) }}%</span>
                                        <span class="text-xs text-slate-400 block">Title Interest ({{ record.units_count }} Units)</span>
                                    </div>
                                    <Link :href="route('properties.show', record.property?.slug)" class="text-xs font-bold text-blue-600 hover:text-blue-500">
                                        Asset Details &rarr;
                                    </Link>
                                </div>
                            </div>
                        </div>

                        <!-- Empty State for Holdings -->
                        <div v-else class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center space-y-3">
                            <div class="h-12 w-12 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center mx-auto text-xl">
                                🏢
                            </div>
                            <h4 class="text-sm font-bold text-slate-800">No active property investments yet</h4>
                            <p class="text-xs text-slate-500 max-w-sm mx-auto">
                                Explore cleared real estate assets and purchase documented fractional units to start earning quarterly rental income.
                            </p>
                            <Link :href="route('properties.index')" class="inline-flex px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-500 shadow-sm">
                                Explore Properties
                            </Link>
                        </div>
                    </div>

                    <!-- Right (1 Col): Recent Rental Dividends Feed -->
                    <div class="space-y-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-base font-bold text-slate-900">Rental Distributions</h3>
                                <p class="text-xs text-slate-500">Credited payouts & withholding tax</p>
                            </div>
                            <Link :href="route('investor.dividends.index')" class="text-xs font-bold text-blue-600 hover:text-blue-500">
                                View All &rarr;
                            </Link>
                        </div>

                        <div v-if="recentSettlements?.length > 0" class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-sm divide-y divide-slate-100">
                            <div
                                v-for="settlement in recentSettlements"
                                :key="settlement.id"
                                class="py-3.5 first:pt-1 last:pb-1 space-y-1.5"
                            >
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-slate-800 truncate max-w-[180px]">
                                        {{ settlement.rental_distribution?.property?.title || 'Property Yield' }}
                                    </span>
                                    <span class="text-xs font-black text-emerald-600 font-mono">
                                        +{{ formatPrice(settlement.net_dividend_payable) }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between text-[11px] text-slate-400">
                                    <span>WHT Tax: {{ formatPrice(settlement.withholding_tax) }}</span>
                                    <span class="capitalize font-semibold text-slate-500">{{ settlement.status }}</span>
                                </div>
                            </div>
                        </div>

                        <div v-else class="bg-white rounded-2xl border border-slate-200/80 p-6 text-center space-y-2">
                            <p class="text-xs font-semibold text-slate-600">No dividend distributions yet</p>
                            <p class="text-[11px] text-slate-400">Rental yields are calculated and distributed quarterly directly to your wallet.</p>
                        </div>
                    </div>
                </div>

                <!-- Featured / Recommended Properties Strip -->
                <div class="space-y-4 pt-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">Featured Investment Opportunities</h3>
                            <p class="text-xs text-slate-500">Pre-cleared legal fractional assets available for syndication</p>
                        </div>
                        <Link :href="route('properties.index')" class="text-xs font-bold text-blue-600 hover:text-blue-500">
                            Browse All &rarr;
                        </Link>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div
                            v-for="property in recommendedProperties"
                            :key="property.id"
                            class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden shadow-sm hover:shadow-md transition-all group flex flex-col justify-between"
                        >
                            <div>
                                <div class="h-48 bg-slate-100 relative overflow-hidden">
                                    <img
                                        v-if="property.media?.[0]?.external_url"
                                        :src="property.media[0].external_url"
                                        :alt="property.title"
                                        class="h-full w-full object-cover group-hover:scale-105 transition-transform duration-300"
                                    />
                                    <div class="absolute top-3 left-3">
                                        <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-white/90 backdrop-blur-md text-slate-800 shadow-sm uppercase tracking-wide">
                                            {{ property.investment_model }}
                                        </span>
                                    </div>
                                    <div class="absolute top-3 right-3">
                                        <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-500 text-white shadow-sm">
                                            Cleared Title
                                        </span>
                                    </div>
                                </div>

                                <div class="p-5 space-y-3">
                                    <div class="space-y-1">
                                        <h4 class="text-sm font-bold text-slate-900 group-hover:text-blue-600 transition-colors truncate">
                                            {{ property.title }}
                                        </h4>
                                        <p class="text-xs text-slate-500 flex items-center gap-1">
                                            <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                            </svg>
                                            {{ property.location_city }}, {{ property.location_state }}
                                        </p>
                                    </div>

                                    <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                                        <div>
                                            <span class="text-[10px] text-slate-400 block uppercase font-semibold">Total Price</span>
                                            <span class="font-extrabold text-slate-900 font-mono">{{ formatPrice(property.price_total, property.currency) }}</span>
                                        </div>
                                        <div v-if="property.price_per_unit" class="text-right">
                                            <span class="text-[10px] text-slate-400 block uppercase font-semibold">Per Unit</span>
                                            <span class="font-bold text-blue-600 font-mono">{{ formatPrice(property.price_per_unit, property.currency) }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="p-5 pt-0">
                                <Link
                                    :href="route('properties.show', property.slug)"
                                    class="w-full block py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold text-center transition-colors shadow-sm"
                                >
                                    Invest in Asset &rarr;
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
