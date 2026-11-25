<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    property: Object,
    ref: String,
});

const unitsToBuy = ref(1);

const investForm = useForm({
    units_count: 1,
    investment_model: props.property.investment_model,
});

const submitInvestment = () => {
    investForm.units_count = unitsToBuy.value;
    investForm.post(route('investor.invest', props.property.slug));
};

const enquiryForm = useForm({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    message: 'I am interested in this investment opportunity. Please provide additional syndication details.',
    referral_code: props.ref || '',
});

const submitEnquiry = () => {
    enquiryForm.post(route('properties.enquire', props.property.slug), {
        onSuccess: () => enquiryForm.reset('first_name', 'last_name', 'email', 'phone', 'message'),
    });
};
</script>

<template>
    <Head :title="property.title" />

    <div class="min-h-screen bg-gray-50">
        <!-- Header -->
        <header class="bg-white border-b border-gray-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex items-center justify-between">
                <Link :href="route('properties.index')" class="text-sm font-semibold text-indigo-600 hover:text-indigo-500">
                    &larr; Back to Catalog
                </Link>
                <div class="flex items-center space-x-3">
                    <span class="text-xs bg-emerald-100 text-emerald-800 font-semibold px-2.5 py-1 rounded-full uppercase">
                        {{ property.status }}
                    </span>
                </div>
            </div>
        </header>

        <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Left: Property Details & Gallery -->
                <div class="lg:col-span-2 space-y-6">
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                        <div class="h-96 bg-gray-100 flex items-center justify-center text-gray-400">
                            <span class="text-lg">Property Gallery Preview</span>
                        </div>
                        <div class="p-6">
                            <div class="text-xs text-gray-500 uppercase tracking-wide font-semibold mb-1">
                                {{ property.property_type }} &bull; {{ property.location_city }}, {{ property.location_country }}
                            </div>
                            <h1 class="text-2xl font-extrabold text-gray-900 mb-4">{{ property.title }}</h1>
                            <p class="text-sm text-gray-600 leading-relaxed whitespace-pre-line mb-6">{{ property.description }}</p>

                            <!-- Key Investment Metrics -->
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 bg-gray-50 p-4 rounded-xl border border-gray-100 text-center">
                                <div>
                                    <span class="text-xs text-gray-400 block mb-0.5">Total Valuation</span>
                                    <span class="text-sm font-bold text-gray-900">{{ property.currency }} {{ Number(property.price_total).toLocaleString() }}</span>
                                </div>
                                <div v-if="property.price_per_unit">
                                    <span class="text-xs text-gray-400 block mb-0.5">Price Per Unit</span>
                                    <span class="text-sm font-bold text-gray-900">{{ property.currency }} {{ Number(property.price_per_unit).toLocaleString() }}</span>
                                </div>
                                <div v-if="property.available_units !== null">
                                    <span class="text-xs text-gray-400 block mb-0.5">Available Units</span>
                                    <span class="text-sm font-bold text-gray-900">{{ property.available_units }} / {{ property.total_units }}</span>
                                </div>
                                <div>
                                    <span class="text-xs text-gray-400 block mb-0.5">Tenure</span>
                                    <span class="text-sm font-bold text-gray-900">{{ property.projected_tenure_months || 36 }} Months</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Enquiry Form -->
                    <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100">
                        <h2 class="text-lg font-bold text-gray-900 mb-1">Inquire About This Opportunity</h2>
                        <p class="text-xs text-gray-500 mb-4">Questions about ownership structure, syndication or legal terms? Contact our real estate specialists.</p>

                        <div v-if="$page.props.flash?.success" class="mb-4 p-3 bg-emerald-50 text-emerald-800 text-xs rounded-lg">
                            {{ $page.props.flash.success }}
                        </div>

                        <form @submit.prevent="submitEnquiry" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">First Name</label>
                                <input v-model="enquiryForm.first_name" type="text" required class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Last Name</label>
                                <input v-model="enquiryForm.last_name" type="text" required class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Email</label>
                                <input v-model="enquiryForm.email" type="email" required class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Phone (Optional)</label>
                                <input v-model="enquiryForm.phone" type="text" class="w-full text-xs rounded-lg border-gray-300" />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Message</label>
                                <textarea v-model="enquiryForm.message" rows="3" required class="w-full text-xs rounded-lg border-gray-300"></textarea>
                            </div>
                            <div class="sm:col-span-2">
                                <button type="submit" :disabled="enquiryForm.processing" class="w-full py-2 bg-gray-900 text-white text-xs font-bold rounded-lg hover:bg-gray-800 transition">
                                    Send Enquiry
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Right: Investment Order Widget -->
                <div class="space-y-6">
                    <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 sticky top-24">
                        <h3 class="text-lg font-bold text-gray-900 mb-4">Invest in Opportunity</h3>

                        <div class="space-y-4 mb-6">
                            <div class="flex justify-between text-xs py-2 border-b border-gray-100">
                                <span class="text-gray-500">Model</span>
                                <span class="font-semibold text-gray-900 capitalize">{{ property.investment_model }}</span>
                            </div>
                            <div class="flex justify-between text-xs py-2 border-b border-gray-100">
                                <span class="text-gray-500">Unit Price</span>
                                <span class="font-bold text-gray-900">{{ property.currency }} {{ Number(property.price_per_unit || property.price_total).toLocaleString() }}</span>
                            </div>
                            <div v-if="property.investment_model === 'fractional'">
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Number of Units</label>
                                <input
                                    v-model.number="unitsToBuy"
                                    type="number"
                                    min="1"
                                    :max="property.available_units || 100"
                                    class="w-full text-sm font-bold text-center rounded-lg border-gray-300"
                                />
                            </div>
                            <div class="flex justify-between text-sm py-3 bg-indigo-50 px-3 rounded-lg">
                                <span class="font-bold text-indigo-900">Total Commitment</span>
                                <span class="font-black text-indigo-700">
                                    {{ property.currency }} {{ Number((property.price_per_unit || property.price_total) * unitsToBuy).toLocaleString() }}
                                </span>
                            </div>
                        </div>

                        <div v-if="$page.props.auth.user">
                            <button
                                @click="submitInvestment"
                                :disabled="investForm.processing || property.status !== 'active'"
                                class="w-full py-3 bg-indigo-600 text-white text-sm font-bold rounded-xl hover:bg-indigo-500 transition shadow-sm disabled:opacity-50"
                            >
                                {{ property.status === 'active' ? 'Proceed to Secure Checkout' : 'Not Open for Investment' }}
                            </button>
                        </div>
                        <div v-else class="text-center">
                            <Link :href="route('login')" class="block w-full py-3 bg-indigo-600 text-white text-sm font-bold rounded-xl hover:bg-indigo-500 transition">
                                Sign In to Invest
                            </Link>
                            <span class="text-xs text-gray-400 mt-2 block">Registration & KYC verification required</span>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</template>
