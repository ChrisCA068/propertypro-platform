<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    investments: Array,
    wallets: Array,
    exitSettlements: Array,
});
</script>

<template>
    <Head title="Investor Portfolio & Wallets" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex justify-between items-center">
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">My Investment Portfolio</h2>
                <div class="flex space-x-3">
                    <Link :href="route('investor.ownership.index')" class="text-xs bg-emerald-600 text-white font-bold px-3 py-1.5 rounded-lg hover:bg-emerald-500">
                        📜 Legal Ownership Register
                    </Link>
                    <Link :href="route('properties.index')" class="text-xs bg-indigo-600 text-white font-bold px-3 py-1.5 rounded-lg hover:bg-indigo-500">
                        Explore Opportunities
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-8">
                <!-- Multi-Currency Wallet Balances -->
                <div>
                    <h3 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-3">Multi-Currency Wallet Balances</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div
                            v-for="wallet in wallets"
                            :key="wallet.currency"
                            class="bg-white p-5 rounded-2xl shadow-sm border border-gray-100 flex items-center justify-between"
                        >
                            <div>
                                <span class="text-xs font-bold text-gray-500 block mb-1">{{ wallet.name }}</span>
                                <span class="text-xl font-black text-gray-900">
                                    {{ wallet.symbol }} {{ Number(wallet.balance).toLocaleString(undefined, { minimumFractionDigits: 2 }) }}
                                </span>
                            </div>
                            <span class="text-xs font-mono font-bold px-2 py-1 bg-gray-100 text-gray-600 rounded">
                                {{ wallet.currency }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Active Investments Table -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100 flex justify-between items-center">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">Property Investments</h3>
                            <p class="text-xs text-gray-500">Your fractional units and whole property holdings</p>
                        </div>
                    </div>

                    <div v-if="investments.length > 0" class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider font-semibold border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-3">Property</th>
                                    <th class="px-6 py-3">Units Held</th>
                                    <th class="px-6 py-3">Total Investment</th>
                                    <th class="px-6 py-3">Status</th>
                                    <th class="px-6 py-3">Allotted Date</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="inv in investments" :key="inv.id" class="hover:bg-gray-50 transition">
                                    <td class="px-6 py-4 font-semibold text-gray-900">{{ inv.property?.title }}</td>
                                    <td class="px-6 py-4">{{ inv.units_count }}</td>
                                    <td class="px-6 py-4 font-bold text-gray-900">
                                        {{ inv.currency }} {{ Number(inv.total_amount).toLocaleString() }}
                                    </td>
                                    <td class="px-6 py-4">
                                        <span
                                            :class="{
                                                'bg-emerald-100 text-emerald-800': inv.status === 'allotted' || inv.status === 'active',
                                                'bg-amber-100 text-amber-800': inv.status === 'pending_payment' || inv.status === 'escrow_held',
                                                'bg-indigo-100 text-indigo-800': inv.status === 'exited',
                                            }"
                                            class="px-2.5 py-0.5 rounded-full text-xs font-semibold capitalize"
                                        >
                                            {{ inv.status.replace('_', ' ') }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-gray-500">
                                        {{ inv.allotted_at ? new Date(inv.allotted_at).toLocaleDateString() : 'Pending Clearance' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="text-center py-12 text-gray-400 text-xs">
                        No property investments recorded yet.
                    </div>
                </div>

                <!-- Capital Gain Exit Proceeds History -->
                <div v-if="exitSettlements.length > 0" class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100">
                        <h3 class="text-base font-bold text-gray-900">Realized Capital Gain Exit Proceeds</h3>
                        <p class="text-xs text-gray-500">Net proceeds realized from liquidated property positions credited to your wallets</p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider font-semibold border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-3">Property</th>
                                    <th class="px-6 py-3">Acquisition Cost</th>
                                    <th class="px-6 py-3">Ownership Share</th>
                                    <th class="px-6 py-3">Net Proceeds Payable</th>
                                    <th class="px-6 py-3">Settlement Date</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="exit in exitSettlements" :key="exit.id">
                                    <td class="px-6 py-4 font-semibold text-gray-900">{{ exit.property_exit?.property?.title }}</td>
                                    <td class="px-6 py-4 text-gray-500">{{ exit.currency }} {{ Number(exit.acquisition_amount).toLocaleString() }}</td>
                                    <td class="px-6 py-4 font-mono">{{ (Number(exit.ownership_percentage) * 100).toFixed(2) }}%</td>
                                    <td class="px-6 py-4 font-black text-emerald-600">
                                        {{ exit.currency }} {{ Number(exit.net_proceeds_payable).toLocaleString() }}
                                    </td>
                                    <td class="px-6 py-4 text-gray-500">{{ new Date(exit.settled_at).toLocaleDateString() }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
