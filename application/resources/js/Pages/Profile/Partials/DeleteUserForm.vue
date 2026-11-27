<script setup>
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';

const confirmingUserDeletion = ref(false);
const passwordInput = ref(null);

const form = useForm({
    password: '',
});

const confirmUserDeletion = () => {
    confirmingUserDeletion.value = true;

    nextTick(() => passwordInput.value.focus());
};

const deleteUser = () => {
    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => passwordInput.value.focus(),
        onFinish: () => form.reset(),
    });
};

const closeModal = () => {
    confirmingUserDeletion.value = false;

    form.clearErrors();
    form.reset();
};
</script>

<template>
    <section class="space-y-4">
        <p class="text-xs text-slate-500 leading-relaxed">
            Once your account is deleted, all associated profile data will be permanently purged in accordance with our data retention policy. Legally executed property deed records held by the registry will remain archived as required by statutory law.
        </p>

        <DangerButton @click="confirmUserDeletion" class="rounded-xl px-4 py-2.5 text-xs font-bold">
            Delete Account
        </DangerButton>

        <Modal :show="confirmingUserDeletion" @close="closeModal">
            <div class="p-6 space-y-4">
                <div class="space-y-1">
                    <h2 class="text-base font-bold text-slate-900">
                        Are you sure you want to delete your account?
                    </h2>
                    <p class="text-xs text-slate-500 leading-relaxed">
                        Please enter your account password to confirm permanent account deletion.
                    </p>
                </div>

                <div>
                    <InputLabel for="password" value="Password" class="sr-only" />

                    <TextInput
                        id="password"
                        ref="passwordInput"
                        v-model="form.password"
                        type="password"
                        class="mt-1 block w-full rounded-xl border-slate-300 focus:ring-rose-500 focus:border-rose-500 text-xs"
                        placeholder="Enter your current password"
                        @keyup.enter="deleteUser"
                    />

                    <InputError :message="form.errors.password" class="mt-2" />
                </div>

                <div class="flex justify-end gap-3 pt-2">
                    <SecondaryButton @click="closeModal" class="rounded-xl text-xs font-bold">
                        Cancel
                    </SecondaryButton>

                    <DangerButton
                        class="rounded-xl text-xs font-bold"
                        :class="{ 'opacity-25': form.processing }"
                        :disabled="form.processing"
                        @click="deleteUser"
                    >
                        Permanently Delete Account
                    </DangerButton>
                </div>
            </div>
        </Modal>
    </section>
</template>
