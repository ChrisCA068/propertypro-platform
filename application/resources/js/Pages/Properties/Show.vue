<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    property: Object,
    ref: String,
});

const unitsToBuy = ref(1);
const selectedMediaIndex = ref(0);
const showInspectionModal = ref(false);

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

const inspectionForm = useForm({
    inspection_date: '',
    time_slot: '10:00 AM - 12:00 PM',
    attendees_count: 1,
    notes: '',
});

const submitInspection = () => {
    inspectionForm.post(route('properties.inspections.store', props.property.slug), {
        onSuccess: () => {
            showInspectionModal.value = false;
            inspectionForm.reset('inspection_date', 'notes');
        },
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
                        <!-- Hero Media Display -->
                        <div class="h-96 bg-gray-900 relative overflow-hidden flex items-center justify-center">
                            <template v-if="property.media && property.media.length > 0">
                                <img
                                    v-if="property.media[selectedMediaIndex]?.file_path"
                                    :src="`/storage/${property.media[selectedMediaIndex].file_path}`"
                                    :alt="property.media[selectedMediaIndex].title"
                                    class="w-full h-full object-cover"
                                />
                                <div v-else-if="property.media[selectedMediaIndex]?.external_url" class="text-center p-6 text-white">
                                    <span class="text-4xl block mb-2">🌐</span>
                                    <div class="font-bold text-base mb-2">{{ property.media[selectedMediaIndex].title }}</div>
                                    <a
                                        :href="property.media[selectedMediaIndex].external_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-block px-4 py-2 bg-indigo-600 rounded-xl text-xs font-bold hover:bg-indigo-500"
                                    >
                                        Open 3D Virtual Tour / Video &rarr;
                                    </a>
                                </div>
                            </template>
                            <div v-else class="text-gray-400 text-center">
                                <span class="text-3xl block mb-1">🏡</span>
                                <span class="text-sm">Property Image Gallery</span>
                            </div>
                        </div>

                        <!-- Thumbnails Bar -->
                        <div v-if="property.media && property.media.length > 1" class="p-3 bg-gray-50 border-b border-gray-100 flex gap-2 overflow-x-auto">
                            <button
                                v-for="(m, idx) in property.media"
                                :key="m.id"
                                @click="selectedMediaIndex = idx"
                                class="w-16 h-12 rounded-lg overflow-hidden border-2 flex-shrink-0 transition-all bg-gray-200"
                                :class="selectedMediaIndex === idx ? 'border-indigo-600 shadow' : 'border-transparent opacity-70 hover:opacity-100'"
                            >
                                <img v-if="m.file_path" :src="`/storage/${m.file_path}`" class="w-full h-full object-cover" />
                                <div v-else class="w-full h-full flex items-center justify-center text-xs">🌐</div>
                            </button>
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

                    <!-- Site Visit / Inspection Booking Widget -->
                    <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-100">
                        <div class="flex items-center gap-2 mb-2">
                            <span class="text-xl">📍</span>
                            <h4 class="font-bold text-sm text-gray-900">Schedule Physical Site Inspection</h4>
                        </div>
                        <p class="text-xs text-gray-500 mb-4 leading-relaxed">
                            Tour this property in person with a certified PropertyPro consultant before finalizing your investment.
                        </p>

                        <div v-if="$page.props.auth?.user">
                            <button
                                @click="showInspectionModal = true"
                                class="w-full py-2.5 px-4 bg-white border border-indigo-600 text-indigo-600 hover:bg-indigo-50 text-xs font-bold rounded-xl transition flex items-center justify-center gap-2 shadow-sm"
                            >
                                🗓️ Book Inspection Visit
                            </button>
                        </div>
                        <div v-else>
                            <Link
                                :href="route('login')"
                                class="block text-center w-full py-2.5 px-4 bg-gray-50 border border-gray-200 text-gray-600 text-xs font-semibold rounded-xl hover:bg-gray-100"
                            >
                                Sign In to Book a Visit
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </main>

        <!-- Inspection Booking Modal -->
        <div v-if="showInspectionModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/50 backdrop-blur-sm">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-gray-100 space-y-6">
                <div>
                    <h3 class="font-bold text-base text-gray-900">Book Property Site Inspection</h3>
                    <p class="text-xs text-gray-500 mt-1">{{ property.title }} &bull; {{ property.location_city }}</p>
                </div>

                <div v-if="inspectionForm.errors.inspection" class="p-3 bg-rose-50 text-rose-700 text-xs rounded-xl border border-rose-100">
                    {{ inspectionForm.errors.inspection }}
                </div>

                <form @submit.prevent="submitInspection" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">Select Inspection Date</label>
                        <input
                            v-model="inspectionForm.inspection_date"
                            type="date"
                            required
                            :min="new Date().toISOString().split('T')[0]"
                            class="w-full text-xs border-gray-200 rounded-xl py-2 px-3 font-mono"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">Preferred Time Window</label>
                        <select
                            v-model="inspectionForm.time_slot"
                            required
                            class="w-full text-xs border-gray-200 rounded-xl py-2 px-3"
                        >
                            <option value="10:00 AM - 12:00 PM">Morning: 10:00 AM - 12:00 PM</option>
                            <option value="12:00 PM - 02:00 PM">Midday: 12:00 PM - 02:00 PM</option>
                            <option value="02:00 PM - 04:00 PM">Afternoon: 02:00 PM - 04:00 PM</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">Number of Attendees</label>
                        <input
                            v-model.number="inspectionForm.attendees_count"
                            type="number"
                            min="1"
                            max="10"
                            required
                            class="w-full text-xs border-gray-200 rounded-xl py-2 px-3 font-mono"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 uppercase mb-1">Special Requests / Notes</label>
                        <textarea
                            v-model="inspectionForm.notes"
                            rows="2"
                            placeholder="Need directions, transport pickup, or technical survey questions..."
                            class="w-full text-xs border-gray-200 rounded-xl py-2 px-3"
                        ></textarea>
                    </div>

                    <div class="flex justify-end gap-3 pt-4 border-t border-gray-100">
                        <button
                            type="button"
                            @click="showInspectionModal = false"
                            class="px-4 py-2 text-xs font-semibold text-gray-600 hover:bg-gray-100 rounded-xl"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="inspectionForm.processing"
                            class="px-5 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-sm disabled:opacity-50"
                        >
                            {{ inspectionForm.processing ? 'Booking...' : 'Confirm Visit Request' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
