<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    agentProfile: {
        type: Object,
        default: null,
    },
    countries: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();

const form = useForm({
    agency_name: props.agentProfile?.agency_name || '',
    license_number: props.agentProfile?.license_number || '',
    business_address: props.agentProfile?.business_address || '',
    city: props.agentProfile?.city || '',
    state: props.agentProfile?.state || '',
    country: props.agentProfile?.country || 'Nigeria',
    country_id: props.agentProfile?.country_id || '',
    state_id: props.agentProfile?.state_id || '',
    lga_id: props.agentProfile?.lga_id || '',
    locality_id: props.agentProfile?.locality_id || '',
    district_id: props.agentProfile?.district_id || '',
});

const geoStates = ref([]);
const geoLgas = ref([]);
const geoLocalities = ref([]);
const geoDistricts = ref([]);
const geoCache = new Map();

const fetchGeo = async (routeName, params = {}) => {
    const url = route(routeName, params);
    if (geoCache.has(url)) return geoCache.get(url);
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    const json = res.ok ? await res.json() : { data: [] };
    const rows = json.data || [];
    geoCache.set(url, rows);
    return rows;
};

onMounted(async () => {
    if (form.country_id) {
        geoStates.value = await fetchGeo('geography.states', { country_id: form.country_id });
    }
    if (form.state_id) {
        [geoLgas.value, geoLocalities.value] = await Promise.all([
            fetchGeo('geography.lgas', { state_id: form.state_id }),
            fetchGeo('geography.localities', { state_id: form.state_id, ...(form.lga_id ? { lga_id: form.lga_id } : {}) }),
        ]);
    }
    if (form.locality_id) {
        geoDistricts.value = await fetchGeo('geography.districts', { locality_id: form.locality_id });
    }
});

const onGeoCountryChange = async () => {
    form.state_id = '';
    form.lga_id = '';
    form.locality_id = '';
    form.district_id = '';
    geoStates.value = [];
    geoLgas.value = [];
    geoLocalities.value = [];
    geoDistricts.value = [];
    if (form.country_id) {
        geoStates.value = await fetchGeo('geography.states', { country_id: form.country_id });
    }
};

const onGeoStateChange = async () => {
    form.lga_id = '';
    form.locality_id = '';
    form.district_id = '';
    geoLgas.value = [];
    geoLocalities.value = [];
    geoDistricts.value = [];
    if (form.state_id) {
        [geoLgas.value, geoLocalities.value] = await Promise.all([
            fetchGeo('geography.lgas', { state_id: form.state_id }),
            fetchGeo('geography.localities', { state_id: form.state_id }),
        ]);
    }
};

const onGeoLgaChange = async () => {
    form.locality_id = '';
    form.district_id = '';
    geoDistricts.value = [];
    if (form.state_id) {
        geoLocalities.value = await fetchGeo('geography.localities', {
            state_id: form.state_id,
            ...(form.lga_id ? { lga_id: form.lga_id } : {}),
        });
    }
};

const onGeoLocalityChange = async () => {
    form.district_id = '';
    geoDistricts.value = [];
    if (form.locality_id) {
        geoDistricts.value = await fetchGeo('geography.districts', { locality_id: form.locality_id });
    }
};

const submitCorrection = () => {
    form.post(route('agent.onboarding.resubmit'), {
        preserveScroll: true,
    });
};

const currentStatus = computed(() => {
    return props.agentProfile?.agent_status || 'pending_review';
});

const timelineSteps = computed(() => {
    const status = currentStatus.value;
    return [
        {
            title: 'Application Lodged',
            desc: props.agentProfile?.submitted_at ? `Submitted on ${props.agentProfile.submitted_at}` : 'Registration credentials submitted',
            completed: true,
            current: false,
        },
        {
            title: 'Compliance & Legal Verification',
            desc: status === 'approved'
                ? `Approved on ${props.agentProfile?.reviewed_at || 'record'}`
                : status === 'correction_required'
                    ? 'Administrator requested clarifications'
                    : status === 'rejected'
                        ? 'Application declined by compliance'
                        : 'Under administrative due diligence',
            completed: status === 'approved',
            current: status === 'pending_review' || status === 'correction_required',
            failed: status === 'rejected' || status === 'correction_required',
        },
        {
            title: 'Syndicate Engine Activation',
            desc: status === 'approved' ? 'Accredited with multi-tier commission capability' : 'Awaiting compliance clearance',
            completed: status === 'approved',
            current: false,
        },
    ];
});
</script>

<template>
    <Head title="Agent Accreditation Status — PropertyPro" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2.5">
                        <Link
                            :href="route('dashboard')"
                            class="text-xs font-semibold text-slate-400 hover:text-slate-600 flex items-center gap-1 transition-colors"
                        >
                            <span>&larr;</span>
                            <span>Dashboard</span>
                        </Link>
                        <span class="text-slate-300">/</span>
                        <h1 class="text-2xl font-black text-slate-900 tracking-tight">Agent Accreditation Desk</h1>
                    </div>
                    <p class="text-xs text-slate-500 mt-1.5">
                        Statutory compliance, professional real estate licensing, and affiliate syndication clearance.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <StatusBadge :status="currentStatus" />
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <!-- Flash Notification Banner -->
                <div v-if="page.props.flash?.success" class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl shadow-sm text-sm font-semibold flex items-center gap-3">
                    <svg class="h-5 w-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span>{{ page.props.flash.success }}</span>
                </div>

                <!-- 1. Compliance Progress Stepper -->
                <FinCard noPadding>
                    <div class="p-6 border-b border-slate-100">
                        <h2 class="text-base font-bold text-slate-900 tracking-tight">Accreditation Lifecycle Progress</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Every institutional partner undergoes rigorous identity, license, and background due diligence.</p>
                    </div>

                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 relative">
                            <div
                                v-for="(step, idx) in timelineSteps"
                                :key="idx"
                                class="flex items-start gap-4 relative"
                            >
                                <div
                                    :class="[
                                        'h-10 w-10 rounded-2xl flex items-center justify-center shrink-0 font-bold text-sm shadow-sm transition-all',
                                        step.completed
                                            ? 'bg-emerald-600 text-white shadow-emerald-600/20'
                                            : step.failed
                                                ? 'bg-amber-500 text-white shadow-amber-500/20'
                                                : step.current
                                                    ? 'bg-blue-600 text-white shadow-blue-600/20 ring-4 ring-blue-100'
                                                    : 'bg-slate-100 text-slate-400'
                                    ]"
                                >
                                    <svg v-if="step.completed" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                    </svg>
                                    <svg v-else-if="step.failed" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                    <span v-else>{{ idx + 1 }}</span>
                                </div>

                                <div class="space-y-1">
                                    <h3 class="text-xs font-bold text-slate-900 leading-tight">{{ step.title }}</h3>
                                    <p class="text-[11px] text-slate-500 leading-relaxed">{{ step.desc }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </FinCard>

                <!-- 2. STATE A: Pending Review -->
                <div v-if="currentStatus === 'pending_review'" class="space-y-6">
                    <div class="bg-gradient-to-br from-slate-900 to-brand-950 text-white rounded-3xl p-6 sm:p-8 shadow-xl border border-slate-800 flex flex-col sm:flex-row sm:items-center gap-6">
                        <div class="h-16 w-16 rounded-2xl bg-amber-500/20 text-amber-400 border border-amber-500/30 flex items-center justify-center shrink-0">
                            <svg class="h-8 w-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div class="space-y-2">
                            <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">
                                Review in Progress
                            </div>
                            <h3 class="text-xl font-bold tracking-tight text-white">Application Under Compliance Audit</h3>
                            <p class="text-xs sm:text-sm text-slate-300 leading-relaxed max-w-xl">
                                Your affiliate credentials were submitted on <strong class="text-white">{{ agentProfile?.submitted_at || 'recently' }}</strong>. Our regulatory compliance desk is currently validating your agency registration and real estate brokerage standing.
                            </p>
                        </div>
                    </div>

                    <FinCard title="Submitted Agency Credentials" subtitle="Information submitted for statutory verification">
                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4 text-xs">
                            <div>
                                <dt class="text-slate-400 font-semibold uppercase tracking-wider text-[10px]">Agency / Brokerage Name</dt>
                                <dd class="font-bold text-slate-900 mt-0.5">{{ agentProfile?.agency_name || 'Individual Affiliate' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400 font-semibold uppercase tracking-wider text-[10px]">Professional License Number</dt>
                                <dd class="font-mono font-bold text-slate-900 mt-0.5">{{ agentProfile?.license_number || 'N/A' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400 font-semibold uppercase tracking-wider text-[10px]">Registered Business Address</dt>
                                <dd class="font-medium text-slate-800 mt-0.5">{{ agentProfile?.business_address || '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400 font-semibold uppercase tracking-wider text-[10px]">Jurisdiction</dt>
                                <dd class="font-medium text-slate-800 mt-0.5">
                                    {{ [agentProfile?.city, agentProfile?.state, agentProfile?.country].filter(Boolean).join(', ') || 'Nigeria' }}
                                </dd>
                            </div>
                        </dl>
                    </FinCard>
                </div>

                <!-- 3. STATE B: Correction Required -->
                <div v-else-if="currentStatus === 'correction_required'" class="space-y-6">
                    <div class="bg-amber-50 border-2 border-amber-300 rounded-3xl p-6 sm:p-8 space-y-4 shadow-sm">
                        <div class="flex items-center gap-3">
                            <div class="p-2.5 bg-amber-100 text-amber-800 rounded-xl">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                </svg>
                            </div>
                            <div>
                                <span class="text-xs font-bold uppercase tracking-wider text-amber-800">Action Required</span>
                                <h3 class="text-lg font-bold text-slate-900">Administrator Requested Corrections</h3>
                            </div>
                        </div>

                        <div class="bg-white/80 p-4 rounded-2xl border border-amber-200 text-xs text-slate-800 space-y-1">
                            <span class="font-bold text-amber-900 block">Feedback from Compliance Officer:</span>
                            <p class="whitespace-pre-line leading-relaxed text-slate-700">
                                {{ agentProfile?.admin_feedback || 'Please update your corporate documentation and business address.' }}
                            </p>
                        </div>
                    </div>

                    <FinCard title="Update & Resubmit Credentials" subtitle="Please review and update the required fields below">
                        <form @submit.prevent="submitCorrection" class="space-y-5">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <InputLabel for="agency_name" value="Agency / Brokerage Name *" />
                                    <TextInput
                                        id="agency_name"
                                        type="text"
                                        class="mt-1 block w-full text-xs"
                                        v-model="form.agency_name"
                                        required
                                    />
                                    <InputError class="mt-1" :message="form.errors.agency_name" />
                                </div>

                                <div>
                                    <InputLabel for="license_number" value="Real Estate License / Registration Number" />
                                    <TextInput
                                        id="license_number"
                                        type="text"
                                        class="mt-1 block w-full text-xs font-mono"
                                        v-model="form.license_number"
                                        placeholder="e.g. BRK-2026-9942"
                                    />
                                    <InputError class="mt-1" :message="form.errors.license_number" />
                                </div>
                            </div>

                            <div>
                                <InputLabel for="business_address" value="Registered Business Address *" />
                                <TextInput
                                    id="business_address"
                                    type="text"
                                    class="mt-1 block w-full text-xs"
                                    v-model="form.business_address"
                                    required
                                />
                                <InputError class="mt-1" :message="form.errors.business_address" />
                            </div>

                            <div v-if="form.errors.geography" class="p-3 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl text-xs font-semibold">
                                {{ form.errors.geography }}
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3.5 bg-slate-50 rounded-xl border border-slate-200/80">
                                <div>
                                    <InputLabel value="Country (Hierarchy)" />
                                    <select v-model="form.country_id" @change="onGeoCountryChange" class="mt-1 block w-full text-xs rounded-xl border-slate-200">
                                        <option value="">Optional Country</option>
                                        <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <InputLabel value="State (Hierarchy)" />
                                    <select v-model="form.state_id" @change="onGeoStateChange" :disabled="!form.country_id" class="mt-1 block w-full text-xs rounded-xl border-slate-200 disabled:bg-slate-100">
                                        <option value="">Optional State</option>
                                        <option v-for="s in geoStates" :key="s.id" :value="s.id">{{ s.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <InputLabel value="LGA" />
                                    <select v-model="form.lga_id" @change="onGeoLgaChange" :disabled="!form.state_id" class="mt-1 block w-full text-xs rounded-xl border-slate-200 disabled:bg-slate-100">
                                        <option value="">Optional LGA</option>
                                        <option v-for="l in geoLgas" :key="l.id" :value="l.id">{{ l.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <InputLabel value="Locality" />
                                    <select v-model="form.locality_id" @change="onGeoLocalityChange" :disabled="!form.state_id" class="mt-1 block w-full text-xs rounded-xl border-slate-200 disabled:bg-slate-100">
                                        <option value="">Optional Locality</option>
                                        <option v-for="loc in geoLocalities" :key="loc.id" :value="loc.id">{{ loc.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <InputLabel value="District" />
                                    <select v-model="form.district_id" :disabled="!form.locality_id" class="mt-1 block w-full text-xs rounded-xl border-slate-200 disabled:bg-slate-100">
                                        <option value="">Optional District</option>
                                        <option v-for="d in geoDistricts" :key="d.id" :value="d.id">{{ d.name }}</option>
                                    </select>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <div>
                                    <InputLabel for="city" value="City *" />
                                    <TextInput
                                        id="city"
                                        type="text"
                                        class="mt-1 block w-full text-xs"
                                        v-model="form.city"
                                        required
                                    />
                                    <InputError class="mt-1" :message="form.errors.city" />
                                </div>

                                <div>
                                    <InputLabel for="state" value="State / Region *" />
                                    <TextInput
                                        id="state"
                                        type="text"
                                        class="mt-1 block w-full text-xs"
                                        v-model="form.state"
                                        required
                                    />
                                    <InputError class="mt-1" :message="form.errors.state" />
                                </div>

                                <div>
                                    <InputLabel for="country" value="Country *" />
                                    <TextInput
                                        id="country"
                                        type="text"
                                        class="mt-1 block w-full text-xs"
                                        v-model="form.country"
                                        required
                                    />
                                    <InputError class="mt-1" :message="form.errors.country" />
                                </div>
                            </div>

                            <div class="pt-3 border-t border-slate-100 flex items-center justify-end">
                                <PrimaryButton :disabled="form.processing" class="text-xs font-bold px-6 py-2.5">
                                    {{ form.processing ? 'Submitting to Review...' : 'Re-Submit Credentials for Approval' }}
                                </PrimaryButton>
                            </div>
                        </form>
                    </FinCard>
                </div>

                <!-- 4. STATE C: Rejected -->
                <div v-else-if="currentStatus === 'rejected'" class="space-y-6">
                    <div class="bg-rose-50 border-2 border-rose-300 rounded-3xl p-6 sm:p-8 space-y-4 shadow-sm">
                        <div class="flex items-center gap-3">
                            <div class="p-2.5 bg-rose-100 text-rose-800 rounded-xl">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </div>
                            <div>
                                <span class="text-xs font-bold uppercase tracking-wider text-rose-800">Application Declined</span>
                                <h3 class="text-lg font-bold text-slate-900">Affiliate Accreditation Declined</h3>
                            </div>
                        </div>

                        <div class="bg-white/80 p-4 rounded-2xl border border-rose-200 text-xs text-slate-800 space-y-1">
                            <span class="font-bold text-rose-900 block">Declination Rationale:</span>
                            <p class="whitespace-pre-line leading-relaxed text-slate-700">
                                {{ agentProfile?.admin_feedback || 'Your application did not satisfy the institutional accreditation requirements.' }}
                            </p>
                        </div>

                        <p class="text-xs text-slate-600">
                            If you believe this decision was reached in error, please contact institutional support at
                            <a href="mailto:compliance@propertypro.com" class="text-blue-600 font-semibold underline">compliance@propertypro.com</a>.
                        </p>
                    </div>
                </div>

                <!-- 5. STATE D: Approved -->
                <div v-else class="space-y-6">
                    <div class="bg-gradient-to-br from-slate-900 to-brand-950 text-white rounded-3xl p-6 sm:p-8 shadow-xl border border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-6">
                        <div class="space-y-3">
                            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                                <svg class="h-3.5 w-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                </svg>
                                <span>Accredited Licensed Partner</span>
                            </div>
                            <h3 class="text-xl sm:text-2xl font-black tracking-tight text-white">Accreditation Approved</h3>
                            <p class="text-xs sm:text-sm text-slate-300 max-w-xl leading-relaxed">
                                Your agency account is fully accredited. You may syndicate luxury fractional real estate, distribute customized referral links, and earn 3-generation affiliate commissions.
                            </p>
                        </div>

                        <Link
                            :href="route('dashboard')"
                            class="px-5 py-3 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-all shadow-md shadow-blue-600/30 text-center shrink-0"
                        >
                            Proceed to Agent Console &rarr;
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
