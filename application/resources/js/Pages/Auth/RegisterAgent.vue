<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    referralCode: {
        type: String,
        default: '',
    },
});

const form = useForm({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    ref: props.referralCode || '',
    agency_name: '',
    license_number: '',
    business_address: '',
    city: '',
    state: '',
    country: 'Nigeria',
});

const submit = () => {
    form.post(route('register.agent'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout
        title="Agent Accreditation — PropertyPro"
        heading="Partner Affiliate Application"
        subheading="Join our accredited partner network and earn multi-tier referral commissions."
    >
        <Head title="Agent Registration — PropertyPro" />

        <form @submit.prevent="submit" class="space-y-4 text-xs">
            <!-- Personal Identity -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="first_name" value="First Name *" />
                    <TextInput
                        id="first_name"
                        type="text"
                        class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500"
                        v-model="form.first_name"
                        required
                        autofocus
                        autocomplete="given-name"
                        placeholder="e.g. Olumide"
                    />
                    <InputError class="mt-1.5" :message="form.errors.first_name" />
                </div>

                <div>
                    <InputLabel for="last_name" value="Last Name *" />
                    <TextInput
                        id="last_name"
                        type="text"
                        class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500"
                        v-model="form.last_name"
                        required
                        autocomplete="family-name"
                        placeholder="e.g. Adeleke"
                    />
                    <InputError class="mt-1.5" :message="form.errors.last_name" />
                </div>
            </div>

            <!-- Contact -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="email" value="Email Address *" />
                    <TextInput
                        id="email"
                        type="email"
                        class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500"
                        v-model="form.email"
                        required
                        autocomplete="username"
                        placeholder="agent@brokerage.com"
                    />
                    <InputError class="mt-1.5" :message="form.errors.email" />
                </div>

                <div>
                    <InputLabel for="phone" value="Phone Number *" />
                    <TextInput
                        id="phone"
                        type="tel"
                        class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500"
                        v-model="form.phone"
                        required
                        placeholder="+234 800 000 0000"
                        autocomplete="tel"
                    />
                    <InputError class="mt-1.5" :message="form.errors.phone" />
                </div>
            </div>

            <!-- Passwords -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="password" value="Password *" />
                    <TextInput
                        id="password"
                        type="password"
                        class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500"
                        v-model="form.password"
                        required
                        autocomplete="new-password"
                        placeholder="••••••••"
                    />
                    <InputError class="mt-1.5" :message="form.errors.password" />
                </div>

                <div>
                    <InputLabel for="password_confirmation" value="Confirm Password *" />
                    <TextInput
                        id="password_confirmation"
                        type="password"
                        class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500"
                        v-model="form.password_confirmation"
                        required
                        autocomplete="new-password"
                        placeholder="••••••••"
                    />
                    <InputError class="mt-1.5" :message="form.errors.password_confirmation" />
                </div>
            </div>

            <!-- Agency Credentials -->
            <div class="border-t border-slate-100 pt-3 space-y-3">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Brokerage & Real Estate Credentials</span>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <InputLabel for="agency_name" value="Agency / Brokerage Name" />
                        <TextInput
                            id="agency_name"
                            type="text"
                            class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500"
                            v-model="form.agency_name"
                            placeholder="e.g. Prime Realty Partners"
                        />
                        <InputError class="mt-1.5" :message="form.errors.agency_name" />
                    </div>

                    <div>
                        <InputLabel for="license_number" value="Agent License / CAC Reg #" />
                        <TextInput
                            id="license_number"
                            type="text"
                            class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500 font-mono"
                            v-model="form.license_number"
                            placeholder="e.g. RC-1029384"
                        />
                        <InputError class="mt-1.5" :message="form.errors.license_number" />
                    </div>
                </div>

                <div>
                    <InputLabel for="business_address" value="Business Address" />
                    <TextInput
                        id="business_address"
                        type="text"
                        class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500"
                        v-model="form.business_address"
                        placeholder="Office address, suite, or building"
                    />
                    <InputError class="mt-1.5" :message="form.errors.business_address" />
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <InputLabel for="city" value="City" />
                        <TextInput id="city" type="text" class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500" v-model="form.city" placeholder="Lagos" />
                    </div>
                    <div>
                        <InputLabel for="state" value="State" />
                        <TextInput id="state" type="text" class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500" v-model="form.state" placeholder="Lagos State" />
                    </div>
                    <div>
                        <InputLabel for="country" value="Country" />
                        <TextInput id="country" type="text" class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500" v-model="form.country" />
                    </div>
                </div>
            </div>

            <!-- Sponsor Referral Code -->
            <div>
                <InputLabel for="ref" value="Sponsor Referral Code (Optional)" />
                <TextInput
                    id="ref"
                    type="text"
                    class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500 font-mono uppercase tracking-wider"
                    v-model="form.ref"
                    placeholder="e.g. SPONSOR-42"
                />
                <InputError class="mt-1.5" :message="form.errors.ref" />
            </div>

            <!-- Compliance Notice Banner -->
            <div class="bg-blue-50 border border-blue-100 rounded-2xl p-3.5 text-[11px] text-blue-900 leading-relaxed space-y-1">
                <span class="font-bold flex items-center gap-1.5 text-blue-800">
                    <span>📋</span> Compliance Accreditation Review
                </span>
                <p>
                    Agent partner applications undergo administrative review. You will receive immediate dashboard status updates upon account registration.
                </p>
            </div>

            <!-- Submit Action -->
            <div class="pt-2">
                <PrimaryButton
                    class="w-full justify-center py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow-sm transition"
                    :class="{ 'opacity-50 cursor-not-allowed': form.processing }"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Submitting Application...' : 'Submit Agent Application &rarr;' }}
                </PrimaryButton>
            </div>

            <!-- Footer Links -->
            <div class="border-t border-slate-100 pt-5 mt-6 text-center">
                <p class="text-xs text-slate-600">
                    Already registered?
                    <Link :href="route('login')" class="font-bold text-blue-600 hover:text-blue-700 ml-1">
                        Sign in
                    </Link>
                </p>
            </div>
        </form>
    </GuestLayout>
</template>
