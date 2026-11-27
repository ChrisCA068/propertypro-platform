<script setup>
import { computed } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    status: {
        type: String,
        default: '',
    },
});

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);
</script>

<template>
    <GuestLayout
        title="Verify Email — PropertyPro"
        heading="Email Verification Required"
        subheading="Please verify your email address to access your investment portfolio."
    >
        <Head title="Email Verification — PropertyPro" />

        <div class="mb-4 text-xs text-slate-600 leading-relaxed">
            Thanks for opening a PropertyPro account. Before proceeding, please click on the verification link we just emailed to your address. If you did not receive it, we will gladly dispatch another.
        </div>

        <div
            v-if="verificationLinkSent"
            class="mb-4 p-3 rounded-xl bg-emerald-50 text-emerald-800 text-xs font-semibold border border-emerald-200"
        >
            A new verification link has been dispatched to your email address.
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <div class="flex items-center justify-between pt-2">
                <PrimaryButton
                    class="py-2.5 px-4 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl shadow-sm transition"
                    :class="{ 'opacity-50 cursor-not-allowed': form.processing }"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Sending...' : 'Resend Verification Email' }}
                </PrimaryButton>

                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="text-xs font-semibold text-slate-500 hover:text-slate-800 underline transition"
                >
                    Log Out
                </Link>
            </div>
        </form>
    </GuestLayout>
</template>
