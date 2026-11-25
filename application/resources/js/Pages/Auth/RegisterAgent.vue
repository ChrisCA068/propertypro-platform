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
    country: '',
});

const submit = () => {
    form.post(route('register.agent'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Agent Registration — PropertyPro" />

        <div class="mb-6 text-center">
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800 mb-2">
                Affiliate & Partner Program
            </span>
            <h2 class="text-2xl font-bold text-gray-900">Register as PropertyPro Agent</h2>
            <p class="text-sm text-gray-600 mt-1">
                Earn multi-tier referral commissions and market premier real estate estates
            </p>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <!-- Personal Identity -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="first_name" value="First Name *" />
                    <TextInput
                        id="first_name"
                        type="text"
                        class="mt-1 block w-full"
                        v-model="form.first_name"
                        required
                        autofocus
                        autocomplete="given-name"
                    />
                    <InputError class="mt-2" :message="form.errors.first_name" />
                </div>

                <div>
                    <InputLabel for="last_name" value="Last Name *" />
                    <TextInput
                        id="last_name"
                        type="text"
                        class="mt-1 block w-full"
                        v-model="form.last_name"
                        required
                        autocomplete="family-name"
                    />
                    <InputError class="mt-2" :message="form.errors.last_name" />
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="email" value="Email Address *" />
                    <TextInput
                        id="email"
                        type="email"
                        class="mt-1 block w-full"
                        v-model="form.email"
                        required
                        autocomplete="username"
                    />
                    <InputError class="mt-2" :message="form.errors.email" />
                </div>

                <div>
                    <InputLabel for="phone" value="Phone Number *" />
                    <TextInput
                        id="phone"
                        type="tel"
                        class="mt-1 block w-full"
                        v-model="form.phone"
                        required
                        placeholder="+1 (555) 000-0000"
                        autocomplete="tel"
                    />
                    <InputError class="mt-2" :message="form.errors.phone" />
                </div>
            </div>

            <!-- Passwords -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="password" value="Password *" />
                    <TextInput
                        id="password"
                        type="password"
                        class="mt-1 block w-full"
                        v-model="form.password"
                        required
                        autocomplete="new-password"
                    />
                    <InputError class="mt-2" :message="form.errors.password" />
                </div>

                <div>
                    <InputLabel for="password_confirmation" value="Confirm Password *" />
                    <TextInput
                        id="password_confirmation"
                        type="password"
                        class="mt-1 block w-full"
                        v-model="form.password_confirmation"
                        required
                        autocomplete="new-password"
                    />
                    <InputError class="mt-2" :message="form.errors.password_confirmation" />
                </div>
            </div>

            <!-- Optional Agency / Real Estate Credentials -->
            <div class="border-t border-gray-100 pt-3">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-2">Agency Details (Optional during signup)</p>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <InputLabel for="agency_name" value="Agency / Brokerage Name" />
                        <TextInput
                            id="agency_name"
                            type="text"
                            class="mt-1 block w-full"
                            v-model="form.agency_name"
                            placeholder="e.g. Apex Realty Partners"
                        />
                        <InputError class="mt-2" :message="form.errors.agency_name" />
                    </div>

                    <div>
                        <InputLabel for="license_number" value="Agent License / Reg Number" />
                        <TextInput
                            id="license_number"
                            type="text"
                            class="mt-1 block w-full"
                            v-model="form.license_number"
                            placeholder="e.g. RE-98234-X"
                        />
                        <InputError class="mt-2" :message="form.errors.license_number" />
                    </div>
                </div>

                <div class="mt-3">
                    <InputLabel for="business_address" value="Business Address" />
                    <TextInput
                        id="business_address"
                        type="text"
                        class="mt-1 block w-full"
                        v-model="form.business_address"
                        placeholder="Street address or office suite"
                    />
                    <InputError class="mt-2" :message="form.errors.business_address" />
                </div>

                <div class="grid grid-cols-3 gap-2 mt-3">
                    <div>
                        <InputLabel for="city" value="City" />
                        <TextInput id="city" type="text" class="mt-1 block w-full" v-model="form.city" />
                    </div>
                    <div>
                        <InputLabel for="state" value="State / Region" />
                        <TextInput id="state" type="text" class="mt-1 block w-full" v-model="form.state" />
                    </div>
                    <div>
                        <InputLabel for="country" value="Country" />
                        <TextInput id="country" type="text" class="mt-1 block w-full" v-model="form.country" />
                    </div>
                </div>
            </div>

            <!-- Referral Code -->
            <div>
                <InputLabel for="ref" value="Sponsor Referral Code (Optional)" />
                <TextInput
                    id="ref"
                    type="text"
                    class="mt-1 block w-full font-mono uppercase tracking-wider"
                    v-model="form.ref"
                    placeholder="e.g. K9W4MZ2P"
                />
                <InputError class="mt-2" :message="form.errors.ref" />
            </div>

            <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 text-xs text-amber-800">
                ℹ️ <strong>Agent Onboarding Process:</strong> Agent accounts are submitted for compliance review upon registration. You will receive immediate dashboard status updates while administrator review is underway.
            </div>

            <div class="pt-2">
                <PrimaryButton class="w-full justify-center py-3 bg-emerald-600 hover:bg-emerald-500" :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                    Submit Agent Application
                </PrimaryButton>
            </div>

            <div class="border-t border-gray-200 pt-4 mt-6 text-center">
                <p class="text-sm text-gray-600">
                    Already registered?
                    <Link :href="route('login')" class="font-medium text-indigo-600 hover:text-indigo-500 underline">
                        Sign in
                    </Link>
                </p>
            </div>
        </form>
    </GuestLayout>
</template>
