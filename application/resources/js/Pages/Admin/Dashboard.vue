<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import GlassChart from '@/Components/Charts/GlassChart.vue';

defineProps({
    metrics: Object,
    actionQueue: Object,
    recentProperties: Array,
    recentAuditLogs: Array,
    isSuperAdmin: Boolean,
    charts: {
        type: Object,
        default: () => ({}),
    },
});

const formatPrice = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', { style: 'currency', currency: curr, maximumFractionDigits: 0 }).format(val || 0);
};

const formatDate = (dateStr) => {
    if (!dateStr) return '';
    return new Date(dateStr).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
};
</script>

<template>
    <Head title="Platform Operations & Executive Governance" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Executive Management Console</h1>
                        <span v-if="isSuperAdmin" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                            Super Admin Clearance
                        </span>
                        <span v-else class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                            Operations Desk
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 mt-1">Platform liquidity, asset investment pipelines, legal clearances, and double-entry settlements.</p>
                </div>

                <div class="flex items-center gap-3">
                    <Link
                        v-if="isSuperAdmin"
                        :href="route('admin.configurations.index')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition-all shadow-sm"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                        </svg>
                        Financial Policies
                    </Link>

                    <Link
                        :href="route('admin.properties.create')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-all shadow-sm shadow-blue-500/20"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Catalog Asset
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- 4 Executive KPI Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                    <!-- Total AUM -->
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm shadow-slate-100 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Platform AUM</span>
                            <div class="h-9 w-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                </svg>
                            </div>
                        </div>
                        <div class="mt-4">
                            <span class="text-2xl sm:text-3xl font-extrabold text-slate-900 font-mono tracking-tight">
                                {{ formatPrice(metrics.total_aum) }}
                            </span>
                        </div>
                        <div class="mt-3 flex items-center justify-between text-xs text-slate-500 pt-3 border-t border-slate-100">
                            <span>Cataloged Assets</span>
                            <span class="font-bold text-slate-700 font-mono">{{ metrics.properties_count }} Total Properties</span>
                        </div>
                    </div>

                    <!-- Rental Yields Disbursed -->
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm shadow-slate-100 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Rental Yields Disbursed</span>
                            <div class="h-9 w-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                        </div>
                        <div class="mt-4">
                            <span class="text-2xl sm:text-3xl font-extrabold text-emerald-600 font-mono tracking-tight">
                                {{ formatPrice(metrics.total_dividends_disbursed) }}
                            </span>
                        </div>
                        <div class="mt-3 flex items-center justify-between text-xs text-slate-500 pt-3 border-t border-slate-100">
                            <span>Ledger Settled</span>
                            <span class="font-bold text-slate-700">100% WHT Remitted</span>
                        </div>
                    </div>

                    <!-- Active Properties -->
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm shadow-slate-100 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Active Cleared Assets</span>
                            <div class="h-9 w-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                </svg>
                            </div>
                        </div>
                        <div class="mt-4">
                            <span class="text-2xl sm:text-3xl font-extrabold text-slate-900 font-mono tracking-tight">
                                {{ metrics.active_properties_count }} Active
                            </span>
                        </div>
                        <div class="mt-3 flex items-center justify-between text-xs text-slate-500 pt-3 border-t border-slate-100">
                            <span>Investment Ready</span>
                            <Link :href="route('admin.properties.index')" class="text-blue-600 font-bold hover:text-blue-500">
                                Catalog &rarr;
                            </Link>
                        </div>
                    </div>

                    <!-- Registered Network -->
                    <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm shadow-slate-100 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Network Community</span>
                            <div class="h-9 w-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                                </svg>
                            </div>
                        </div>
                        <div class="mt-4">
                            <span class="text-2xl sm:text-3xl font-extrabold text-slate-900 font-mono tracking-tight">
                                {{ metrics.investors_count + metrics.agents_count }} Total
                            </span>
                        </div>
                        <div class="mt-3 flex items-center justify-between text-xs text-slate-500 pt-3 border-t border-slate-100">
                            <span>{{ metrics.investors_count }} Investors</span>
                            <span class="font-bold text-slate-700">{{ metrics.agents_count }} Agents</span>
                        </div>
                    </div>
                </div>

                <!-- Operational Action Matrix -->
                <div class="space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">Operational Action Matrix</h3>
                            <p class="text-xs text-slate-500">Real-time queue of transactions, sign-offs, and verifications requiring administrative action</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                        <!-- 1. Offline Payments -->
                        <Link
                            :href="route('admin.payments.index')"
                            class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm hover:border-blue-500 hover:shadow-md transition-all flex items-center justify-between group"
                        >
                            <div class="flex items-center gap-4">
                                <div class="h-11 w-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center group-hover:bg-blue-600 group-hover:text-white transition-colors">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900 group-hover:text-blue-600 transition-colors">Offline Wire Transfers</h4>
                                    <p class="text-[11px] text-slate-500">Remittance verification & allotment</p>
                                </div>
                            </div>
                            <span :class="actionQueue.pending_payments > 0 ? 'bg-amber-100 text-amber-800 font-bold' : 'bg-slate-100 text-slate-500'" class="px-2.5 py-1 rounded-full text-xs font-mono">
                                {{ actionQueue.pending_payments }}
                            </span>
                        </Link>

                        <!-- 2. Withdrawals Desk -->
                        <Link
                            :href="route('admin.withdrawals.index')"
                            class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm hover:border-blue-500 hover:shadow-md transition-all flex items-center justify-between group"
                        >
                            <div class="flex items-center gap-4">
                                <div class="h-11 w-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center group-hover:bg-emerald-600 group-hover:text-white transition-colors">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900 group-hover:text-blue-600 transition-colors">Withdrawal Requests</h4>
                                    <p class="text-[11px] text-slate-500">Liquidity disbursement approvals</p>
                                </div>
                            </div>
                            <span :class="actionQueue.pending_withdrawals > 0 ? 'bg-amber-100 text-amber-800 font-bold' : 'bg-slate-100 text-slate-500'" class="px-2.5 py-1 rounded-full text-xs font-mono">
                                {{ actionQueue.pending_withdrawals }}
                            </span>
                        </Link>

                        <!-- 3. Legal Title Clearance -->
                        <Link
                            :href="route('admin.legal.clearance.index')"
                            class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm hover:border-blue-500 hover:shadow-md transition-all flex items-center justify-between group"
                        >
                            <div class="flex items-center gap-4">
                                <div class="h-11 w-11 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center group-hover:bg-indigo-600 group-hover:text-white transition-colors">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900 group-hover:text-blue-600 transition-colors">Legal Due Diligence</h4>
                                    <p class="text-[11px] text-slate-500">C of O & title sign-offs</p>
                                </div>
                            </div>
                            <span :class="actionQueue.pending_legal_clearance > 0 ? 'bg-rose-100 text-rose-800 font-bold' : 'bg-slate-100 text-slate-500'" class="px-2.5 py-1 rounded-full text-xs font-mono">
                                {{ actionQueue.pending_legal_clearance }}
                            </span>
                        </Link>

                        <!-- 4. Staged Rental Distributions (Phase 3.2) -->
                        <Link
                            :href="route('admin.properties.index')"
                            class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm hover:border-blue-500 hover:shadow-md transition-all flex items-center justify-between group"
                        >
                            <div class="flex items-center gap-4">
                                <div class="h-11 w-11 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center group-hover:bg-purple-600 group-hover:text-white transition-colors">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900 group-hover:text-blue-600 transition-colors">Staged Rental Yields</h4>
                                    <p class="text-[11px] text-slate-500">Payout executions ready</p>
                                </div>
                            </div>
                            <span :class="actionQueue.staged_distributions > 0 ? 'bg-purple-100 text-purple-800 font-bold' : 'bg-slate-100 text-slate-500'" class="px-2.5 py-1 rounded-full text-xs font-mono">
                                {{ actionQueue.staged_distributions }}
                            </span>
                        </Link>

                        <!-- 5. Inspections Desk -->
                        <Link
                            :href="route('admin.inspections.index')"
                            class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm hover:border-blue-500 hover:shadow-md transition-all flex items-center justify-between group"
                        >
                            <div class="flex items-center gap-4">
                                <div class="h-11 w-11 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center group-hover:bg-amber-600 group-hover:text-white transition-colors">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900 group-hover:text-blue-600 transition-colors">Site Inspections</h4>
                                    <p class="text-[11px] text-slate-500">Guide assignments & confirmations</p>
                                </div>
                            </div>
                            <span :class="actionQueue.pending_inspections > 0 ? 'bg-amber-100 text-amber-800 font-bold' : 'bg-slate-100 text-slate-500'" class="px-2.5 py-1 rounded-full text-xs font-mono">
                                {{ actionQueue.pending_inspections }}
                            </span>
                        </Link>

                        <!-- 6. Agent Accreditations -->
                        <Link
                            :href="route('admin.agents.index')"
                            class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm hover:border-blue-500 hover:shadow-md transition-all flex items-center justify-between group"
                        >
                            <div class="flex items-center gap-4">
                                <div class="h-11 w-11 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center group-hover:bg-teal-600 group-hover:text-white transition-colors">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900 group-hover:text-blue-600 transition-colors">Agent Reviews</h4>
                                    <p class="text-[11px] text-slate-500">License & agency credentialing</p>
                                </div>
                            </div>
                            <span :class="actionQueue.pending_agent_reviews > 0 ? 'bg-teal-100 text-teal-800 font-bold' : 'bg-slate-100 text-slate-500'" class="px-2.5 py-1 rounded-full text-xs font-mono">
                                {{ actionQueue.pending_agent_reviews }}
                            </span>
                        </Link>

                        <!-- 7. Overdue Instalments Monitor -->
                        <Link
                            :href="route('admin.payments.index', { tab: 'instalments', instalment_status: 'overdue' })"
                            class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm hover:border-blue-500 hover:shadow-md transition-all flex items-center justify-between group"
                        >
                            <div class="flex items-center gap-4">
                                <div class="h-11 w-11 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center group-hover:bg-rose-600 group-hover:text-white transition-colors">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900 group-hover:text-blue-600 transition-colors">Overdue Instalments</h4>
                                    <p class="text-[11px] text-slate-500">Schedule balances &amp; arrears</p>
                                </div>
                            </div>
                            <span :class="actionQueue.overdue_instalments > 0 ? 'bg-rose-100 text-rose-800 font-bold' : 'bg-slate-100 text-slate-500'" class="px-2.5 py-1 rounded-full text-xs font-mono">
                                {{ actionQueue.overdue_instalments }}
                            </span>
                        </Link>
                    </div>
                </div>

                <!-- Two Column Lower Section: Catalog Overview & Immutable Audit Trail -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <!-- Left: Recent Property Additions -->
                    <div class="space-y-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-base font-bold text-slate-900">Property Portfolio Inventory</h3>
                                <p class="text-xs text-slate-500">Asset catalog status and unit allocations</p>
                            </div>
                            <Link :href="route('admin.properties.index')" class="text-xs font-bold text-blue-600 hover:text-blue-500">
                                View Full Portfolio &rarr;
                            </Link>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden divide-y divide-slate-100">
                            <div
                                v-for="prop in recentProperties"
                                :key="prop.id"
                                class="p-4 flex items-center justify-between gap-4 hover:bg-slate-50 transition-colors"
                            >
                                <div class="space-y-1 min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-bold text-slate-900 truncate">{{ prop.title }}</span>
                                        <span
                                            :class="prop.status === 'active' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200'"
                                            class="px-2 py-0.5 rounded-full text-[10px] font-bold border capitalize"
                                        >
                                            {{ prop.status }}
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500">{{ prop.location_city }}, {{ prop.location_state }} &bull; Model: {{ prop.investment_model }}</p>
                                </div>

                                <div class="text-right shrink-0">
                                    <span class="text-xs font-extrabold text-slate-900 font-mono block">
                                        {{ formatPrice(prop.price_total, prop.currency) }}
                                    </span>
                                    <Link :href="route('admin.properties.edit', prop.uuid)" class="text-[11px] font-bold text-blue-600 hover:text-blue-500">
                                        Edit Asset &rarr;
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right: Immutable Audit Stream -->
                    <div class="space-y-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-base font-bold text-slate-900">Governance & Audit Trail</h3>
                                <p class="text-xs text-slate-500">Cryptographically verifiable immutable system records</p>
                            </div>
                            <span class="text-xs font-mono text-emerald-600 font-semibold flex items-center gap-1">
                                <span class="h-2 w-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                Live Sync
                            </span>
                        </div>

                        <div v-if="recentAuditLogs?.length > 0" class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-4 divide-y divide-slate-100">
                            <div
                                v-for="log in recentAuditLogs"
                                :key="log.id"
                                class="py-3 first:pt-1 last:pb-1 space-y-1"
                            >
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-bold text-slate-800">{{ log.action }}</span>
                                    <span class="text-[11px] text-slate-400 font-mono">{{ formatDate(log.created_at) }}</span>
                                </div>
                                <p class="text-[11px] text-slate-600">
                                    {{ log.entity_type ? `${log.entity_type.split('\\').pop()} #${log.entity_id ?? '—'}` : 'System state transition' }}
                                </p>
                                <span class="text-[10px] text-slate-400 font-mono">Actor: {{ log.user?.name || log.actor?.name || 'System Daemon' }}</span>
                            </div>
                        </div>

                        <div v-else class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center space-y-2">
                            <p class="text-xs font-semibold text-slate-600">Audit logs are securely streaming</p>
                            <p class="text-[11px] text-slate-400">All administrative interventions, double-entry ledger postings, and title signs are automatically recorded.</p>
                        </div>
                    </div>
                </div>
                <!-- Interactive Platform Analytics -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-6">
                    <GlassChart
                        type="doughnut"
                        title="Platform Composition"
                        subtitle="Investors, approved agents, and active properties"
                        :labels="charts?.platformMix?.labels || []"
                        :datasets="[{
                            label: 'Count',
                            data: charts?.platformMix?.data || [],
                            backgroundColor: ['#2563eb', '#0ea5e9', '#10b981'],
                            borderWidth: 0,
                        }]"
                    />
                    <GlassChart
                        type="bar"
                        title="Operational Action Queue"
                        subtitle="Pending reviews across KYC, agents, withdrawals, and properties"
                        :labels="charts?.actionQueue?.labels || []"
                        :datasets="[{
                            label: 'Pending Items',
                            data: charts?.actionQueue?.data || [],
                            backgroundColor: 'rgba(37, 99, 235, 0.8)',
                            borderRadius: 8,
                        }]"
                    />
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
