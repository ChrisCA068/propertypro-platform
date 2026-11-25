<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    investment: Object,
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

const initiatePaystack = async () => {
    paystackLoading.value = true;
    try {
        const response = await fetch(route('payment.paystack.init', props.investment.uuid), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
        });
        const data = await response.json();
        if (data.status === 'success') {
            alert(`Paystack initialized. Transaction Reference: ${data.paystack_reference}. Simulated webhook verification can be tested.`);
        }
    } catch (e) {
        alert('Paystack initialization error.');
    } finally {
        paystackLoading.value = false;
    }
};
</script>

<template>
    <Head title="Secure Investment Checkout" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Secure Investment Checkout</h2>
        </template>

        <div class="py-12">
            <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
                <!-- Summary Card -->
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 mb-8">
                    <div class="flex flex-wrap justify-between items-center border-b border-gray-100 pb-4 mb-4">
                        <div>
                            <span class="text-xs text-gray-400 block">Investment Target</span>
                            <h3 class="text-lg font-bold text-gray-900">{{ investment.property?.title }}</h3>
                        </div>
                        <div class="text-right">
                            <span class="text-xs text-gray-400 block">Total Due</span>
                            <span class="text-xl font-black text-indigo-600">
                                {{ investment.currency }} {{ Number(investment.total_amount).toLocaleString() }}
                            </span>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-4 text-xs text-gray-600">
                        <div><strong class="text-gray-900">Units:</strong> {{ investment.units_count }}</div>
                        <div><strong class="text-gray-900">Unit Price:</strong> {{ investment.currency }} {{ Number(investment.unit_price).toLocaleString() }}</div>
                        <div><strong class="text-gray-900">Status:</strong> <span class="capitalize text-amber-600 font-bold">{{ investment.status }}</span></div>
                    </div>
                </div>

                <!-- Payment Rails Selection -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="flex border-b border-gray-200 bg-gray-50">
                        <button
                            @click="activeTab = 'paystack'"
                            :class="activeTab === 'paystack' ? 'border-b-2 border-indigo-600 bg-white font-bold text-indigo-600' : 'text-gray-500'"
                            class="flex-1 py-4 text-center text-sm transition"
                        >
                            Paystack Online Payment
                        </button>
                        <button
                            @click="activeTab = 'offline'"
                            :class="activeTab === 'offline' ? 'border-b-2 border-indigo-600 bg-white font-bold text-indigo-600' : 'text-gray-500'"
                            class="flex-1 py-4 text-center text-sm transition"
                        >
                            Offline Bank Transfer
                        </button>
                    </div>

                    <div class="p-8">
                        <!-- Tab 1: Paystack -->
                        <div v-if="activeTab === 'paystack'" class="text-center py-6 space-y-4">
                            <div class="max-w-md mx-auto">
                                <h4 class="text-base font-bold text-gray-900 mb-1">Instant Online Card or Bank Payment</h4>
                                <p class="text-xs text-gray-500 mb-6">Pay securely via Paystack. Your units will be allotted automatically upon transaction confirmation.</p>

                                <button
                                    @click="initiatePaystack"
                                    :disabled="paystackLoading"
                                    class="w-full py-3.5 bg-emerald-600 text-white text-sm font-bold rounded-xl hover:bg-emerald-500 transition shadow-sm"
                                >
                                    {{ paystackLoading ? 'Connecting to Paystack...' : 'Pay with Paystack' }}
                                </button>
                            </div>
                        </div>

                        <!-- Tab 2: Offline Bank Transfer -->
                        <div v-else class="space-y-6">
                            <div class="bg-blue-50 p-4 rounded-xl text-xs text-blue-900 border border-blue-100">
                                <strong>Direct Bank Transfer Instructions:</strong> Please wire the exact amount of
                                <strong class="underline">{{ investment.currency }} {{ Number(investment.total_amount).toLocaleString() }}</strong>
                                to our designated clearing account and upload your wire confirmation receipt below.
                            </div>

                            <form @submit.prevent="submitOffline" class="space-y-4">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Your Remitting Bank Name</label>
                                        <input v-model="offlineForm.bank_name" type="text" required placeholder="e.g. Chase, Zenith, Barclays" class="w-full text-xs rounded-lg border-gray-300" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Last 4 Digits of Sender Account</label>
                                        <input v-model="offlineForm.account_number_last4" type="text" maxlength="4" required placeholder="e.g. 5432" class="w-full text-xs rounded-lg border-gray-300" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Bank Wire Reference / Narration</label>
                                        <input v-model="offlineForm.bank_reference" type="text" required placeholder="Transaction / Wire Reference" class="w-full text-xs rounded-lg border-gray-300" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Transfer Date</label>
                                        <input v-model="offlineForm.transfer_date" type="date" required class="w-full text-xs rounded-lg border-gray-300" />
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Upload Bank Wire Receipt (PDF, PNG, JPG)</label>
                                    <input
                                        type="file"
                                        @change="offlineForm.receipt_file = $event.target.files[0]"
                                        required
                                        accept=".pdf,.png,.jpg,.jpeg"
                                        class="w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100"
                                    />
                                </div>

                                <button
                                    type="submit"
                                    :disabled="offlineForm.processing"
                                    class="w-full py-3 bg-gray-900 text-white text-xs font-bold rounded-xl hover:bg-gray-800 transition"
                                >
                                    Submit Transfer Receipt for Verification
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
