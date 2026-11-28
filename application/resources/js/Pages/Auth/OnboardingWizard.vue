<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Briefcase,
    Building2,
    Camera,
    CheckCircle2,
    Eye,
    EyeOff,
    FileCheck2,
    FileSignature,
    Landmark,
    ShieldCheck,
    Trash2,
    Upload,
    UserCheck,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({
    onboarding: { type: Object, required: true },
    resumeToken: { type: String, required: true },
    referralPreview: { type: Object, default: null },
    supportedBanks: { type: Array, default: () => [] },
    kycRequirements: { type: Object, required: true },
    agreementsByType: { type: Object, required: true },
});

const stage = ref(props.onboarding.current_stage || 1);
const resumeCopied = ref(false);
const showPassword = ref(false);
const showPasswordConfirm = ref(false);
const profilePhotoPreview = ref(null);
const referralState = ref(props.referralPreview);
const referralChecking = ref(false);

const stage1Form = useForm({
    resume_token: props.resumeToken,
    account_type: props.onboarding.account_type || 'investor',
    referral_code: props.onboarding.referral_code || '',
});

const stage2Form = useForm({
    resume_token: props.resumeToken,
    first_name: props.onboarding.credentials?.first_name || '',
    last_name: props.onboarding.credentials?.last_name || '',
    email: props.onboarding.credentials?.email || '',
    phone: props.onboarding.credentials?.phone || '',
    password: '',
    password_confirmation: '',
});

const stage3Form = useForm({
    resume_token: props.resumeToken,
    date_of_birth: props.onboarding.personal?.date_of_birth || '',
    residential_address: props.onboarding.personal?.residential_address || '',
    state: props.onboarding.personal?.state || 'Lagos',
    lga: props.onboarding.personal?.lga || '',
    city: props.onboarding.personal?.city || '',
    nationality: props.onboarding.personal?.nationality || 'Nigeria',
    agency_name: props.onboarding.personal?.agency_name || '',
    license_number: props.onboarding.personal?.license_number || '',
    profile_photo: null,
});

const stage4Form = useForm({
    resume_token: props.resumeToken,
    bank_code: props.onboarding.bank?.bank_code || '',
    bank_name: props.onboarding.bank?.bank_name || '',
    account_number: '',
    account_name: props.onboarding.bank?.account_name || '',
});

const bankVerifyStatus = ref(props.onboarding.bank?.bank_verification_status || 'unverified');
const bankVerifyMessage = ref('');
const bankVerifying = ref(false);

const uploadedKycDocs = ref({ ...(props.onboarding.kyc?.kyc_documents || {}) });
const kycUploading = ref({});
const kycErrors = ref({});
const stage5Form = useForm({
    resume_token: props.resumeToken,
    nin_number: '',
});

const stage6Form = useForm({
    resume_token: props.resumeToken,
    accepted_consents: [...(props.onboarding.accepted_agreements || [])],
});

const finalForm = useForm({
    resume_token: props.resumeToken,
});

const isAgent = computed(() => stage1Form.account_type === 'agent');

const visibleSteps = computed(() => {
    const base = [
        { stage: 1, title: 'Account Type', subtitle: 'Role & Referral' },
        { stage: 2, title: 'Credentials', subtitle: 'Login Security' },
        { stage: 3, title: 'Personal Info', subtitle: 'Identity & Address' },
    ];
    if (isAgent.value) {
        base.push({ stage: 4, title: 'Bank Details', subtitle: 'NUBAN Payouts' });
    }
    base.push(
        { stage: 5, title: 'KYC Upload', subtitle: 'Private Vault' },
        { stage: 6, title: 'Agreements', subtitle: 'Legal Consents' },
        { stage: 7, title: 'Review', subtitle: 'Final Submit' },
    );
    return base;
});

const currentRequirements = computed(() => props.kycRequirements[stage1Form.account_type] || []);
const currentAgreements = computed(() => props.agreementsByType[stage1Form.account_type] || []);

const passwordStrength = computed(() => {
    const pwd = stage2Form.password || '';
    let score = 0;
    if (pwd.length >= 8) score++;
    if (/[A-Z]/.test(pwd)) score++;
    if (/[a-z]/.test(pwd)) score++;
    if (/[0-9]/.test(pwd)) score++;
    if (/[^A-Za-z0-9]/.test(pwd)) score++;
    const labels = ['Too Weak', 'Weak', 'Fair', 'Good', 'Strong', 'Institutional'];
    return { score, label: labels[score] };
});

const nigerianStates = [
    'Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno',
    'Cross River', 'Delta', 'Ebonyi', 'Edo', 'Ekiti', 'Enugu', 'FCT - Abuja', 'Gombe',
    'Imo', 'Jigawa', 'Kaduna', 'Kano', 'Katsina', 'Kebbi', 'Kogi', 'Kwara', 'Lagos',
    'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo', 'Plateau', 'Rivers', 'Sokoto',
    'Taraba', 'Yobe', 'Zamfara',
];

const copyResumeUrl = () => {
    const url = route('register.resume', props.resumeToken);
    navigator.clipboard?.writeText(url);
    resumeCopied.value = true;
    setTimeout(() => {
        resumeCopied.value = false;
    }, 2500);
};

const verifyReferral = async () => {
    const code = stage1Form.referral_code?.trim();
    if (!code) {
        referralState.value = null;
        return;
    }
    referralChecking.value = true;
    try {
        const res = await fetch(route('register.verify-referral'), {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({ referral_code: code }),
        });
        referralState.value = await res.json();
    } catch {
        referralState.value = { valid: false, message: 'Unable to validate referral code right now.' };
    } finally {
        referralChecking.value = false;
    }
};

const submitStage1 = () => {
    stage1Form.post(route('register.stage.1'), {
        preserveScroll: true,
        onSuccess: () => {
            stage.value = 2;
        },
    });
};

const submitStage2 = () => {
    stage2Form.post(route('register.stage.2'), {
        preserveScroll: true,
        onSuccess: () => {
            stage.value = 3;
        },
    });
};

const onPhotoSelected = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    stage3Form.profile_photo = file;
    profilePhotoPreview.value = URL.createObjectURL(file);
};

const submitStage3 = () => {
    stage3Form.post(route('register.stage.3'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            stage.value = isAgent.value ? 4 : 5;
        },
    });
};

const verifyBankAccount = async () => {
    bankVerifyMessage.value = '';
    if (!stage4Form.bank_code || !/^\d{10}$/.test(stage4Form.account_number)) {
        bankVerifyMessage.value = 'Select a bank and enter a valid 10-digit NUBAN account number.';
        return;
    }
    bankVerifying.value = true;
    try {
        const res = await fetch(route('register.verify-bank'), {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({
                resume_token: props.resumeToken,
                bank_code: stage4Form.bank_code,
                account_number: stage4Form.account_number,
                account_name: stage4Form.account_name,
            }),
        });
        const data = await res.json();
        if (data.verified) {
            bankVerifyStatus.value = data.status;
            stage4Form.account_name = data.account_name || stage4Form.account_name;
            stage4Form.bank_name = data.bank_name || stage4Form.bank_name;
            bankVerifyMessage.value = data.message;
        } else {
            bankVerifyStatus.value = 'failed';
            bankVerifyMessage.value = data.message || 'Verification failed.';
        }
    } catch {
        bankVerifyMessage.value = 'Unable to contact bank verification service.';
    } finally {
        bankVerifying.value = false;
    }
};

const submitStage4 = () => {
    const chosen = props.supportedBanks.find((b) => b.code === stage4Form.bank_code);
    if (chosen) stage4Form.bank_name = chosen.name;

    stage4Form.post(route('register.stage.4'), {
        preserveScroll: true,
        onSuccess: () => {
            stage.value = 5;
        },
    });
};

const uploadKycDoc = async (docType, event) => {
    const file = event.target.files?.[0];
    if (!file) return;
    kycUploading.value[docType] = true;
    kycErrors.value[docType] = '';

    const fd = new FormData();
    fd.append('resume_token', props.resumeToken);
    fd.append('document_type', docType);
    fd.append('document_file', file);
    if (docType === 'nin_evidence' && stage5Form.nin_number) {
        fd.append('document_number', stage5Form.nin_number);
    }

    try {
        const res = await fetch(route('register.kyc.upload'), {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: fd,
        });
        const data = await res.json();
        if (res.ok && data.document) {
            uploadedKycDocs.value[docType] = data.document;
        } else {
            kycErrors.value[docType] = data.message || 'Upload rejected. Use PDF/JPG/PNG up to 10MB.';
        }
    } catch {
        kycErrors.value[docType] = 'Upload failed. Please retry.';
    } finally {
        kycUploading.value[docType] = false;
    }
};

const removeKycDoc = async (docType) => {
    try {
        await fetch(route('register.kyc.remove', docType), {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({ resume_token: props.resumeToken }),
        });
        delete uploadedKycDocs.value[docType];
    } catch {
        kycErrors.value[docType] = 'Could not remove file.';
    }
};

const submitStage5 = () => {
    stage5Form.post(route('register.stage.5'), {
        preserveScroll: true,
        onSuccess: () => {
            stage.value = 6;
        },
    });
};

const toggleAgreement = (type) => {
    const idx = stage6Form.accepted_consents.indexOf(type);
    if (idx === -1) {
        stage6Form.accepted_consents.push(type);
    } else {
        stage6Form.accepted_consents.splice(idx, 1);
    }
};

const submitStage6 = () => {
    stage6Form.post(route('register.stage.6'), {
        preserveScroll: true,
        onSuccess: () => {
            stage.value = 7;
        },
    });
};

const submitFinalApplication = () => {
    finalForm.post(route('register.submit'));
};

const goBack = () => {
    if (stage.value === 5 && !isAgent.value) {
        stage.value = 3;
    } else if (stage.value > 1) {
        stage.value--;
    }
};

const jumpToStage = (target) => {
    if (target === 4 && !isAgent.value) return;
    stage.value = target;
};
</script>

<template>
    <Head title="Join PropertyPro — Onboarding" />

    <div class="min-h-screen grid grid-cols-1 lg:grid-cols-12 bg-white font-sans antialiased">
        <!-- Desktop Split Left Panel (Deep Navy Brand Storytelling) -->
        <aside class="hidden lg:flex lg:col-span-5 flex-col justify-between bg-[#0B192C] text-white p-10 xl:p-14 relative overflow-hidden">
            <div class="absolute -top-24 -left-24 h-80 w-80 bg-blue-600/20 rounded-full blur-3xl pointer-events-none"></div>
            <div class="absolute bottom-0 right-0 h-80 w-80 bg-blue-500/10 rounded-full blur-3xl pointer-events-none"></div>

            <div class="relative z-10 flex items-center justify-between">
                <Link href="/">
                    <ApplicationLogo text-color="text-white" />
                </Link>
                <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-500/20 text-blue-200 border border-blue-400/30">
                    {{ isAgent ? 'Agent Accreditation' : 'Investor Onboarding' }}
                </span>
            </div>

            <div class="relative z-10 space-y-8 my-auto py-8">
                <div class="space-y-3">
                    <h2 class="text-3xl xl:text-4xl font-black tracking-tight leading-tight">
                        Institutional Nigerian Real Estate, <span class="text-blue-400">Built on Trust.</span>
                    </h2>
                    <p class="text-sm text-slate-300 leading-relaxed max-w-md">
                        Complete your verified onboarding once. Encrypted private KYC storage, verifiable NGN accounting, and instant attribution protection.
                    </p>
                </div>

                <!-- Step Progress List on Desktop Sidebar -->
                <ol class="space-y-3">
                    <li
                        v-for="(step, idx) in visibleSteps"
                        :key="step.stage"
                        class="flex items-center gap-3.5 text-xs transition-colors"
                    >
                        <div
                            :class="[
                                'h-7 w-7 rounded-full flex items-center justify-center font-bold border shrink-0',
                                stage === step.stage
                                    ? 'bg-blue-600 border-blue-400 text-white shadow-md shadow-blue-600/40'
                                    : stage > step.stage
                                        ? 'bg-emerald-500/20 border-emerald-400 text-emerald-300'
                                        : 'bg-slate-900/60 border-slate-700 text-slate-400'
                            ]"
                        >
                            <CheckCircle2 v-if="stage > step.stage" class="h-4 w-4" />
                            <span v-else>{{ idx + 1 }}</span>
                        </div>
                        <div>
                            <div :class="stage === step.stage ? 'font-bold text-white' : 'font-semibold text-slate-300'">
                                {{ step.title }}
                            </div>
                            <div class="text-[11px] text-slate-400">{{ step.subtitle }}</div>
                        </div>
                    </li>
                </ol>
            </div>

            <div class="relative z-10 pt-6 border-t border-slate-800/80 space-y-2 text-xs">
                <div class="flex items-center justify-between text-slate-300">
                    <span>Need to finish later?</span>
                    <button
                        type="button"
                        @click="copyResumeUrl"
                        class="text-blue-400 hover:text-blue-300 font-bold underline"
                    >
                        {{ resumeCopied ? 'Resume Link Copied!' : 'Copy Save & Resume Link' }}
                    </button>
                </div>
                <p class="text-[11px] text-slate-400">Encrypted registration progress is retained securely for 7 days.</p>
            </div>
        </aside>

        <!-- Main Step Workspace -->
        <main class="lg:col-span-7 flex flex-col justify-between p-5 sm:p-10 xl:p-14 min-h-screen bg-slate-50/50">
            <!-- Top Mobile Header & Progress -->
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <Link href="/" class="lg:hidden">
                        <ApplicationLogo text-color="text-slate-900" />
                    </Link>
                    <div class="hidden lg:block text-xs font-bold text-slate-500 uppercase tracking-wider">
                        Step {{ visibleSteps.findIndex((s) => s.stage === stage) + 1 }} of {{ visibleSteps.length }}
                    </div>
                    <div class="flex items-center gap-3 text-xs">
                        <button
                            type="button"
                            @click="copyResumeUrl"
                            class="lg:hidden px-3 py-1.5 rounded-lg bg-white border border-slate-200 font-semibold text-slate-700"
                        >
                            {{ resumeCopied ? 'Saved!' : 'Save Link' }}
                        </button>
                        <Link :href="route('login')" class="font-bold text-blue-600 hover:text-blue-700">
                            Sign In
                        </Link>
                    </div>
                </div>

                <!-- Compact Mobile Progress Bar -->
                <div class="lg:hidden space-y-1.5">
                    <div class="flex justify-between text-[11px] font-bold text-slate-600">
                        <span>{{ visibleSteps.find((s) => s.stage === stage)?.title }}</span>
                        <span>{{ visibleSteps.findIndex((s) => s.stage === stage) + 1 }}/{{ visibleSteps.length }}</span>
                    </div>
                    <div class="h-2 bg-slate-200 rounded-full overflow-hidden">
                        <div
                            class="h-full bg-blue-600 transition-all duration-300 motion-reduce:transition-none"
                            :style="{ width: `${((visibleSteps.findIndex((s) => s.stage === stage) + 1) / visibleSteps.length) * 100}%` }"
                        ></div>
                    </div>
                </div>
            </div>

            <!-- Active Stage Container -->
            <div class="max-w-xl w-full mx-auto my-8 bg-white rounded-3xl border border-slate-200/80 shadow-sm p-6 sm:p-8 space-y-6">
                <!-- Global Error Banner -->
                <div v-if="$page.props.errors?.stage || $page.props.errors?.session" class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
                    {{ $page.props.errors.stage || $page.props.errors.session }}
                </div>

                <!-- STAGE 1: ACCOUNT TYPE & REFERRAL -->
                <form v-if="stage === 1" @submit.prevent="submitStage1" class="space-y-6">
                    <div class="space-y-1">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Stage 1</span>
                        <h1 class="text-2xl font-black text-slate-900">How would you like to join PropertyPro?</h1>
                        <p class="text-xs text-slate-500">Choose your onboarding track. Agent partner privileges remain gated until KYC and compliance review.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <button
                            type="button"
                            @click="stage1Form.account_type = 'investor'"
                            :class="[
                                'text-left p-5 rounded-2xl border-2 transition-all space-y-3',
                                stage1Form.account_type === 'investor'
                                    ? 'border-blue-600 bg-blue-50/50 shadow-sm ring-2 ring-blue-500/20'
                                    : 'border-slate-200 hover:border-slate-300 bg-white'
                            ]"
                        >
                            <div class="h-10 w-10 rounded-xl bg-blue-600 text-white flex items-center justify-center">
                                <Building2 class="h-5 w-5" />
                            </div>
                            <div>
                                <div class="font-bold text-sm text-slate-900">Register as an Investor</div>
                                <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                                    Purchase verified properties, fractional units, and track NGN rental yields &amp; titles.
                                </p>
                            </div>
                        </button>

                        <button
                            type="button"
                            @click="stage1Form.account_type = 'agent'"
                            :class="[
                                'text-left p-5 rounded-2xl border-2 transition-all space-y-3',
                                stage1Form.account_type === 'agent'
                                    ? 'border-blue-600 bg-blue-50/50 shadow-sm ring-2 ring-blue-500/20'
                                    : 'border-slate-200 hover:border-slate-300 bg-white'
                            ]"
                        >
                            <div class="h-10 w-10 rounded-xl bg-[#0B192C] text-white flex items-center justify-center">
                                <Briefcase class="h-5 w-5" />
                            </div>
                            <div>
                                <div class="font-bold text-sm text-slate-900">Register as an Agent</div>
                                <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                                    Market verified estates, refer buyers &amp; agents, and earn tiered NGN commissions.
                                </p>
                            </div>
                        </button>
                    </div>

                    <div class="space-y-1.5">
                        <label for="referral_code" class="block text-xs font-bold text-slate-700">Referral Code (Optional)</label>
                        <div class="flex gap-2">
                            <input
                                id="referral_code"
                                v-model="stage1Form.referral_code"
                                type="text"
                                placeholder="e.g. AGENTCODE"
                                class="flex-1 text-xs rounded-xl border-slate-300 font-mono uppercase tracking-wider focus:border-blue-500 focus:ring-blue-500"
                            />
                            <button
                                type="button"
                                @click="verifyReferral"
                                :disabled="referralChecking"
                                class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700"
                            >
                                {{ referralChecking ? '...' : 'Verify' }}
                            </button>
                        </div>
                        <p v-if="stage1Form.errors.referral_code" class="text-xs text-rose-600 font-semibold">{{ stage1Form.errors.referral_code }}</p>
                        <p v-else-if="referralState?.valid && referralState?.sponsor_name" class="text-xs text-emerald-700 font-semibold">
                            ✓ Sponsor confirmed: {{ referralState.sponsor_name }}
                        </p>
                        <p v-else-if="referralState && !referralState.valid" class="text-xs text-rose-600 font-semibold">
                            {{ referralState.message }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="stage1Form.processing"
                        class="w-full py-3.5 px-5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl flex items-center justify-center gap-2 transition disabled:opacity-50"
                    >
                        <span>Continue to Credentials</span>
                        <ArrowRight class="h-4 w-4" />
                    </button>
                </form>

                <!-- STAGE 2: LOGIN CREDENTIALS -->
                <form v-else-if="stage === 2" @submit.prevent="submitStage2" class="space-y-5">
                    <div class="flex items-center gap-3">
                        <div class="h-10 w-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <UserCheck class="h-5 w-5" />
                        </div>
                        <div>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Stage 2</span>
                            <h1 class="text-xl font-black text-slate-900">Login Credentials</h1>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">First Name *</label>
                            <input v-model="stage2Form.first_name" type="text" required class="w-full text-xs rounded-xl border-slate-300" />
                            <p v-if="stage2Form.errors.first_name" class="text-rose-600 mt-1">{{ stage2Form.errors.first_name }}</p>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Last Name *</label>
                            <input v-model="stage2Form.last_name" type="text" required class="w-full text-xs rounded-xl border-slate-300" />
                            <p v-if="stage2Form.errors.last_name" class="text-rose-600 mt-1">{{ stage2Form.errors.last_name }}</p>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Email Address *</label>
                            <input v-model="stage2Form.email" type="email" required class="w-full text-xs rounded-xl border-slate-300" />
                            <p v-if="stage2Form.errors.email" class="text-rose-600 mt-1">{{ stage2Form.errors.email }}</p>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Phone Number *</label>
                            <input v-model="stage2Form.phone" type="tel" required placeholder="+234 800 000 0000" class="w-full text-xs rounded-xl border-slate-300" />
                            <p v-if="stage2Form.errors.phone" class="text-rose-600 mt-1">{{ stage2Form.errors.phone }}</p>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Password *</label>
                            <div class="relative">
                                <input
                                    v-model="stage2Form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    class="w-full text-xs rounded-xl border-slate-300 pr-9"
                                />
                                <button type="button" @click="showPassword = !showPassword" class="absolute inset-y-0 right-2.5 flex items-center text-slate-400">
                                    <EyeOff v-if="showPassword" class="h-4 w-4" />
                                    <Eye v-else class="h-4 w-4" />
                                </button>
                            </div>
                            <p v-if="stage2Form.errors.password" class="text-rose-600 mt-1">{{ stage2Form.errors.password }}</p>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Confirm Password *</label>
                            <div class="relative">
                                <input
                                    v-model="stage2Form.password_confirmation"
                                    :type="showPasswordConfirm ? 'text' : 'password'"
                                    required
                                    class="w-full text-xs rounded-xl border-slate-300 pr-9"
                                />
                                <button type="button" @click="showPasswordConfirm = !showPasswordConfirm" class="absolute inset-y-0 right-2.5 flex items-center text-slate-400">
                                    <EyeOff v-if="showPasswordConfirm" class="h-4 w-4" />
                                    <Eye v-else class="h-4 w-4" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-[11px] space-y-1.5">
                        <div class="flex justify-between font-bold text-slate-700">
                            <span>Password Strength</span>
                            <span>{{ passwordStrength.label }}</span>
                        </div>
                        <div class="h-1.5 bg-slate-200 rounded-full overflow-hidden">
                            <div class="h-full bg-blue-600 transition-all" :style="{ width: `${(passwordStrength.score / 5) * 100}%` }"></div>
                        </div>
                        <p class="text-slate-500">Use at least 8 characters with uppercase, lowercase, numbers, and a symbol.</p>
                    </div>

                    <div class="flex items-center justify-between gap-3 pt-2">
                        <button type="button" @click="goBack" class="px-4 py-3 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 flex items-center gap-1.5">
                            <ArrowLeft class="h-4 w-4" /> Back
                        </button>
                        <button type="submit" :disabled="stage2Form.processing" class="flex-1 py-3 px-5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl flex items-center justify-center gap-2 disabled:opacity-50">
                            <span>Continue to Personal Info</span> <ArrowRight class="h-4 w-4" />
                        </button>
                    </div>
                </form>

                <!-- STAGE 3: PERSONAL INFORMATION -->
                <form v-else-if="stage === 3" @submit.prevent="submitStage3" class="space-y-5 text-xs">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Stage 3</span>
                        <h1 class="text-xl font-black text-slate-900">Personal &amp; Residential Details</h1>
                        <p class="text-xs text-slate-500">Required for Nigerian property title instruments and compliance records.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Date of Birth *</label>
                            <input v-model="stage3Form.date_of_birth" type="date" required class="w-full text-xs rounded-xl border-slate-300" />
                            <p v-if="stage3Form.errors.date_of_birth" class="text-rose-600 mt-1">{{ stage3Form.errors.date_of_birth }}</p>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Nationality *</label>
                            <input v-model="stage3Form.nationality" type="text" required class="w-full text-xs rounded-xl border-slate-300" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold text-slate-700 mb-1">Residential Address *</label>
                            <input v-model="stage3Form.residential_address" type="text" required class="w-full text-xs rounded-xl border-slate-300" />
                            <p v-if="stage3Form.errors.residential_address" class="text-rose-600 mt-1">{{ stage3Form.errors.residential_address }}</p>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">State *</label>
                            <select v-model="stage3Form.state" required class="w-full text-xs rounded-xl border-slate-300">
                                <option v-for="st in nigerianStates" :key="st" :value="st">{{ st }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">LGA *</label>
                            <input v-model="stage3Form.lga" type="text" required placeholder="e.g. Eti-Osa" class="w-full text-xs rounded-xl border-slate-300" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">City *</label>
                            <input v-model="stage3Form.city" type="text" required placeholder="e.g. Lagos" class="w-full text-xs rounded-xl border-slate-300" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Profile Photo (Optional)</label>
                            <label class="flex items-center gap-2 px-3 py-2 border border-dashed border-slate-300 rounded-xl cursor-pointer hover:bg-slate-50">
                                <Camera class="h-4 w-4 text-blue-600 shrink-0" />
                                <span class="truncate text-slate-600">{{ stage3Form.profile_photo?.name || onboarding.personal?.profile_photo_name || 'Upload or Capture' }}</span>
                                <input type="file" accept="image/*" capture="user" @change="onPhotoSelected" class="hidden" />
                            </label>
                        </div>

                        <template v-if="isAgent">
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Agency / Practice Name</label>
                                <input v-model="stage3Form.agency_name" type="text" placeholder="Optional for solo partners" class="w-full text-xs rounded-xl border-slate-300" />
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Broker License No.</label>
                                <input v-model="stage3Form.license_number" type="text" placeholder="Optional" class="w-full text-xs rounded-xl border-slate-300" />
                            </div>
                        </template>
                    </div>

                    <div class="flex items-center justify-between gap-3 pt-2">
                        <button type="button" @click="goBack" class="px-4 py-3 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 flex items-center gap-1.5">
                            <ArrowLeft class="h-4 w-4" /> Back
                        </button>
                        <button type="submit" :disabled="stage3Form.processing" class="flex-1 py-3 px-5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl flex items-center justify-center gap-2 disabled:opacity-50">
                            <span>{{ isAgent ? 'Continue to Bank Details' : 'Continue to KYC Upload' }}</span> <ArrowRight class="h-4 w-4" />
                        </button>
                    </div>
                </form>

                <!-- STAGE 4: BANK DETAILS (AGENT ONLY) -->
                <form v-else-if="stage === 4 && isAgent" @submit.prevent="submitStage4" class="space-y-5 text-xs">
                    <div class="flex items-center gap-3">
                        <div class="h-10 w-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <Landmark class="h-5 w-5" />
                        </div>
                        <div>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Stage 4 — Agent Only</span>
                            <h1 class="text-xl font-black text-slate-900">Commission Payout Bank Account</h1>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Nigerian Commercial Bank *</label>
                            <select v-model="stage4Form.bank_code" required class="w-full text-xs rounded-xl border-slate-300">
                                <option value="">Select Bank</option>
                                <option v-for="bank in supportedBanks" :key="bank.code" :value="bank.code">{{ bank.name }}</option>
                            </select>
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">10-Digit NUBAN Account Number *</label>
                            <div class="flex gap-2">
                                <input v-model="stage4Form.account_number" type="text" maxlength="10" required placeholder="0123456789" class="flex-1 text-xs rounded-xl border-slate-300 font-mono" />
                                <button
                                    type="button"
                                    @click="verifyBankAccount"
                                    :disabled="bankVerifying"
                                    class="px-4 py-2 rounded-xl bg-[#0B192C] text-white font-bold hover:bg-slate-800 disabled:opacity-50"
                                >
                                    {{ bankVerifying ? 'Verifying...' : 'Verify Account' }}
                                </button>
                            </div>
                            <p v-if="stage4Form.errors.account_number" class="text-rose-600 mt-1">{{ stage4Form.errors.account_number }}</p>
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Account Name *</label>
                            <input v-model="stage4Form.account_name" type="text" required class="w-full text-xs rounded-xl border-slate-300" />
                            <p v-if="bankVerifyMessage" :class="bankVerifyStatus === 'failed' ? 'text-rose-600' : 'text-emerald-700'" class="mt-1 font-semibold">
                                {{ bankVerifyMessage }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-3 pt-2">
                        <button type="button" @click="goBack" class="px-4 py-3 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 flex items-center gap-1.5">
                            <ArrowLeft class="h-4 w-4" /> Back
                        </button>
                        <button type="submit" :disabled="stage4Form.processing" class="flex-1 py-3 px-5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl flex items-center justify-center gap-2 disabled:opacity-50">
                            <span>Continue to KYC Upload</span> <ArrowRight class="h-4 w-4" />
                        </button>
                    </div>
                </form>

                <!-- STAGE 5: KYC DOCUMENT UPLOAD -->
                <form v-else-if="stage === 5" @submit.prevent="submitStage5" class="space-y-5 text-xs">
                    <div class="flex items-center gap-3">
                        <div class="h-10 w-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <ShieldCheck class="h-5 w-5" />
                        </div>
                        <div>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Stage {{ isAgent ? 5 : 4 }}</span>
                            <h1 class="text-xl font-black text-slate-900">KYC Verification Documents</h1>
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">11-Digit NIN (Hashed securely, optional if uploading slip)</label>
                        <input v-model="stage5Form.nin_number" type="text" maxlength="11" placeholder="12345678901" class="w-full text-xs rounded-xl border-slate-300 font-mono" />
                        <p v-if="stage5Form.errors.nin_number" class="text-rose-600 mt-1">{{ stage5Form.errors.nin_number }}</p>
                    </div>

                    <div v-if="stage5Form.errors.kyc_documents" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-semibold">
                        {{ stage5Form.errors.kyc_documents }}
                    </div>

                    <div class="space-y-3">
                        <div
                            v-for="req in currentRequirements"
                            :key="req.document_type"
                            class="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-2"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <span class="font-bold text-slate-900">{{ req.label }}</span>
                                    <span v-if="req.is_required" class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700">Required</span>
                                    <span v-else class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-600">Optional</span>
                                    <p class="text-[11px] text-slate-500 mt-0.5">{{ req.description }}</p>
                                </div>
                            </div>

                            <div v-if="uploadedKycDocs[req.document_type]" class="flex items-center justify-between bg-white px-3 py-2 rounded-xl border border-emerald-200">
                                <div class="flex items-center gap-2 text-emerald-700 font-semibold truncate">
                                    <FileCheck2 class="h-4 w-4 shrink-0" />
                                    <span class="truncate">{{ uploadedKycDocs[req.document_type].original_name }}</span>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <label class="text-blue-600 font-bold cursor-pointer hover:underline">
                                        Replace
                                        <input type="file" accept="image/*,.pdf" capture="environment" @change="uploadKycDoc(req.document_type, $event)" class="hidden" />
                                    </label>
                                    <button type="button" @click="removeKycDoc(req.document_type)" class="text-rose-600 hover:text-rose-800">
                                        <Trash2 class="h-4 w-4" />
                                    </button>
                                </div>
                            </div>

                            <label v-else class="flex items-center justify-center gap-2 py-3 px-4 rounded-xl border border-dashed border-slate-300 bg-white hover:border-blue-400 cursor-pointer text-slate-600 font-semibold">
                                <Upload class="h-4 w-4 text-blue-600" />
                                <span>{{ kycUploading[req.document_type] ? 'Uploading privately...' : 'Select File or Use Camera (PDF, JPG, PNG)' }}</span>
                                <input type="file" accept="image/*,.pdf" capture="environment" @change="uploadKycDoc(req.document_type, $event)" class="hidden" />
                            </label>

                            <p v-if="kycErrors[req.document_type]" class="text-rose-600 font-semibold">{{ kycErrors[req.document_type] }}</p>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-3 pt-2">
                        <button type="button" @click="goBack" class="px-4 py-3 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 flex items-center gap-1.5">
                            <ArrowLeft class="h-4 w-4" /> Back
                        </button>
                        <button type="submit" :disabled="stage5Form.processing" class="flex-1 py-3 px-5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl flex items-center justify-center gap-2 disabled:opacity-50">
                            <span>Continue to Agreements</span> <ArrowRight class="h-4 w-4" />
                        </button>
                    </div>
                </form>

                <!-- STAGE 6: TERMS & AGREEMENTS -->
                <form v-else-if="stage === 6" @submit.prevent="submitStage6" class="space-y-5 text-xs">
                    <div class="flex items-center gap-3">
                        <div class="h-10 w-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <FileSignature class="h-5 w-5" />
                        </div>
                        <div>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Stage {{ isAgent ? 6 : 5 }}</span>
                            <h1 class="text-xl font-black text-slate-900">Terms &amp; Legal Consents</h1>
                        </div>
                    </div>

                    <div v-if="stage6Form.errors.agreements" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-semibold">
                        {{ stage6Form.errors.agreements }}
                    </div>

                    <div class="space-y-3">
                        <label
                            v-for="ag in currentAgreements"
                            :key="ag.type"
                            class="flex items-start gap-3 p-4 rounded-2xl border border-slate-200 hover:border-blue-300 cursor-pointer bg-slate-50/50"
                        >
                            <input
                                type="checkbox"
                                :checked="stage6Form.accepted_consents.includes(ag.type)"
                                @change="toggleAgreement(ag.type)"
                                class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                            />
                            <div>
                                <div class="font-bold text-slate-900">{{ ag.title }} <span class="text-[10px] font-mono text-slate-400">v{{ ag.version }}</span></div>
                                <p class="text-[11px] text-slate-500 mt-0.5">I have read and accept the onboarding agreement for my PropertyPro {{ stage1Form.account_type }} account.</p>
                            </div>
                        </label>
                    </div>

                    <div class="flex items-center justify-between gap-3 pt-2">
                        <button type="button" @click="goBack" class="px-4 py-3 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 flex items-center gap-1.5">
                            <ArrowLeft class="h-4 w-4" /> Back
                        </button>
                        <button type="submit" :disabled="stage6Form.processing" class="flex-1 py-3 px-5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl flex items-center justify-center gap-2 disabled:opacity-50">
                            <span>Continue to Review</span> <ArrowRight class="h-4 w-4" />
                        </button>
                    </div>
                </form>

                <!-- STAGE 7: REVIEW & FINAL SUBMIT -->
                <div v-else class="space-y-5 text-xs">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Final Step</span>
                        <h1 class="text-xl font-black text-slate-900">Review &amp; Submit Application</h1>
                        <p class="text-xs text-slate-500">Verify all details before submitting. Passwords are encrypted and hidden.</p>
                    </div>

                    <div v-if="$page.props.errors?.email || $page.props.errors?.phone || $page.props.errors?.kyc_documents" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-semibold">
                        {{ $page.props.errors.email || $page.props.errors.phone || $page.props.errors.kyc_documents }}
                    </div>

                    <div class="space-y-3">
                        <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 flex justify-between items-start">
                            <div>
                                <div class="font-bold text-slate-800">Account Track &amp; Referral</div>
                                <div class="text-slate-600 mt-0.5 capitalize">{{ stage1Form.account_type }} Account {{ stage1Form.referral_code ? `• Sponsor: ${stage1Form.referral_code}` : '' }}</div>
                            </div>
                            <button type="button" @click="jumpToStage(1)" class="text-blue-600 font-bold hover:underline">Edit</button>
                        </div>

                        <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 flex justify-between items-start">
                            <div>
                                <div class="font-bold text-slate-800">Credentials &amp; Identity</div>
                                <div class="text-slate-600 mt-0.5">{{ stage2Form.first_name }} {{ stage2Form.last_name }} • {{ stage2Form.email }} • {{ stage2Form.phone }}</div>
                            </div>
                            <button type="button" @click="jumpToStage(2)" class="text-blue-600 font-bold hover:underline">Edit</button>
                        </div>

                        <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 flex justify-between items-start">
                            <div>
                                <div class="font-bold text-slate-800">Residential Details</div>
                                <div class="text-slate-600 mt-0.5">{{ stage3Form.residential_address }}, {{ stage3Form.city }}, {{ stage3Form.state }} ({{ stage3Form.nationality }})</div>
                            </div>
                            <button type="button" @click="jumpToStage(3)" class="text-blue-600 font-bold hover:underline">Edit</button>
                        </div>

                        <div v-if="isAgent" class="p-4 rounded-2xl bg-slate-50 border border-slate-200 flex justify-between items-start">
                            <div>
                                <div class="font-bold text-slate-800">Payout Bank Account</div>
                                <div class="text-slate-600 mt-0.5">{{ stage4Form.bank_name || stage4Form.bank_code }} • {{ stage4Form.account_name }} (****{{ stage4Form.account_number.slice(-4) || onboarding.bank?.account_number_last4 }})</div>
                            </div>
                            <button type="button" @click="jumpToStage(4)" class="text-blue-600 font-bold hover:underline">Edit</button>
                        </div>

                        <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 flex justify-between items-start">
                            <div>
                                <div class="font-bold text-slate-800">KYC Vault Uploads</div>
                                <div class="text-slate-600 mt-0.5">{{ Object.keys(uploadedKycDocs).length }} document(s) staged securely</div>
                            </div>
                            <button type="button" @click="jumpToStage(5)" class="text-blue-600 font-bold hover:underline">Edit</button>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-3 pt-2">
                        <button type="button" @click="goBack" class="px-4 py-3 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 flex items-center gap-1.5">
                            <ArrowLeft class="h-4 w-4" /> Back
                        </button>
                        <button
                            type="button"
                            @click="submitFinalApplication"
                            :disabled="finalForm.processing"
                            class="flex-1 py-3.5 px-5 bg-[#0B192C] hover:bg-blue-700 text-white text-xs font-bold rounded-xl flex items-center justify-center gap-2 shadow-sm disabled:opacity-50"
                        >
                            <span>{{ finalForm.processing ? 'Submitting Application...' : 'Submit Onboarding Application' }}</span>
                            <CheckCircle2 class="h-4 w-4" />
                        </button>
                    </div>
                </div>
            </div>

            <footer class="text-center text-[11px] text-slate-400">
                Protected by AES-256 private document storage &amp; double-entry NGN ledger governance.
            </footer>
        </main>
    </div>
</template>
