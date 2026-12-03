<script setup>
import { computed, ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    instalment: {
        type: Object,
        required: true,
    },
    remainingBalance: {
        type: Number,
        default: 0,
    },
});

const activeTab = ref('paystack');
const paystackLoading = ref(false);
const paystackMessage = ref('');
const paystackError = ref('');

const offlineForm = useForm({
    bank_name: '',
    account_number_last4: '',
    bank_reference: '',
    transfer_date: new Date().toISOString().split('T')[0],
    receipt_file: null,
});

const hasPendingOffline = computed(() => {
    return (props.instalment.payments || []).some((p) => p.status === 'pending_verification');
});

const isSettled = computed(() => {
    return props.instalment.effective_status === 'paid' || Number(props.remainingBalance || 0) <= 0;
});

const submitOffline = () => {
    offlineForm.post(route('investor.instalments.offline.store', props.instalment.uuid));
};

const initiatePaystack = async () => {
    paystackLoading.value = true;
    paystackMessage.value = '';
    paystackError.value = '';

    try {
        const response = await fetch(route('investor.instalments.paystack.init', props.instalment.uuid), {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
        });
        const data = await response.json();

        if (response.ok && data.status === 'success') {
            if (data.authorization_url) {
                window.location.href = data.authorization_url;
            } else {
                paystackMessage.value = `Paystack reference generated: ${data.paystack_reference}. Awaiting verified gateway confirmation.`;
            }
        } else {
            paystackError.value = data.message || 'Unable to initialize Paystack transaction.';
        }
    } catch (e) {
        paystackError.value = 'Failed to connect to Paystack payment gateway.';
    } finally {
        paystackLoading.value = false;
    }
};

const formatMoney = (val, curr = 'NGN') => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: curr || 'NGN',
        maximumFractionDigits: 2,
    }).format(Number(val || 0));
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    return new Date(dateStr).toLocaleDateString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
};
</script>

<template>
    <Head :title="`Instalment #${instalment.instalment_number} Settlement`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">
                        Instalment #{{ instalment.instalment_number }} Checkout
                    </h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Complete verified settlement for your investment instalment schedule.
                    </p>
                </div>
                <Link
                    :href="route('investor.instalments')"
                    class="text-xs font-bold text-slate-600 hover:text-slate-900"
                >
                    &larr; Back to Instalment Schedule
                </Link>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
                <FinCard title="Instalment Summary">
                    <div class="space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-100">
                            <div>
                                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">Property Asset</span>
                                <h3 class="text-lg font-bold text-slate-900 mt-0.5">
                                    {{ instalment.investment?.property?.title }}
                                </h3>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    Instalment #{{ instalment.instalment_number }} &bull; Due {{ formatDate(instalment.due_date) }}
                                </p>
                            </div>
                            <div class="sm:text-right space-y-1">
                                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">Payable Balance</span>
                                <span class="text-2xl font-black text-blue-600 font-mono block">
                                    {{ formatMoney(remainingBalance, instalment.currency) }}
                                </span>
                                <StatusBadge :status="instalment.effective_status" size="sm" />
                            </div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
                            <div class="p-3 bg-slate-50 rounded-xl">
                                <span class="text-slate-400 block text-[11px]">Scheduled Due</span>
                                <span class="font-bold text-slate-900 font-mono">{{ formatMoney(instalment.amount_due, instalment.currency) }}</span>
                            </div>
                            <div class="p-3 bg-slate-50 rounded-xl">
                                <span class="text-slate-400 block text-[11px]">Amount Paid</span>
                                <span class="font-bold text-emerald-700 font-mono">{{ formatMoney(instalment.amount_paid, instalment.currency) }}</span>
                            </div>
                            <div class="p-3 bg-slate-50 rounded-xl">
                                <span class="text-slate-400 block text-[11px]">Due Date</span>
                                <span class="font-bold text-slate-900">{{ formatDate(instalment.due_date) }}</span>
                            </div>
                            <div class="p-3 bg-slate-50 rounded-xl">
                                <span class="text-slate-400 block text-[11px]">Settled At</span>
                                <span class="font-bold text-slate-900">{{ formatDate(instalment.paid_at) }}</span>
                            </div>
                        </div>
                    </div>
                </FinCard>

                <!-- Payment Rail Selection -->
                <div v-if="isSettled" class="p-6 rounded-2xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-900">
                    <h3 class="font-bold text-sm mb-1">Instalment Settled</h3>
                    <p>This instalment has been verified, marked paid, and posted to your investment capital ledger.</p>
                </div>

                <div v-else-if="hasPendingOffline" class="p-6 rounded-2xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                    <h3 class="font-bold text-sm mb-1">Bank Transfer Pending Verification</h3>
                    <p>An offline bank transfer receipt has already been submitted for this instalment and is awaiting administrative clearance. Duplicate submissions are disabled while under review.</p>
                </div>

                <div v-else class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
                    <div class="flex border-b border-slate-200 bg-slate-50/70">
                        <button
                            type="button"
                            @click="activeTab = 'paystack'"
                            :class="[
                                activeTab === 'paystack'
                                    ? 'bg-white text-blue-700 border-b-2 border-blue-600'
                                    : 'text-slate-500 hover:text-slate-800',
                                'flex-1 py-4 px-6 text-xs font-bold uppercase tracking-wider transition'
                            ]"
                        >
                            Online Payment (Paystack)
                        </button>
                        <button
                            type="button"
                            @click="activeTab = 'offline'"
                            :class="[
                                activeTab === 'offline'
                                    ? 'bg-white text-blue-700 border-b-2 border-blue-600'
                                    : 'text-slate-500 hover:text-slate-800',
                                'flex-1 py-4 px-6 text-xs font-bold uppercase tracking-wider transition'
                            ]"
                        >
                            Offline Bank Transfer
                        </button>
                    </div>

                    <div v-if="activeTab === 'paystack'" class="p-6 sm:p-8 space-y-5">
                        <p class="text-xs text-slate-600 leading-relaxed">
                            Pay securely via Paystack card or instant bank transfer. Your instalment status updates automatically only after Paystack server-to-server verification confirms settlement of
                            <strong class="font-mono text-slate-900">{{ formatMoney(remainingBalance, instalment.currency) }}</strong>.
                        </p>

                        <div v-if="paystackMessage" class="p-4 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-900 font-semibold">
                            {{ paystackMessage }}
                        </div>
                        <div v-if="paystackError" class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 font-semibold">
                            {{ paystackError }}
                        </div>

                        <button
                            type="button"
                            @click="initiatePaystack"
                            :disabled="paystackLoading"
                            class="w-full sm:w-auto px-6 py-3 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition shadow-md shadow-blue-600/20 disabled:opacity-50"
                        >
                            {{ paystackLoading ? 'Initializing Gateway...' : `Pay ${formatMoney(remainingBalance, instalment.currency)} with Paystack` }}
                        </button>
                    </div>

                    <form v-else @submit.prevent="submitOffline" class="p-6 sm:p-8 space-y-4 text-xs">
                        <div v-if="$page.props.errors?.payment" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 font-semibold">
                            {{ $page.props.errors.payment }}
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Sending Bank Name *</label>
                                <input
                                    v-model="offlineForm.bank_name"
                                    type="text"
                                    required
                                    placeholder="e.g., GTBank, Zenith Bank"
                                    class="w-full rounded-xl border-slate-300 text-xs focus:border-blue-500 focus:ring-blue-500"
                                />
                                <p v-if="offlineForm.errors.bank_name" class="text-rose-600 mt-1">{{ offlineForm.errors.bank_name }}</p>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Account Last 4 Digits *</label>
                                <input
                                    v-model="offlineForm.account_number_last4"
                                    type="text"
                                    maxlength="4"
                                    minlength="4"
                                    required
                                    placeholder="1234"
                                    class="w-full rounded-xl border-slate-300 text-xs font-mono focus:border-blue-500 focus:ring-blue-500"
                                />
                                <p v-if="offlineForm.errors.account_number_last4" class="text-rose-600 mt-1">{{ offlineForm.errors.account_number_last4 }}</p>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Bank Transfer Reference *</label>
                                <input
                                    v-model="offlineForm.bank_reference"
                                    type="text"
                                    required
                                    placeholder="NIP / Session ID"
                                    class="w-full rounded-xl border-slate-300 text-xs font-mono focus:border-blue-500 focus:ring-blue-500"
                                />
                                <p v-if="offlineForm.errors.bank_reference" class="text-rose-600 mt-1">{{ offlineForm.errors.bank_reference }}</p>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Transfer Date *</label>
                                <input
                                    v-model="offlineForm.transfer_date"
                                    type="date"
                                    required
                                    class="w-full rounded-xl border-slate-300 text-xs focus:border-blue-500 focus:ring-blue-500"
                                />
                                <p v-if="offlineForm.errors.transfer_date" class="text-rose-600 mt-1">{{ offlineForm.errors.transfer_date }}</p>
                            </div>
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Payment Proof Receipt (PDF, JPG, PNG) *</label>
                            <input
                                type="file"
                                required
                                accept=".pdf,.jpg,.jpeg,.png"
                                @change="offlineForm.receipt_file = $event.target.files[0]"
                                class="w-full text-xs text-slate-600"
                            />
                            <p v-if="offlineForm.errors.receipt_file" class="text-rose-600 mt-1">{{ offlineForm.errors.receipt_file }}</p>
                        </div>

                        <div class="pt-2">
                            <button
                                type="submit"
                                :disabled="offlineForm.processing"
                                class="px-6 py-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition disabled:opacity-50"
                            >
                                {{ offlineForm.processing ? 'Submitting Receipt...' : 'Submit Transfer Proof for Verification' }}
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Previous Attempts for this Instalment -->
                <FinCard v-if="(instalment.payments || []).length > 0" title="Payment Attempts for This Instalment">
                    <div class="divide-y divide-slate-100 text-xs">
                        <div
                            v-for="p in instalment.payments"
                            :key="p.uuid"
                            class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2"
                        >
                            <div>
                                <span class="font-bold text-slate-900 uppercase">{{ p.method === 'paystack' ? 'Paystack' : 'Bank Transfer' }}</span>
                                <span class="font-mono text-slate-500 ml-2">{{ p.paystack_reference || p.bank_reference }}</span>
                                <p v-if="p.reviewer_notes" class="text-slate-500 mt-0.5">{{ p.reviewer_notes }}</p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="font-mono font-bold text-slate-900">{{ formatMoney(p.amount, p.currency) }}</span>
                                <StatusBadge :status="p.status" size="sm" />
                            </div>
                        </div>
                    </div>
                </FinCard>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
