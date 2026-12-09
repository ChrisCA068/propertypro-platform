<script setup>
import { computed } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdateAvatarForm from './Partials/UpdateAvatarForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head, usePage } from '@inertiajs/vue3';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const user = computed(() => usePage().props.auth.user || {});
</script>

<template>
    <Head title="Profile & Account Settings" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Profile & Account Settings</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Manage your legal identity details, authentication security, and account preferences.
                    </p>
                </div>
                <div class="flex items-center gap-2.5">
                    <!-- Visual KYC Verification Badge -->
                    <span
                        v-if="user.kyc_status === 'approved'"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                    >
                        <svg class="h-3.5 w-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                        KYC Verified
                    </span>
                    <span
                        v-else-if="user.kyc_status === 'pending_review'"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200"
                    >
                        <svg class="h-3.5 w-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        KYC Pending Review
                    </span>
                    <span
                        v-else-if="user.kyc_status === 'correction_required'"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-orange-50 text-orange-700 border border-orange-200"
                    >
                        KYC Correction Required
                    </span>
                    <span
                        v-else-if="user.kyc_status === 'rejected'"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200"
                    >
                        KYC Rejected
                    </span>
                    <span
                        v-else
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-700 border border-slate-200"
                    >
                        KYC Unsubmitted
                    </span>

                    <StatusBadge :status="user.account_status" size="sm" />
                    <Link
                        :href="route('kyc.index')"
                        class="px-3 py-1 rounded-full text-xs font-bold bg-blue-600 text-white hover:bg-blue-700 transition"
                    >
                        KYC Center
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- User Identity Card -->
                <div class="bg-white p-6 rounded-3xl border border-slate-200/80 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-6">
                    <div class="flex items-center gap-4">
                        <div class="h-16 w-16 rounded-2xl bg-gradient-to-br from-[#0B192C] to-[#1E3E62] text-white flex items-center justify-center font-bold text-xl shadow-md">
                            {{ user.first_name?.[0] || user.name?.[0] || 'U' }}
                        </div>
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <h3 class="text-base font-bold text-slate-900">{{ user.name }}</h3>
                                <span
                                    v-for="role in user.roles"
                                    :key="role"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-50 text-blue-700 border border-blue-200"
                                >
                                    {{ role.replace(/_/g, ' ') }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-500 font-mono">{{ user.email }}</p>
                            <p v-if="user.phone" class="text-xs text-slate-400 font-mono">{{ user.phone }}</p>
                        </div>
                    </div>

                    <div v-if="user.referral_code" class="p-3 bg-slate-50 rounded-2xl border border-slate-200/80 text-right">
                        <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">Referral Code</span>
                        <span class="font-mono font-bold text-blue-600 text-sm tracking-widest">{{ user.referral_code }}</span>
                    </div>
                </div>

                <!-- Profile Information Card -->
                <FinCard title="Legal Identity & Contact Information" subtitle="Update your personal details associated with your legal title deeds">
                    <UpdateAvatarForm />

                <UpdateProfileInformationForm
                        :must-verify-email="mustVerifyEmail"
                        :status="status"
                    />
                </FinCard>

                <!-- Update Password Card -->
                <FinCard title="Security & Authentication" subtitle="Maintain a strong password to safeguard your real estate investment assets">
                    <UpdatePasswordForm />
                </FinCard>

                <!-- Delete Account Card -->
                <FinCard title="Account Closure" subtitle="Permanently delete your account and remove associated data">
                    <DeleteUserForm />
                </FinCard>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
