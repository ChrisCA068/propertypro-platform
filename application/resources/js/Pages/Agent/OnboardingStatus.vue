<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
    agentProfile: {
        type: Object,
        default: null,
    },
});

const page = usePage();

const form = useForm({
    agency_name: props.agentProfile?.agency_name || '',
    license_number: props.agentProfile?.license_number || '',
    business_address: props.agentProfile?.business_address || '',
    city: props.agentProfile?.city || '',
    state: props.agentProfile?.state || '',
    country: props.agentProfile?.country || '',
});

const submitCorrection = () => {
    form.post(route('agent.onboarding.resubmit'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Agent Onboarding Status — PropertyPro" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Agent Onboarding Status
            </h2>
        </template>

        <div class="py-12">
            <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <!-- Flash Messages -->
                <div v-if="page.props.flash?.success" class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-lg text-sm">
                    {{ page.props.flash.success }}
                </div>

                <!-- Status 1: Pending Review -->
                <div v-if="props.agentProfile?.agent_status === 'pending_review'" class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="flex items-center space-x-4">
                        <div class="p-3 bg-amber-100 text-amber-600 rounded-full">
                            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                                Pending Administrator Review
                            </span>
                            <h3 class="text-xl font-bold text-gray-900 mt-1">Application Submitted</h3>
                            <p class="text-sm text-gray-600">
                                Your affiliate agent application was submitted on <span class="font-medium text-gray-800">{{ props.agentProfile?.submitted_at }}</span> and is currently being reviewed by compliance staff.
                            </p>
                        </div>
                    </div>

                    <div class="mt-6 border-t border-gray-100 pt-4 grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                        <div>
                            <span class="text-gray-500">Agency:</span>
                            <span class="ml-2 font-medium text-gray-900">{{ props.agentProfile?.agency_name || 'Individual Affiliate' }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500">License / Reg:</span>
                            <span class="ml-2 font-medium text-gray-900">{{ props.agentProfile?.license_number || 'N/A' }}</span>
                        </div>
                    </div>
                </div>

                <!-- Status 2: Correction Required -->
                <div v-else-if="props.agentProfile?.agent_status === 'correction_required'" class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6 border-l-4 border-amber-500">
                    <div class="flex items-center space-x-3 mb-4">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                            Correction Required
                        </span>
                        <span class="text-xs text-gray-500">Reviewed: {{ props.agentProfile?.reviewed_at }}</span>
                    </div>

                    <div class="bg-amber-50 border border-amber-200 rounded-lg p-4 mb-6">
                        <h4 class="text-sm font-semibold text-amber-900">Administrator Feedback:</h4>
                        <p class="text-sm text-amber-800 mt-1 whitespace-pre-line">{{ props.agentProfile?.admin_feedback }}</p>
                    </div>

                    <form @submit.prevent="submitCorrection" class="space-y-4">
                        <h4 class="font-medium text-gray-900">Update Application Details</h4>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <InputLabel for="agency_name" value="Agency Name *" />
                                <TextInput id="agency_name" type="text" class="mt-1 block w-full" v-model="form.agency_name" required />
                                <InputError class="mt-2" :message="form.errors.agency_name" />
                            </div>

                            <div>
                                <InputLabel for="license_number" value="License Number" />
                                <TextInput id="license_number" type="text" class="mt-1 block w-full" v-model="form.license_number" />
                                <InputError class="mt-2" :message="form.errors.license_number" />
                            </div>
                        </div>

                        <div>
                            <InputLabel for="business_address" value="Business Address *" />
                            <TextInput id="business_address" type="text" class="mt-1 block w-full" v-model="form.business_address" required />
                            <InputError class="mt-2" :message="form.errors.business_address" />
                        </div>

                        <div class="grid grid-cols-3 gap-2">
                            <div>
                                <InputLabel for="city" value="City *" />
                                <TextInput id="city" type="text" class="mt-1 block w-full" v-model="form.city" required />
                            </div>
                            <div>
                                <InputLabel for="state" value="State *" />
                                <TextInput id="state" type="text" class="mt-1 block w-full" v-model="form.state" required />
                            </div>
                            <div>
                                <InputLabel for="country" value="Country *" />
                                <TextInput id="country" type="text" class="mt-1 block w-full" v-model="form.country" required />
                            </div>
                        </div>

                        <div class="pt-4">
                            <PrimaryButton :disabled="form.processing">
                                Re-Submit Application for Review
                            </PrimaryButton>
                        </div>
                    </form>
                </div>

                <!-- Status 3: Rejected -->
                <div v-else-if="props.agentProfile?.agent_status === 'rejected'" class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6 border-l-4 border-red-500">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-800">
                        Application Rejected
                    </span>
                    <h3 class="text-xl font-bold text-gray-900 mt-2">Affiliate Application Declined</h3>
                    <p class="text-sm text-gray-600 mt-1">
                        Reviewed on {{ props.agentProfile?.reviewed_at }}.
                    </p>

                    <div v-if="props.agentProfile?.admin_feedback" class="mt-4 p-4 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                        <strong>Reason:</strong> {{ props.agentProfile?.admin_feedback }}
                    </div>
                </div>

                <!-- Status 4: Approved -->
                <div v-else class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6 border-l-4 border-emerald-500">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                        Active Verified Agent
                    </span>
                    <h3 class="text-xl font-bold text-gray-900 mt-2">Congratulations! Your Agent Account is Approved</h3>
                    <p class="text-sm text-gray-600 mt-1">
                        You can now market estates, generate customized referral links, and earn 3-generation affiliate commissions.
                    </p>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
