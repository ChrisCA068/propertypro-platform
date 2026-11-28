<script setup>
import { ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    investment: {
        type: Object,
        required: true,
    },
});

const activeTab = ref('paystack');

const offlineForm = useForm({
    bank_name: '',
    account_number_last4: '',
    bank_reference: '',
    transfer_date: new Date().toISOString().split('T')[0],
    receipt_file: null,
});

const submitOffline = () => {
    offlineForm.post(route('payment.offline.store', props.investment.uuid));
};

const paystackLoading = ref(false);
const paystackMessage = ref('');

const initiatePaystack = async () => {
    paystackLoading.value = true;
    paystackMessage.value = '';
    try {
        const response = await fetch(route('payment.paystack.init', props.investment.uuid), {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
        });
        const data = await response.json();
        if (data.status === 'success') {
            if (data.authorization_url) {
                window.location.href = data.authorization_url;
            } else {
                paystackMessage.value = `Paystack reference generated: ${data.paystack_reference}. Clearing is simulated.`;
            }
        } else {
            paystackMessage.value = data.message || 'Payment initiation failed.';
        }
    } catch (e) {
        paystackMessage.value = 'Failed to connect to Paystack payment gateway.';
    } finally {
        paystackLoading.value = false;
    }
};

const formatMoney = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: curr || 'NGN',
        maximumFractionDigits: 2,
    }).format(val || 0);
};
</script>

<template>
    <Head title="Secure Investment Allotment & Checkout" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Secure Investment Allotment</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Select your preferred settlement rail to execute unit allotment and title certificate preparation.
                    </p>
                </div>
                <div>
                    <Link
                        v-if="investment.property?.slug"
                        :href="route('properties.show', investment.property.slug)"
                        class="text-xs font-bold text-slate-600 hover:text-slate-900"
                    >
                        &larr; Back to Property Asset
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- Multi-Stage Allotment Timeline -->
                <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm">
                    <div class="flex items-center justify-between text-xs font-bold uppercase tracking-wider text-slate-400 mb-4">
                        <span>Allotment Lifecycle</span>
                        <span class="text-blue-600 font-mono">Stage 2 of 3</span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <!-- Step 1 -->
                        <div class="flex items-center gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="h-8 w-8 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold text-xs">
                                ✓
                            </div>
                            <div>
                                <span class="text-xs font-bold text-slate-900 block">Unit Reservation</span>
                                <span class="text-[11px] text-slate-500">Allocation locked</span>
                            </div>
                        </div>

                        <!-- Step 2 -->
                        <div class="flex items-center gap-3 p-3 rounded-xl bg-blue-50/70 border border-blue-200">
                            <div class="h-8 w-8 rounded-full bg-blue-600 text-white flex items-center justify-center font-bold text-xs">
                                2
                            </div>
                            <div>
                                <span class="text-xs font-bold text-blue-900 block">Payment Settlement</span>
                                <span class="text-[11px] text-blue-700">Awaiting clearance</span>
                            </div>
                        </div>

                        <!-- Step 3 -->
                        <div class="flex items-center gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200 opacity-60">
                            <div class="h-8 w-8 rounded-full bg-slate-200 text-slate-600 flex items-center justify-center font-bold text-xs">
                                3
                            </div>
                            <div>
                                <span class="text-xs font-bold text-slate-900 block">Title Registration</span>
                                <span class="text-[11px] text-slate-500">Certificate issuance</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Order Summary Card -->
                <FinCard title="Investment Target & Allocation Summary">
                    <div class="space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-100">
                            <div>
                                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">Asset Selected</span>
                                <h3 class="text-lg font-bold text-slate-900 mt-0.5">{{ investment.property?.title }}</h3>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    {{ investment.property?.location_city }}, {{ investment.property?.location_state }}
                                </p>
                            </div>
                            <div class="sm:text-right">
                                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">Total Payable</span>
                                <span class="text-2xl font-black text-blue-600 font-mono">
                                    {{ formatMoney(investment.total_amount, investment.currency) }}
                                </span>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
                            <div class="p-3 bg-slate-50 rounded-xl">
                                <span class="text-slate-400 block text-[11px]">Units Reserved</span>
                                <span class="font-mono font-bold text-slate-900 text-sm mt-0.5 block">{{ investment.units_count }} Units</span>
                            </div>
                            <div class="p-3 bg-slate-50 rounded-xl">
                                <span class="text-slate-400 block text-[11px]">Unit Price</span>
                                <span class="font-mono font-bold text-slate-900 text-sm mt-0.5 block">
                                    {{ formatMoney(investment.unit_price, investment.currency) }}
                                </span>
                            </div>
                            <div class="p-3 bg-slate-50 rounded-xl">
                                <span class="text-slate-400 block text-[11px]">Order Reference</span>
                                <span class="font-mono font-bold text-slate-700 text-xs mt-1 block truncate">
                                    {{ investment.uuid?.substring(0, 13) }}...
                                </span>
                            </div>
                            <div class="p-3 bg-slate-50 rounded-xl">
                                <span class="text-slate-400 block text-[11px]">Reservation Status</span>
                                <div class="mt-1">
                                    <StatusBadge :status="investment.status" size="sm" />
                                </div>
                            </div>
                        </div>
                    </div>
                </FinCard>

                <!-- Payment Rails Selection Tabs -->
                <div v-if="$page.props.errors?.payment" class="p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl text-xs font-semibold">
                    {{ $page.props.errors.payment }}
                </div>

                <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
                    <div class="flex border-b border-slate-200 bg-slate-50/70 p-1.5 gap-1.5">
                        <button
                            type="button"
                            @click="activeTab = 'paystack'"
                            :class="[
                                'flex-1 py-3 px-4 rounded-2xl text-xs font-bold transition flex items-center justify-center gap-2',
                                activeTab === 'paystack'
                                    ? 'bg-white text-blue-600 shadow-sm border border-slate-200'
                                    : 'text-slate-500 hover:text-slate-800'
                            ]"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                            </svg>
                            Paystack Online Card / Bank Transfer
                        </button>

                        <button
                            type="button"
                            @click="activeTab = 'offline'"
                            :class="[
                                'flex-1 py-3 px-4 rounded-2xl text-xs font-bold transition flex items-center justify-center gap-2',
                                activeTab === 'offline'
                                    ? 'bg-white text-blue-600 shadow-sm border border-slate-200'
                                    : 'text-slate-500 hover:text-slate-800'
                            ]"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                            </svg>
                            Direct Bank Wire Transfer (Offline)
                        </button>
                    </div>

                    <div class="p-8">
                        <!-- Tab 1: Paystack Online Payment -->
                        <div v-if="activeTab === 'paystack'" class="max-w-md mx-auto text-center space-y-5 py-4">
                            <div class="h-14 w-14 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto text-2xl">
                                💳
                            </div>
                            <div class="space-y-1">
                                <h4 class="text-base font-bold text-slate-900">Instant Online Payment via Paystack</h4>
                                <p class="text-xs text-slate-500 leading-relaxed">
                                    Settle with Nigerian debit/credit card, direct bank transfer, or USSD. Your units are allotted immediately upon webhook confirmation.
                                </p>
                            </div>

                            <div v-if="paystackMessage" class="p-3 bg-blue-50 text-blue-800 border border-blue-200 rounded-xl text-xs">
                                {{ paystackMessage }}
                            </div>

                            <button
                                @click="initiatePaystack"
                                :disabled="paystackLoading"
                                class="w-full py-3.5 bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold rounded-xl transition shadow-sm shadow-blue-500/20 disabled:opacity-50"
                            >
                                {{ paystackLoading ? 'Connecting to Paystack Gateway...' : `Pay ${formatMoney(investment.total_amount, investment.currency)} Online` }}
                            </button>

                            <p class="text-[11px] text-slate-400">
                                🔒 Encrypted via 256-bit SSL. PropertyPro does not store card details.
                            </p>
                        </div>

                        <!-- Tab 2: Offline Bank Transfer -->
                        <div v-else class="space-y-6">
                            <!-- Bank Transfer Instructions Banner -->
                            <div class="bg-blue-50/70 border border-blue-200/80 p-5 rounded-2xl space-y-3">
                                <div class="flex items-center gap-2">
                                    <span class="text-base">🏛️</span>
                                    <h4 class="text-xs font-bold text-blue-900 uppercase tracking-wider">
                                        Designated Clearing Account Instructions
                                    </h4>
                                </div>
                                <p class="text-xs text-blue-800 leading-relaxed">
                                    Please wire the exact total of
                                    <strong class="font-mono font-black text-slate-900">{{ formatMoney(investment.total_amount, investment.currency) }}</strong>
                                    to our designated institutional clearing account and upload your payment receipt below.
                                </p>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 text-xs">
                                    <div class="p-3 bg-white rounded-xl border border-blue-100">
                                        <span class="text-[10px] text-slate-400 block uppercase font-bold">Bank Name</span>
                                        <span class="font-bold text-slate-900">First Bank of Nigeria / Zenith</span>
                                    </div>
                                    <div class="p-3 bg-white rounded-xl border border-blue-100">
                                        <span class="text-[10px] text-slate-400 block uppercase font-bold">Account Name</span>
                                        <span class="font-bold text-slate-900">PropertyPro Escrow Ltd</span>
                                    </div>
                                    <div class="p-3 bg-white rounded-xl border border-blue-100">
                                        <span class="text-[10px] text-slate-400 block uppercase font-bold">Narration / Memo</span>
                                        <span class="font-mono font-bold text-blue-600">{{ investment.uuid?.substring(0, 10) }}</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Wire Confirmation Submission Form -->
                            <form @submit.prevent="submitOffline" class="space-y-4">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Your Remitting Bank Name</label>
                                        <input
                                            v-model="offlineForm.bank_name"
                                            type="text"
                                            required
                                            placeholder="e.g. GTBank, Access, Zenith"
                                            class="w-full text-xs rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500"
                                        />
                                        <span v-if="offlineForm.errors.bank_name" class="text-[11px] text-rose-500 mt-1 block">{{ offlineForm.errors.bank_name }}</span>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Last 4 Digits of Sender Account</label>
                                        <input
                                            v-model="offlineForm.account_number_last4"
                                            type="text"
                                            maxlength="4"
                                            required
                                            placeholder="e.g. 4321"
                                            class="w-full text-xs rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500 font-mono"
                                        />
                                        <span v-if="offlineForm.errors.account_number_last4" class="text-[11px] text-rose-500 mt-1 block">{{ offlineForm.errors.account_number_last4 }}</span>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Bank Wire Reference / Narration</label>
                                        <input
                                            v-model="offlineForm.bank_reference"
                                            type="text"
                                            required
                                            placeholder="Transaction / Transfer Reference"
                                            class="w-full text-xs rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500 font-mono"
                                        />
                                        <span v-if="offlineForm.errors.bank_reference" class="text-[11px] text-rose-500 mt-1 block">{{ offlineForm.errors.bank_reference }}</span>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Transfer Date</label>
                                        <input
                                            v-model="offlineForm.transfer_date"
                                            type="date"
                                            required
                                            class="w-full text-xs rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500"
                                        />
                                        <span v-if="offlineForm.errors.transfer_date" class="text-[11px] text-rose-500 mt-1 block">{{ offlineForm.errors.transfer_date }}</span>
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Upload Bank Wire Receipt (PDF, PNG, JPG)</label>
                                    <input
                                        type="file"
                                        @change="offlineForm.receipt_file = $event.target.files[0]"
                                        required
                                        accept=".pdf,.png,.jpg,.jpeg"
                                        class="w-full text-xs text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 border border-slate-200 rounded-xl cursor-pointer"
                                    />
                                    <span v-if="offlineForm.errors.receipt_file" class="text-[11px] text-rose-500 mt-1 block">{{ offlineForm.errors.receipt_file }}</span>
                                </div>

                                <button
                                    type="submit"
                                    :disabled="offlineForm.processing"
                                    class="w-full py-3.5 bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold rounded-xl transition shadow-sm disabled:opacity-50"
                                >
                                    {{ offlineForm.processing ? 'Submitting Receipt...' : 'Submit Wire Receipt for Financial Verification' }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
