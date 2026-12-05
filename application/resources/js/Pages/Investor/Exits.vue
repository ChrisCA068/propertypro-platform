<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    investments: Array,
});

const processingUuid = ref(null);

const formatCurrency = (amount, currency = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
    }).format(amount || 0);
};

const submitExitRequest = (uuid) => {
    processingUuid.value = uuid;
    router.post(
        route('investor.exits.request', uuid),
        { reason: 'Secondary market liquidity exit request' },
        {
            preserveScroll: true,
            onFinish: () => {
                processingUuid.value = null;
            },
        }
    );
};
</script>

<template>
    <Head title="Secondary Market & Investment Exits — PropertyPro" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h1 class="text-2xl font-black text-slate-900 tracking-tight">Secondary Market & Investment Exits</h1>
                <p class="text-xs text-slate-500 mt-1">
                    Request liquidity or secondary market transfer for your allotted property positions.
                </p>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-slate-900">Eligible Positions</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Allotted and active investments eligible for exit review.</p>
                </div>

                <div v-if="investments.length === 0" class="p-6 text-xs text-slate-500">
                    No allotted investments available for exit.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase font-semibold">
                            <tr>
                                <th class="px-6 py-3 text-left">Property</th>
                                <th class="px-6 py-3 text-right">Units</th>
                                <th class="px-6 py-3 text-right">Position Value</th>
                                <th class="px-6 py-3 text-left">Status</th>
                                <th class="px-6 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            <tr v-for="inv in investments" :key="inv.uuid">
                                <td class="px-6 py-3.5 font-semibold text-slate-900">{{ inv.property_title }}</td>
                                <td class="px-6 py-3.5 text-right">{{ inv.units_count }}</td>
                                <td class="px-6 py-3.5 text-right font-semibold">{{ formatCurrency(inv.total_amount, inv.currency) }}</td>
                                <td class="px-6 py-3.5 uppercase font-semibold">{{ inv.status }}</td>
                                <td class="px-6 py-3.5 text-right">
                                    <button
                                        v-if="inv.can_request_exit"
                                        type="button"
                                        :disabled="processingUuid === inv.uuid"
                                        @click="submitExitRequest(inv.uuid)"
                                        class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 disabled:opacity-50 text-white text-xs font-bold transition-colors"
                                    >
                                        {{ processingUuid === inv.uuid ? 'Submitting...' : 'Request Exit' }}
                                    </button>
                                    <span v-else class="text-slate-400">Exited</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
