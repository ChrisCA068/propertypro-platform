<script setup>
import { computed } from 'vue';
import GlassChart from '@/Components/Charts/GlassChart.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import KpiStat from '@/Components/KpiStat.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({
    charts: {
        type: Object,
        default: () => ({}),
    },
    metrics: {
        type: Object,
        default: () => ({
            portfolio_value: 0,
            units_held: 0,
            rental_yield_earned: 0,
            tax_withheld: 0,
            pending_dividends: 0,
        }),
    },
    wallets: {
        type: Array,
        default: () => [],
    },
    holdings: {
        type: Array,
        default: () => [],
    },
    recentSettlements: {
        type: Array,
        default: () => [],
    },
    recentInspections: {
        type: Array,
        default: () => [],
    },
    recommendedProperties: {
        type: Array,
        default: () => [],
    },
    kycStatus: {
        type: String,
        default: 'unsubmitted',
    },
});

const formatPrice = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: curr,
        maximumFractionDigits: 0,
    }).format(val || 0);
};

const primaryWallet = computed(() => {
    return props.wallets?.find(w => w.currency === 'NGN') || props.wallets?.[0] || {
        balance: 0,
        currency: 'NGN',
        symbol: '₦',
    };
});
</script>

<template>
    <Head title="Investor Portfolio Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Investor Wealth Dashboard</h1>
                    <p class="text-xs text-slate-500 mt-1">Real-time valuation of your fractional real estate holdings, liquid cash reserves, and rental yields.</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <!-- Visual KYC Verification Badge based on actual status -->
                    <span
                        v-if="kycStatus === 'approved'"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                    >
                        <svg class="h-3.5 w-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                        KYC Verified
                    </span>
                    <span
                        v-else-if="kycStatus === 'pending_review'"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200"
                    >
                        <svg class="h-3.5 w-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        KYC Pending Review
                    </span>
                    <span
                        v-else-if="kycStatus === 'correction_required'"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-orange-50 text-orange-700 border border-orange-200"
                    >
                        KYC Correction Required
                    </span>
                    <span
                        v-else-if="kycStatus === 'rejected'"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200"
                    >
                        KYC Rejected
                    </span>
                    <span
                        v-else
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-700 border border-slate-200"
                    >
                        KYC Unsubmitted
                    </span>

                    <Link
                        :href="route('properties.index')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-all shadow-sm shadow-blue-500/20"
                    >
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
                <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-[#0B192C] via-[#132440] to-[#1E3E62] p-6 sm:p-8 text-white shadow-xl border border-slate-800">
                    <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
                        <div class="space-y-2 max-w-2xl">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-500/20 text-blue-300 border border-blue-500/30">
                                Institutional Wealth Portfolio
                            </span>
                            <h2 class="text-xl sm:text-2xl font-bold tracking-tight">
                                Welcome back, {{ $page.props.auth?.user?.name }}
                            </h2>
                            <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                                Your legally documented property portfolio is monitored in real time. Track your title certificates, quarterly rental distributions, statutory tax deductions, and liquid wallet balances below.
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 shrink-0">
                            <Link
                                :href="route('investor.portfolio')"
                                class="px-4 py-2.5 rounded-xl bg-white text-slate-900 hover:bg-slate-100 text-xs font-bold transition-colors shadow-sm"
                            >
                                View Full Portfolio &rarr;
                            </Link>
                            <Link
                                :href="route('investor.ownership.index')"
                                class="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold border border-white/20 transition-colors"
                            >
                                Title Deeds & Vault
                            </Link>
                        </div>
                    </div>

                    <!-- Subtle background decoration grid -->
                    <div class="absolute -right-10 -bottom-10 h-64 w-64 rounded-full bg-blue-500/10 blur-3xl pointer-events-none"></div>
                </div>

                <!-- 4 KPI Metrics Grid (Using Phase 1 KpiStat component) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                    <KpiStat
                        label="Total Portfolio Value"
                        :value="Number(metrics.portfolio_value || 0)"
                        currency="₦"
                        subtext="Fractional Holdings"
                        :subtextValue="`${metrics.units_held || 0} Units`"
                        icon="🏢"
                        variant="default"
                        actionLabel="Portfolio"
                        :actionHref="route('investor.portfolio')"
                    />

                    <KpiStat
                        label="Liquid Wallet Cash"
                        :value="Number(primaryWallet.balance || 0)"
                        :currency="primaryWallet.symbol || '₦'"
                        subtext="Available Liquid Reserve"
                        :subtextValue="primaryWallet.currency"
                        icon="💳"
                        variant="emerald"
                        actionLabel="Withdraw"
                        :actionHref="route('withdrawals.index')"
                    />

                    <KpiStat
                        label="Rental Yields Settled"
                        :value="Number(metrics.rental_yield_earned || 0)"
                        currency="₦"
                        subtext="Statutory Tax Withheld"
                        :subtextValue="formatPrice(metrics.tax_withheld)"
                        icon="📈"
                        variant="blue"
                        actionLabel="Dividends"
                        :actionHref="route('investor.dividends.index')"
                    />

                    <KpiStat
                        label="Pending Dividends"
                        :value="Number(metrics.pending_dividends || 0)"
                        currency="₦"
                        subtext="Clearing Pipeline"
                        :subtextValue="metrics.pending_dividends > 0 ? 'Staged for Release' : 'Up to Date'"
                        icon="⏳"
                        variant="amber"
                    />
                </div>

                <!-- NGN Wallet Reserve Overview (if multiple wallets exist) -->
                <div v-if="wallets?.length > 1" class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">NGN Wallet Reserves</span>
                        <Link :href="route('withdrawals.index')" class="text-xs font-bold text-blue-600 hover:text-blue-500">
                            Withdrawal Desk &rarr;
                        </Link>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div
                            v-for="wallet in wallets"
                            :key="wallet.currency"
                            class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/60 flex items-center justify-between"
                        >
                            <div>
                                <span class="text-[10px] font-bold text-slate-400 block uppercase">{{ wallet.name }}</span>
                                <span class="text-base font-extrabold text-slate-900 font-mono">
                                    {{ wallet.symbol }} {{ Number(wallet.balance).toLocaleString(undefined, { minimumFractionDigits: 2 }) }}
                                </span>
                            </div>
                            <span class="text-xs font-mono font-bold px-2 py-0.5 bg-white text-slate-700 rounded border border-slate-200">
                                {{ wallet.currency }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions Strip -->
                <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex flex-wrap items-center justify-between gap-4">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-500 px-2">Quick Navigation Shortcuts</span>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <Link
                            :href="route('properties.index')"
                            class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition-colors flex items-center gap-1.5"
                        >
                            <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            Marketplace Catalog
                        </Link>
                        <Link
                            :href="route('investor.ownership.index')"
                            class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition-colors flex items-center gap-1.5"
                        >
                            <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Legal Deeds Register
                        </Link>
                        <Link
                            :href="route('investor.inspections.index')"
                            class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition-colors flex items-center gap-1.5"
                        >
                            <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            Book Site Inspection
                        </Link>
                        <Link
                            :href="route('withdrawals.index')"
                            class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition-colors flex items-center gap-1.5"
                        >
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
                        <FinCard
                            title="My Legal Property Holdings"
                            subtitle="Documented fractional ownership records registered to your profile"
                        >
                            <template #actions>
                                <Link
                                    :href="route('investor.ownership.index')"
                                    class="text-xs font-bold text-blue-600 hover:text-blue-500"
                                >
                                    View Full Register &rarr;
                                </Link>
                            </template>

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
                                                v-if="record.property?.media?.[0]?.external_url || record.property?.media?.[0]?.file_path"
                                                :src="record.property.media[0].external_url || `/storage/${record.property.media[0].file_path}`"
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
                                                <StatusBadge :status="record.status" size="sm" />
                                            </div>
                                            <p class="text-xs text-slate-500">{{ record.property?.location_city }}, {{ record.property?.location_state }}</p>
                                            <p class="text-[11px] font-mono text-slate-400">Cert: {{ record.certificate_number }}</p>
                                        </div>
                                    </div>

                                    <div class="flex sm:flex-col items-end justify-between w-full sm:w-auto gap-2 pt-3 sm:pt-0 border-t sm:border-t-0 border-slate-100">
                                        <div class="text-right">
                                            <span class="text-sm font-black text-slate-900 font-mono">{{ Number(record.ownership_percentage || 0).toFixed(4) }}%</span>
                                            <span class="text-xs text-slate-400 block">Title Interest ({{ record.units_count }} Units)</span>
                                        </div>
                                        <Link
                                            :href="route('properties.show', record.property?.slug)"
                                            class="text-xs font-bold text-blue-600 hover:text-blue-500"
                                        >
                                            Asset Details &rarr;
                                        </Link>
                                    </div>
                                </div>
                            </div>

                            <!-- Empty State for Holdings -->
                            <div v-else class="p-8 text-center space-y-3">
                                <div class="h-12 w-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto text-xl">
                                    🏢
                                </div>
                                <h4 class="text-sm font-bold text-slate-800">No active property investments yet</h4>
                                <p class="text-xs text-slate-500 max-w-sm mx-auto">
                                    Explore legally cleared real estate assets and purchase fractional units to start earning periodic rental income.
                                </p>
                                <Link
                                    :href="route('properties.index')"
                                    class="inline-flex px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-500 shadow-sm"
                                >
                                    Explore Cleared Properties
                                </Link>
                            </div>
                        </FinCard>
                    </div>

                    <!-- Right (1 Col): Recent Rental Dividends Feed -->
                    <div class="space-y-4">
                        <FinCard
                            title="Rental Distributions"
                            subtitle="Credited payouts & tax withholdings"
                        >
                            <template #actions>
                                <Link
                                    :href="route('investor.dividends.index')"
                                    class="text-xs font-bold text-blue-600 hover:text-blue-500"
                                >
                                    View All &rarr;
                                </Link>
                            </template>

                            <div v-if="recentSettlements?.length > 0" class="divide-y divide-slate-100">
                                <div
                                    v-for="settlement in recentSettlements"
                                    :key="settlement.id"
                                    class="py-3.5 first:pt-0 last:pb-0 space-y-1.5"
                                >
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-bold text-slate-800 truncate max-w-[180px]">
                                            {{ settlement.rental_distribution?.property?.title || settlement.distribution?.property?.title || 'Property Yield' }}
                                        </span>
                                        <span class="text-xs font-black text-emerald-600 font-mono">
                                            +{{ formatPrice(settlement.net_dividend_payable) }}
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between text-[11px] text-slate-400">
                                        <span>Tax Withheld: {{ formatPrice(settlement.withholding_tax) }}</span>
                                        <StatusBadge :status="settlement.status" size="sm" />
                                    </div>
                                </div>
                            </div>

                            <div v-else class="p-6 text-center space-y-2">
                                <p class="text-xs font-semibold text-slate-600">No dividend distributions yet</p>
                                <p class="text-[11px] text-slate-400">Rental yields are calculated and credited directly to your liquid ledger wallet.</p>
                            </div>
                        </FinCard>
                    </div>
                </div>

                <!-- Featured / Recommended Properties Strip -->
                <div v-if="recommendedProperties?.length > 0" class="space-y-4 pt-2">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">Featured Investment Opportunities</h3>
                            <p class="text-xs text-slate-500">Pre-cleared fractional assets available for investment</p>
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
                                        v-if="property.media?.[0]?.external_url || property.media?.[0]?.file_path"
                                        :src="property.media[0].external_url || `/storage/${property.media[0].file_path}`"
                                        :alt="property.title"
                                        class="h-full w-full object-cover group-hover:scale-105 transition-transform duration-300"
                                    />
                                    <div class="absolute top-3 left-3">
                                        <StatusBadge :status="property.investment_model" size="sm" />
                                    </div>
                                    <div class="absolute top-3 right-3">
                                        <StatusBadge status="cleared_for_fractional_sale" label="Cleared Title" size="sm" />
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
                                            <span class="text-[10px] text-slate-400 block uppercase font-semibold">Total Value</span>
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
                                    View Investment Details &rarr;
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Portfolio & Yield Analytics -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-6">
                    <GlassChart
                        type="doughnut"
                        title="Portfolio Allocation by Property"
                        subtitle="Capital distribution across your holdings"
                        :labels="charts?.allocation?.labels || []"
                        :datasets="[{
                            label: 'NGN',
                            data: charts?.allocation?.data || [],
                            backgroundColor: ['#2563eb', '#0ea5e9', '#10b981', '#6366f1', '#f59e0b'],
                            borderWidth: 0,
                        }]"
                    />
                    <GlassChart
                        type="bar"
                        title="Dividend & Tax Summary (NGN)"
                        subtitle="Net dividends earned, statutory WHT, and pending payouts"
                        :labels="charts?.yieldBreakdown?.labels || []"
                        :datasets="[{
                            label: 'NGN',
                            data: charts?.yieldBreakdown?.data || [],
                            backgroundColor: ['#10b981', '#64748b', '#f59e0b'],
                            borderRadius: 8,
                        }]"
                    />
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
