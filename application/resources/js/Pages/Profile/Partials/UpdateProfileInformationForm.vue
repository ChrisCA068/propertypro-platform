<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const user = usePage().props.auth.user;
const copied = ref(false);

const form = useForm({
    first_name: user.first_name || '',
    last_name: user.last_name || '',
    email: user.email || '',
    phone: user.phone || '',
    date_of_birth: user.date_of_birth || '',
    residential_address: user.residential_address || '',
    state: user.state || '',
    lga: user.lga || '',
    city: user.city || '',
    nationality: user.nationality || 'Nigeria',
});

const copyReferral = () => {
    if (!user.referral_code) return;
    navigator.clipboard.writeText(user.referral_code);
    copied.value = true;
    setTimeout(() => {
        copied.value = false;
    }, 2000);
};
</script>

<template>
    <section>
        <!-- Referral Code Strip if present -->
        <div v-if="user.referral_code" class="mb-6 p-4 bg-blue-50/60 border border-blue-200/80 rounded-2xl flex items-center justify-between">
            <div>
                <span class="text-[10px] font-bold text-blue-800 uppercase tracking-wider block">Your Investor Referral Code</span>
                <div class="text-lg font-mono font-bold text-blue-950 mt-0.5 tracking-widest">{{ user.referral_code }}</div>
            </div>
            <button
                type="button"
                @click="copyReferral"
                class="px-3.5 py-1.5 text-xs font-bold rounded-xl bg-blue-600 text-white hover:bg-blue-500 transition shadow-sm shadow-blue-500/20"
            >
                {{ copied ? 'Copied!' : 'Copy Code' }}
            </button>
        </div>

        <form
            @submit.prevent="form.patch(route('profile.update'))"
            class="space-y-5"
        >
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="first_name" value="First Name" />
                    <TextInput
                        id="first_name"
                        type="text"
                        class="mt-1 block w-full rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500 text-xs"
                        v-model="form.first_name"
                        required
                        autocomplete="given-name"
                    />
                    <InputError class="mt-1.5" :message="form.errors.first_name" />
                </div>

                <div>
                    <InputLabel for="last_name" value="Last Name" />
                    <TextInput
                        id="last_name"
                        type="text"
                        class="mt-1 block w-full rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500 text-xs"
                        v-model="form.last_name"
                        required
                        autocomplete="family-name"
                    />
                    <InputError class="mt-1.5" :message="form.errors.last_name" />
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="email" value="Email Address" />
                    <TextInput
                        id="email"
                        type="email"
                        class="mt-1 block w-full rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500 text-xs"
                        v-model="form.email"
                        required
                        autocomplete="username"
                    />
                    <InputError class="mt-1.5" :message="form.errors.email" />
                </div>

                <div>
                    <InputLabel for="phone" value="Phone Number" />
                    <TextInput
                        id="phone"
                        type="tel"
                        class="mt-1 block w-full rounded-xl border-slate-300 focus:ring-blue-500 focus:border-blue-500 text-xs"
                        v-model="form.phone"
                        placeholder="+234 800 000 0000"
                        autocomplete="tel"
                    />
                    <InputError class="mt-1.5" :message="form.errors.phone" />
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="date_of_birth" value="Date of Birth" />
                    <TextInput id="date_of_birth" type="date" class="mt-1 block w-full rounded-xl border-slate-300 text-xs" v-model="form.date_of_birth" />
                    <InputError class="mt-1.5" :message="form.errors.date_of_birth" />
                </div>
                <div>
                    <InputLabel for="nationality" value="Nationality" />
                    <TextInput id="nationality" type="text" class="mt-1 block w-full rounded-xl border-slate-300 text-xs" v-model="form.nationality" />
                    <InputError class="mt-1.5" :message="form.errors.nationality" />
                </div>
                <div class="md:col-span-2">
                    <InputLabel for="residential_address" value="Residential Address" />
                    <TextInput id="residential_address" type="text" class="mt-1 block w-full rounded-xl border-slate-300 text-xs" v-model="form.residential_address" />
                    <InputError class="mt-1.5" :message="form.errors.residential_address" />
                </div>
                <div>
                    <InputLabel for="state" value="State" />
                    <TextInput id="state" type="text" class="mt-1 block w-full rounded-xl border-slate-300 text-xs" v-model="form.state" />
                    <InputError class="mt-1.5" :message="form.errors.state" />
                </div>
                <div>
                    <InputLabel for="lga" value="LGA" />
                    <TextInput id="lga" type="text" class="mt-1 block w-full rounded-xl border-slate-300 text-xs" v-model="form.lga" />
                    <InputError class="mt-1.5" :message="form.errors.lga" />
                </div>
                <div>
                    <InputLabel for="city" value="City" />
                    <TextInput id="city" type="text" class="mt-1 block w-full rounded-xl border-slate-300 text-xs" v-model="form.city" />
                    <InputError class="mt-1.5" :message="form.errors.city" />
                </div>
            </div>

            <div v-if="mustVerifyEmail && !user.email_verified" class="p-3 bg-amber-50 rounded-xl border border-amber-200">
                <p class="text-xs text-amber-800">
                    Your email address is unverified.
                    <Link
                        :href="route('verification.send')"
                        method="post"
                        as="button"
                        class="rounded-md text-xs font-bold text-blue-600 underline hover:text-blue-800 focus:outline-none ml-1"
                    >
                        Click here to re-send verification link.
                    </Link>
                </p>

                <div
                    v-show="status === 'verification-link-sent'"
                    class="mt-1.5 text-xs font-bold text-emerald-600"
                >
                    A new verification link has been sent to your email address.
                </div>
            </div>

            <div class="flex items-center gap-4 pt-2">
                <PrimaryButton :disabled="form.processing" class="rounded-xl px-5 py-2.5 text-xs font-bold bg-blue-600 hover:bg-blue-500 shadow-sm shadow-blue-500/20">
                    Save Changes
                </PrimaryButton>

                <Transition
                    enter-active-class="transition ease-in-out"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out"
                    leave-to-class="opacity-0"
                >
                    <p
                        v-if="form.recentlySuccessful"
                        class="text-xs font-bold text-emerald-600 flex items-center gap-1"
                    >
                        <span>✓</span> Saved successfully.
                    </p>
                </Transition>
            </div>
        </form>
    </section>
</template>
