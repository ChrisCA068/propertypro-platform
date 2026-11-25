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
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Investor Registration — PropertyPro" />

        <div class="mb-6 text-center">
            <h2 class="text-2xl font-bold text-gray-900">Create Investor Account</h2>
            <p class="text-sm text-gray-600 mt-1">Start your real estate investment portfolio today</p>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="first_name" value="First Name" />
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
                    <InputLabel for="last_name" value="Last Name" />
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

            <div>
                <InputLabel for="email" value="Email Address" />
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
                <InputLabel for="phone" value="Phone Number (Optional)" />
                <TextInput
                    id="phone"
                    type="tel"
                    class="mt-1 block w-full"
                    v-model="form.phone"
                    placeholder="+1 (555) 000-0000"
                    autocomplete="tel"
                />
                <InputError class="mt-2" :message="form.errors.phone" />
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="password" value="Password" />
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
                    <InputLabel for="password_confirmation" value="Confirm Password" />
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

            <div>
                <InputLabel for="ref" value="Referral Code (Optional)" />
                <TextInput
                    id="ref"
                    type="text"
                    class="mt-1 block w-full font-mono uppercase tracking-wider"
                    v-model="form.ref"
                    placeholder="e.g. K9W4MZ2P"
                />
                <InputError class="mt-2" :message="form.errors.ref" />
                <p v-if="props.referralCode" class="text-xs text-emerald-600 mt-1 font-medium">
                    ✓ Referral sponsor applied automatically
                </p>
            </div>

            <div class="pt-2">
                <PrimaryButton class="w-full justify-center py-3" :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                    Create Investor Account
                </PrimaryButton>
            </div>

            <div class="border-t border-gray-200 pt-4 mt-6 text-center space-y-2">
                <p class="text-sm text-gray-600">
                    Already have an account?
                    <Link :href="route('login')" class="font-medium text-indigo-600 hover:text-indigo-500 underline">
                        Sign in
                    </Link>
                </p>
                <p class="text-xs text-gray-500">
                    Are you a real estate agent?
                    <Link :href="route('register.agent')" class="font-medium text-emerald-600 hover:text-emerald-500 underline">
                        Register as an Affiliate Agent
                    </Link>
                </p>
            </div>
        </form>
    </GuestLayout>
</template>
