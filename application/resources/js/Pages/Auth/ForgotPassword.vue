<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    status: {
        type: String,
        default: '',
    },
});

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <GuestLayout
        title="Forgot Password — PropertyPro"
        heading="Password Recovery"
        subheading="Enter your registered email address to receive a secure recovery link."
    >
        <Head title="Forgot Password — PropertyPro" />

        <div
            v-if="status"
            class="mb-4 p-3 rounded-xl bg-emerald-50 text-emerald-800 text-xs font-semibold border border-emerald-200"
        >
            {{ status }}
        </div>

        <form @submit.prevent="submit" class="space-y-4 text-xs">
            <div>
                <InputLabel for="email" value="Email Address" />
                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500"
                    v-model="form.email"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="name@example.com"
                />
                <InputError class="mt-1.5" :message="form.errors.email" />
            </div>

            <div class="pt-2">
                <PrimaryButton
                    class="w-full justify-center py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow-sm transition"
                    :class="{ 'opacity-50 cursor-not-allowed': form.processing }"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Sending Link...' : 'Email Password Reset Link' }}
                </PrimaryButton>
            </div>

            <div class="border-t border-slate-100 pt-5 mt-6 text-center">
                <Link :href="route('login')" class="text-xs font-semibold text-blue-600 hover:text-blue-700">
                    &larr; Return to Sign In
                </Link>
            </div>
        </form>
    </GuestLayout>
</template>
