<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    downlineCounts: Object,
    commissions: Object,
    earningsSummary: Array,
});
</script>

<template>
    <Head title="Affiliate Earnings & Commission Pipeline" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex justify-between items-center">
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Affiliate Agent Earnings</h2>
                <Link :href="route('withdrawals.index')" class="text-xs bg-emerald-600 text-white font-bold px-3 py-1.5 rounded-lg hover:bg-emerald-500">
                    Withdraw Balance &rarr;
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-8">
                <!-- 3-Generation Downline Metrics -->
                <div>
                    <h3 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-3">3-Generation Referral Genealogy</h3>
                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                        <div class="bg-white p-5 rounded-2xl shadow-sm border border-gray-100">
                            <span class="text-xs text-gray-400 block mb-1">Direct Referrals (Gen 1)</span>
                            <span class="text-2xl font-black text-gray-900">{{ downlineCounts.gen1 }}</span>
                        </div>
                        <div class="bg-white p-5 rounded-2xl shadow-sm border border-gray-100">
                            <span class="text-xs text-gray-400 block mb-1">Sub-Affiliates (Gen 2)</span>
                            <span class="text-2xl font-black text-gray-900">{{ downlineCounts.gen2 }}</span>
                        </div>
                        <div class="bg-white p-5 rounded-2xl shadow-sm border border-gray-100">
                            <span class="text-xs text-gray-400 block mb-1">Extended Network (Gen 3)</span>
                            <span class="text-2xl font-black text-gray-900">{{ downlineCounts.gen3 }}</span>
                        </div>
                        <div class="bg-indigo-600 text-white p-5 rounded-2xl shadow-sm">
                            <span class="text-xs text-indigo-200 block mb-1">Total Network Team</span>
                            <span class="text-2xl font-black">{{ downlineCounts.total }}</span>
                        </div>
                    </div>
                </div>

                <!-- Earnings by Currency Cards -->
                <div>
                    <h3 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-3">Commission Balances by Currency</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div
                            v-for="curr in earningsSummary"
                            :key="curr.currency"
                            class="bg-white p-5 rounded-2xl shadow-sm border border-gray-100 space-y-2"
                        >
                            <div class="flex justify-between items-center text-xs font-bold text-gray-500">
                                <span>{{ curr.currency }} Wallet</span>
                                <span class="bg-gray-100 px-2 py-0.5 rounded text-gray-700">{{ curr.symbol }}</span>
                            </div>
                            <div class="border-t border-gray-50 pt-2 flex justify-between items-baseline">
                                <span class="text-xs text-gray-400">Withdrawable:</span>
                                <span class="text-base font-black text-emerald-600">{{ Number(curr.withdrawable).toLocaleString(undefined, { minimumFractionDigits: 2 }) }}</span>
                            </div>
                            <div class="flex justify-between items-baseline text-xs">
                                <span class="text-gray-400">Pending Hold:</span>
                                <span class="font-bold text-amber-600">{{ Number(curr.pending_hold).toLocaleString(undefined, { minimumFractionDigits: 2 }) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Commission Ledger Table -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Commission History & Pipeline</h3>
                        <p class="text-xs text-gray-500">Commissions earned from 3-generation network property syndications</p>
                    </div>

                    <div v-if="commissions.data?.length > 0" class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider font-semibold border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-3">Property</th>
                                    <th class="px-6 py-3">Generation</th>
                                    <th class="px-6 py-3">Rate</th>
                                    <th class="px-6 py-3">Amount</th>
                                    <th class="px-6 py-3">Status</th>
                                    <th class="px-6 py-3">Hold Expiration</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="comm in commissions.data" :key="comm.id" class="hover:bg-gray-50">
                                    <td class="px-6 py-4 font-semibold text-gray-900">{{ comm.investment?.property?.title }}</td>
                                    <td class="px-6 py-4 font-bold text-indigo-600">Gen {{ comm.generation_depth }}</td>
                                    <td class="px-6 py-4">{{ (Number(comm.commission_rate_percent) * 100).toFixed(2) }}%</td>
                                    <td class="px-6 py-4 font-black text-gray-900">
                                        {{ comm.currency }} {{ Number(comm.commission_amount).toLocaleString() }}
                                    </td>
                                    <td class="px-6 py-4">
                                        <span
                                            :class="{
                                                'bg-emerald-100 text-emerald-800': comm.status === 'credited_to_ledger',
                                                'bg-amber-100 text-amber-800': comm.status === 'pending_hold',
                                                'bg-red-100 text-red-800': comm.status === 'forfeited',
                                            }"
                                            class="px-2.5 py-0.5 rounded-full text-xs font-semibold capitalize"
                                        >
                                            {{ comm.status.replace('_', ' ') }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-gray-500">
                                        {{ comm.hold_until ? new Date(comm.hold_until).toLocaleDateString() : 'N/A' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="text-center py-12 text-gray-400 text-xs">
                        No commissions generated yet. Invite investors and affiliate agents using your unique referral code.
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
