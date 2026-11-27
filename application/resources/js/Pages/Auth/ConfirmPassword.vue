<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onFinish: () => form.reset(),
    });
};
</script>

<template>
    <GuestLayout
        title="Confirm Password — PropertyPro"
        heading="Security Confirmation"
        subheading="This is a secure area of PropertyPro. Please confirm your password to proceed."
    >
        <Head title="Confirm Password — PropertyPro" />

        <form @submit.prevent="submit" class="space-y-4 text-xs">
            <div>
                <InputLabel for="password" value="Account Password" />
                <TextInput
                    id="password"
                    type="password"
                    class="mt-1 block w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500"
                    v-model="form.password"
                    required
                    autocomplete="current-password"
                    autofocus
                    placeholder="••••••••"
                />
                <InputError class="mt-1.5" :message="form.errors.password" />
            </div>

            <div class="pt-2">
                <PrimaryButton
                    class="w-full justify-center py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow-sm transition"
                    :class="{ 'opacity-50 cursor-not-allowed': form.processing }"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Confirming...' : 'Confirm Security Password' }}
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
