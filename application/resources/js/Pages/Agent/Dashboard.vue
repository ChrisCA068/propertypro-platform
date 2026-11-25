<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    downlineCounts: Object,
    earningsSummary: Array,
    recentCommissions: Array,
    agentProfile: Object,
    referralCode: String,
});

const copied = ref(false);

const formatPrice = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', { style: 'currency', currency: curr, maximumFractionDigits: 0 }).format(val || 0);
};

const copyReferralLink = () => {
    const link = `${window.location.origin}/register?ref=${props.referralCode}`;
    navigator.clipboard.writeText(link).then(() => {
        copied.value = true;
        setTimeout(() => copied.value = false, 2500);
    });
};
</script>

<template>
    <Head title="Agent Partner & Affiliate Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Agent Partner Console</h1>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            Licensed Agency Partner
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 mt-1">Multi-generation network genealogy, commission pipeline, and syndication referrals.</p>
                </div>

                <div class="flex items-center gap-3">
                    <Link
                        :href="route('withdrawals.index')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition-all shadow-sm shadow-emerald-600/20"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        Withdraw Commissions
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- Referral Tooling Card -->
                <div class="bg-gradient-to-r from-slate-900 via-brand-900 to-blue-950 rounded-3xl p-6 sm:p-8 text-white shadow-lg border border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-6">
                    <div class="space-y-2 max-w-xl">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-500/20 text-blue-300 border border-blue-500/30">
                            Affiliate Invitation Engine
                        </span>
                        <h2 class="text-xl sm:text-2xl font-bold tracking-tight">
                            Your Unique Investor Referral Link
                        </h2>
                        <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                            Share your link with prospective property investors. Earn 5% on Generation 1 direct referrals, 3% on Generation 2 sub-affiliates, and 1% on Generation 3 extended network allocations.
                        </p>
                    </div>

                    <div class="space-y-2 shrink-0">
                        <div class="flex items-center gap-2 bg-slate-950/70 p-1.5 rounded-2xl border border-slate-800">
                            <input
                                type="text"
                                readonly
                                :value="referralCode"
                                class="bg-transparent border-0 text-white font-mono font-bold text-sm px-3 focus:ring-0 w-36 text-center select-all"
                            />
                            <button
                                type="button"
                                @click="copyReferralLink"
                                class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-all shadow-sm flex items-center gap-1.5"
                            >
                                <svg v-if="!copied" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3" />
                                </svg>
                                <span>{{ copied ? 'Link Copied!' : 'Copy Link' }}</span>
                            </button>
                        </div>
                        <p class="text-[10px] text-slate-400 text-center">Auto-binds referred investors upon registration</p>
                    </div>
                </div>

                <!-- 3-Generation Genealogy Network Metrics -->
                <div class="space-y-4">
                    <h3 class="text-base font-bold text-slate-900">3-Generation Referral Genealogy</h3>
                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-5">
                        <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400 block mb-1">Direct (Gen 1)</span>
                            <span class="text-3xl font-extrabold text-slate-900 font-mono">{{ downlineCounts.gen1 }}</span>
                            <span class="text-[11px] text-slate-500 block mt-2">5.0% Commission Rate</span>
                        </div>
                        <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400 block mb-1">Sub-Affiliates (Gen 2)</span>
                            <span class="text-3xl font-extrabold text-slate-900 font-mono">{{ downlineCounts.gen2 }}</span>
                            <span class="text-[11px] text-slate-500 block mt-2">3.0% Commission Rate</span>
                        </div>
                        <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400 block mb-1">Network (Gen 3)</span>
                            <span class="text-3xl font-extrabold text-slate-900 font-mono">{{ downlineCounts.gen3 }}</span>
                            <span class="text-[11px] text-slate-500 block mt-2">1.0% Commission Rate</span>
                        </div>
                        <div class="bg-blue-600 text-white p-6 rounded-2xl shadow-md shadow-blue-500/20">
                            <span class="text-xs font-bold uppercase tracking-wider text-blue-200 block mb-1">Total Team Size</span>
                            <span class="text-3xl font-extrabold font-mono">{{ downlineCounts.total }}</span>
                            <span class="text-[11px] text-blue-100 block mt-2">Active Downline Investors</span>
                        </div>
                    </div>
                </div>

                <!-- Commission Balances by Currency -->
                <div class="space-y-4">
                    <h3 class="text-base font-bold text-slate-900">Commission Balances & Holding Pipeline</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                        <div
                            v-for="curr in earningsSummary"
                            :key="curr.currency"
                            class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm space-y-4"
                        >
                            <div class="flex justify-between items-center text-xs font-bold">
                                <span class="text-slate-800">{{ curr.currency }} Wallet</span>
                                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-mono">{{ curr.symbol }}</span>
                            </div>

                            <div>
                                <span class="text-xs text-slate-400 uppercase font-semibold block mb-0.5">Withdrawable</span>
                                <span class="text-2xl font-black text-slate-900 font-mono">
                                    {{ formatPrice(curr.withdrawable, curr.currency) }}
                                </span>
                            </div>

                            <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                                <span class="text-slate-500">In 30-Day Holding</span>
                                <span class="font-bold text-amber-600 font-mono">{{ formatPrice(curr.pending_hold, curr.currency) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Commission Pipeline Table -->
                <div class="space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">Commission Earnings Activity</h3>
                            <p class="text-xs text-slate-500">Real-time commission allotments from downline property investments</p>
                        </div>
                        <Link :href="route('agent.earnings')" class="text-xs font-bold text-blue-600 hover:text-blue-500">
                            Full Earnings Ledger &rarr;
                        </Link>
                    </div>

                    <div v-if="recentCommissions?.length > 0" class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden divide-y divide-slate-100">
                        <div
                            v-for="comm in recentCommissions"
                            :key="comm.id"
                            class="p-4 flex items-center justify-between gap-4 hover:bg-slate-50 transition-colors"
                        >
                            <div class="space-y-1">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold text-slate-900">
                                        {{ comm.investment?.property?.title || 'Property Syndication' }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                        Gen {{ comm.generation_level }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500">Referred: {{ comm.investor?.name || 'Investor' }}</p>
                            </div>

                            <div class="text-right">
                                <span class="text-sm font-extrabold text-emerald-600 font-mono block">
                                    +{{ formatPrice(comm.commission_amount, comm.currency) }}
                                </span>
                                <span class="text-[10px] text-slate-400 capitalize">{{ comm.status }}</span>
                            </div>
                        </div>
                    </div>

                    <div v-else class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center space-y-2">
                        <p class="text-xs font-semibold text-slate-600">No commissions recorded yet</p>
                        <p class="text-[11px] text-slate-400">Share your referral link above to earn commissions as your network purchases fractional property units.</p>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
