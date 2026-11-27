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
    <GuestLayout
        title="Create Investor Account — PropertyPro"
        heading="Create Investor Account"
        subheading="Start your legally documented Nigerian real estate portfolio today."
    >
        <Head title="Create Investor Account — PropertyPro" />

        <form @submit.prevent="submit" class="space-y-4 text-xs">
            <!-- Full Name Fields -->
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
                        placeholder="e.g. Adeola"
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

            <!-- Email Address -->
            <div>
                <InputLabel for="email" value="Email Address *" />
                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500"
                    v-model="form.email"
                    required
                    autocomplete="username"
                    placeholder="name@example.com"
                />
                <InputError class="mt-1.5" :message="form.errors.email" />
            </div>

            <!-- Phone Number -->
            <div>
                <InputLabel for="phone" value="Phone Number (Optional)" />
                <TextInput
                    id="phone"
                    type="tel"
                    class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500"
                    v-model="form.phone"
                    placeholder="+234 800 000 0000"
                    autocomplete="tel"
                />
                <InputError class="mt-1.5" :message="form.errors.phone" />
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

            <!-- Referral Code -->
            <div>
                <InputLabel for="ref" value="Referral Code (Optional)" />
                <TextInput
                    id="ref"
                    type="text"
                    class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500 font-mono uppercase tracking-wider"
                    v-model="form.ref"
                    placeholder="e.g. AGENT-9X2Y"
                />
                <InputError class="mt-1.5" :message="form.errors.ref" />
                <p v-if="props.referralCode" class="text-[11px] text-emerald-600 mt-1 font-semibold flex items-center gap-1">
                    <span>✓</span> Referral sponsor code attached
                </p>
            </div>

            <!-- Submit Action -->
            <div class="pt-2">
                <PrimaryButton
                    class="w-full justify-center py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow-sm transition"
                    :class="{ 'opacity-50 cursor-not-allowed': form.processing }"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Creating Account...' : 'Open Investor Account &rarr;' }}
                </PrimaryButton>
            </div>

            <!-- Footer Links -->
            <div class="border-t border-slate-100 pt-5 mt-6 text-center space-y-2">
                <p class="text-xs text-slate-600">
                    Already have an account?
                    <Link :href="route('login')" class="font-bold text-blue-600 hover:text-blue-700 ml-1">
                        Sign in
                    </Link>
                </p>
                <p class="text-xs text-slate-500">
                    Are you a licensed broker?
                    <Link :href="route('register.agent')" class="font-bold text-emerald-600 hover:text-emerald-700 ml-1">
                        Register as an Affiliate Agent
                    </Link>
                </p>
            </div>
        </form>
    </GuestLayout>
</template>
