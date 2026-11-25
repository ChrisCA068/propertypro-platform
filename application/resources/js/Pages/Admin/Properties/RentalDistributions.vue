<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({
    property: Object,
    distributions: Object,
});

const showModal = ref(false);
const activeDistribution = ref(null);

const form = useForm({
    period_start_date: '',
    period_end_date: '',
    distribution_date: new Date().toISOString().split('T')[0],
    gross_rental_revenue: '',
    operating_expenses: '0',
    management_fees: '0',
    statutory_tax_rate: '0.1000',
    notes: '',
});

const calculatedNoi = computed(() => {
    const gross = parseFloat(form.gross_rental_revenue) || 0;
    const exp = parseFloat(form.operating_expenses) || 0;
    const fees = parseFloat(form.management_fees) || 0;
    return Math.max(0, gross - exp - fees);
});

const estimatedTax = computed(() => {
    const rate = parseFloat(form.statutory_tax_rate) || 0;
    return Math.round(calculatedNoi.value * rate * 100) / 100;
});

const estimatedNet = computed(() => {
    return Math.max(0, Math.round((calculatedNoi.value - estimatedTax.value) * 100) / 100);
});

const submitCalculation = () => {
    form.post(route('admin.properties.rental-distributions.store', props.property.uuid), {
        onSuccess: () => {
            showModal.value = false;
            form.reset();
        },
    });
};

const executeDistribution = (distribution) => {
    if (!confirm(`Are you sure you want to approve and execute dividend payouts for period ${distribution.period_start_date} to ${distribution.period_end_date}? This will credit ${distribution.settlements?.length || 0} titleholders and post balanced transactions to the financial ledger.`)) {
        return;
    }

    router.post(route('admin.rental-distributions.execute', distribution.uuid), {}, {
        preserveScroll: true,
    });
};

const formatMoney = (amount, currency = props.property.currency) => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: currency || 'NGN',
        minimumFractionDigits: 2,
    }).format(amount || 0);
};
</script>

<template>
    <Head :title="`Rental Yield Distributions — ${property.title}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2 text-xs text-gray-500 mb-1">
                        <Link :href="route('admin.properties.index')" class="hover:underline">Properties</Link>
                        <span>&rsaquo;</span>
                        <Link :href="route('admin.properties.edit', property.uuid)" class="hover:underline">{{ property.title }}</Link>
                        <span>&rsaquo;</span>
                        <span class="text-gray-900 font-semibold">Rental Distributions</span>
                    </div>
                    <h2 class="font-bold text-xl text-gray-900 leading-tight">Periodic Rental Yield & Dividend Console</h2>
                </div>
                <div class="flex items-center gap-3">
                    <button
                        @click="showModal = true"
                        class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl shadow-sm transition"
                    >
                        + Stage New Rental Dividend
                    </button>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <!-- Property Overview Summary -->
                <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 flex flex-wrap gap-6 justify-between items-center">
                    <div>
                        <div class="text-xs uppercase tracking-wider text-gray-400 font-bold mb-1">Asset Portfolio</div>
                        <h3 class="text-lg font-black text-gray-900">{{ property.title }}</h3>
                        <p class="text-xs text-gray-500">{{ property.location_address }}, {{ property.location_city }}, {{ property.location_state }}</p>
                    </div>

                    <div class="flex flex-wrap gap-6 items-center">
                        <div class="text-center px-4 py-2 bg-gray-50 rounded-xl border border-gray-100">
                            <div class="text-[10px] uppercase font-bold text-gray-400">Total Legal Ownership</div>
                            <div class="text-sm font-black text-gray-900">{{ property.allocated_legal_ownership_percent }}%</div>
                        </div>
                        <div class="text-center px-4 py-2 bg-gray-50 rounded-xl border border-gray-100">
                            <div class="text-[10px] uppercase font-bold text-gray-400">Confirmed Titleholders</div>
                            <div class="text-sm font-black text-indigo-600">{{ property.ownership_records?.length || 0 }} Investors</div>
                        </div>
                        <div class="text-center px-4 py-2 bg-gray-50 rounded-xl border border-gray-100">
                            <div class="text-[10px] uppercase font-bold text-gray-400">Total Asset Value</div>
                            <div class="text-sm font-black text-emerald-600">{{ formatMoney(property.price_total) }}</div>
                        </div>
                    </div>
                </div>

                <!-- Distributions History Table -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100 flex justify-between items-center">
                        <div>
                            <h3 class="font-bold text-base text-gray-900">Rental Dividend History</h3>
                            <p class="text-xs text-gray-500">Calculated Net Operating Income (NOI), statutory Withholding Tax (WHT), and net distributed dividends</p>
                        </div>
                    </div>

                    <div v-if="distributions.data && distributions.data.length > 0" class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-gray-50 text-gray-500 border-b border-gray-100">
                                    <th class="p-4 font-bold">Rental Period</th>
                                    <th class="p-4 font-bold">Gross Revenue</th>
                                    <th class="p-4 font-bold">Expenses & Fees</th>
                                    <th class="p-4 font-bold">Net Operating Income (NOI)</th>
                                    <th class="p-4 font-bold">Statutory WHT (10%)</th>
                                    <th class="p-4 font-bold">Net Dividends</th>
                                    <th class="p-4 font-bold">Status</th>
                                    <th class="p-4 font-bold text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <template v-for="dist in distributions.data" :key="dist.id">
                                    <tr class="hover:bg-gray-50/50 transition">
                                        <td class="p-4 font-medium text-gray-900">
                                            {{ dist.period_start_date }} &rarr; {{ dist.period_end_date }}
                                            <div class="text-[10px] text-gray-400">Payout Date: {{ dist.distribution_date }}</div>
                                        </td>
                                        <td class="p-4 font-semibold text-gray-900">{{ formatMoney(dist.gross_rental_revenue, dist.currency) }}</td>
                                        <td class="p-4 text-rose-600">
                                            -{{ formatMoney(parseFloat(dist.operating_expenses) + parseFloat(dist.management_fees), dist.currency) }}
                                        </td>
                                        <td class="p-4 font-bold text-indigo-600">{{ formatMoney(dist.net_operating_income, dist.currency) }}</td>
                                        <td class="p-4 text-amber-600">-{{ formatMoney(dist.total_tax_withheld, dist.currency) }}</td>
                                        <td class="p-4 font-black text-emerald-600">{{ formatMoney(dist.net_distributable_dividends, dist.currency) }}</td>
                                        <td class="p-4">
                                            <span
                                                class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase"
                                                :class="{
                                                    'bg-emerald-50 text-emerald-700': dist.status === 'distributed',
                                                    'bg-amber-50 text-amber-700': dist.status === 'calculated',
                                                    'bg-blue-50 text-blue-700': dist.status === 'approved',
                                                    'bg-gray-100 text-gray-700': dist.status === 'draft',
                                                }"
                                            >
                                                {{ dist.status }}
                                            </span>
                                        </td>
                                        <td class="p-4 text-right space-x-2">
                                            <button
                                                @click="activeDistribution = activeDistribution?.id === dist.id ? null : dist"
                                                class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-xs font-semibold"
                                            >
                                                {{ activeDistribution?.id === dist.id ? 'Hide Details' : 'View Settlements (' + (dist.settlements?.length || 0) + ')' }}
                                            </button>
                                            <button
                                                v-if="dist.status === 'calculated' || dist.status === 'approved'"
                                                @click="executeDistribution(dist)"
                                                class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold shadow-sm"
                                            >
                                                Execute Payout &rarr;
                                            </button>
                                        </td>
                                    </tr>

                                    <!-- Expandable Settlements Sub-table -->
                                    <tr v-if="activeDistribution?.id === dist.id" class="bg-gray-50/80">
                                        <td colspan="8" class="p-6">
                                            <div class="bg-white rounded-xl p-4 border border-gray-200 space-y-4">
                                                <div class="flex justify-between items-center">
                                                    <h4 class="font-bold text-xs uppercase text-gray-700">Itemized Investor Settlements</h4>
                                                    <span class="text-xs text-gray-500">{{ dist.settlements?.length || 0 }} Titleholders Credited</span>
                                                </div>

                                                <table class="w-full text-left text-xs">
                                                    <thead>
                                                        <tr class="text-gray-400 border-b border-gray-100 text-[10px] uppercase">
                                                            <th class="py-2">Investor</th>
                                                            <th class="py-2">Ownership %</th>
                                                            <th class="py-2">Gross Share</th>
                                                            <th class="py-2">WHT (10%)</th>
                                                            <th class="py-2">Net Payable</th>
                                                            <th class="py-2">Crediting Status</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-gray-100">
                                                        <tr v-for="settle in dist.settlements" :key="settle.id">
                                                            <td class="py-2.5 font-medium text-gray-900">
                                                                {{ settle.user?.name || 'Investor #' + settle.user_id }}
                                                                <div class="text-[10px] text-gray-400">{{ settle.user?.email }}</div>
                                                            </td>
                                                            <td class="py-2.5 text-gray-700">{{ settle.ownership_percentage }}%</td>
                                                            <td class="py-2.5 text-gray-900 font-semibold">{{ formatMoney(settle.gross_dividend, dist.currency) }}</td>
                                                            <td class="py-2.5 text-rose-500">-{{ formatMoney(settle.withholding_tax, dist.currency) }}</td>
                                                            <td class="py-2.5 text-emerald-600 font-black">{{ formatMoney(settle.net_dividend_payable, dist.currency) }}</td>
                                                            <td class="py-2.5">
                                                                <span
                                                                    class="px-2 py-0.5 rounded text-[10px] font-bold uppercase"
                                                                    :class="settle.status === 'credited' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'"
                                                                >
                                                                    {{ settle.status }}
                                                                </span>
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="p-12 text-center text-gray-400 text-xs">
                        No rental dividend distributions staged yet for this property asset. Click "Stage New Rental Dividend" above to initiate a payout calculation.
                    </div>
                </div>
            </div>
        </div>

        <!-- Stage Rental Dividend Modal -->
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/50 backdrop-blur-sm">
            <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-xl border border-gray-100 space-y-6">
                <div>
                    <h3 class="font-bold text-base text-gray-900">Stage Periodic Rental Dividend</h3>
                    <p class="text-xs text-gray-500 mt-1">
                        {{ property.title }} &bull; {{ property.ownership_records?.length || 0 }} Confirmed Titleholders ({{ property.allocated_legal_ownership_percent }}% Allocated)
                    </p>
                </div>

                <form @submit.prevent="submitCalculation" class="space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">Period Start Date *</label>
                            <input
                                v-model="form.period_start_date"
                                type="date"
                                required
                                class="w-full text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">Period End Date *</label>
                            <input
                                v-model="form.period_end_date"
                                type="date"
                                required
                                class="w-full text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-gray-700 uppercase mb-1">Gross Revenue ({{ property.currency }}) *</label>
                            <input
                                v-model="form.gross_rental_revenue"
                                type="number"
                                step="0.01"
                                required
                                placeholder="5,000,000"
                                class="w-full text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-gray-700 uppercase mb-1">Operating Expenses</label>
                            <input
                                v-model="form.operating_expenses"
                                type="number"
                                step="0.01"
                                placeholder="0.00"
                                class="w-full text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-gray-700 uppercase mb-1">Management Fees</label>
                            <input
                                v-model="form.management_fees"
                                type="number"
                                step="0.01"
                                placeholder="0.00"
                                class="w-full text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                            />
                        </div>
                    </div>

                    <!-- Live Calculation Preview Card -->
                    <div class="bg-indigo-50/60 p-4 rounded-xl border border-indigo-100 flex justify-between items-center text-xs">
                        <div>
                            <div class="font-bold text-gray-900">Net Operating Income (NOI)</div>
                            <div class="text-[10px] text-gray-500">Gross Revenue minus Expenses & Fees</div>
                        </div>
                        <div class="text-right">
                            <div class="font-black text-indigo-700 text-sm">{{ formatMoney(calculatedNoi) }}</div>
                            <div class="text-[10px] text-gray-500">
                                Less 10% WHT: <span class="text-rose-600">-{{ formatMoney(estimatedTax) }}</span> &bull; Net: <span class="text-emerald-600 font-bold">{{ formatMoney(estimatedNet) }}</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">Distribution Notes</label>
                        <textarea
                            v-model="form.notes"
                            rows="2"
                            placeholder="Add commentary on occupancy, tenant renewals, or maintenance deductions..."
                            class="w-full text-xs border-gray-200 rounded-xl py-2 px-3 focus:ring-indigo-500 focus:border-indigo-500"
                        ></textarea>
                    </div>

                    <div class="flex justify-end gap-3 pt-4 border-t border-gray-100">
                        <button
                            type="button"
                            @click="showModal = false"
                            class="px-4 py-2 text-xs font-semibold text-gray-600 hover:bg-gray-100 rounded-xl"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing || calculatedNoi <= 0"
                            class="px-5 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-sm disabled:opacity-50"
                        >
                            {{ form.processing ? 'Calculating...' : 'Stage Dividend Calculations' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
