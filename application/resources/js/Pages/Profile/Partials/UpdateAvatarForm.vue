<script setup>
import { computed, ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';

const user = computed(() => usePage().props.auth.user || {});
const previewUrl = ref(null);
const fileInput = ref(null);

const form = useForm({
    avatar: null,
});

const onFileChange = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    form.avatar = file;
    previewUrl.value = URL.createObjectURL(file);
};

const submit = () => {
    form.post(route('profile.avatar.update'), {
        preserveScroll: true,
        onSuccess: () => {
            previewUrl.value = null;
            if (fileInput.value) fileInput.value.value = '';
        },
    });
};

const removeAvatar = () => {
    router.delete(route('profile.avatar.destroy'), {
        preserveScroll: true,
        onSuccess: () => {
            previewUrl.value = null;
        },
    });
};
</script>

<template>
    <section class="glass-card p-6">
        <header>
            <h2 class="text-base font-bold text-slate-900">Profile Picture</h2>
            <p class="mt-1 text-xs text-slate-500">
                Upload a JPEG, PNG, or WebP portrait (max 2MB).
            </p>
        </header>

        <div class="mt-5 flex flex-col sm:flex-row sm:items-center gap-5">
            <div class="h-20 w-20 rounded-2xl overflow-hidden bg-slate-100 border border-slate-200 flex items-center justify-center shrink-0">
                <img
                    v-if="previewUrl || user.avatar_url"
                    :src="previewUrl || user.avatar_url"
                    alt="Profile picture"
                    class="h-full w-full object-cover"
                />
                <span v-else class="text-xl font-black text-slate-400">
                    {{ (user.name || 'U').charAt(0).toUpperCase() }}
                </span>
            </div>

            <form @submit.prevent="submit" class="flex flex-wrap items-center gap-3">
                <input
                    ref="fileInput"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    @change="onFileChange"
                    class="text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100"
                />

                <button
                    v-if="form.avatar"
                    type="submit"
                    :disabled="form.processing"
                    class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 disabled:opacity-50 text-white text-xs font-bold transition-colors"
                >
                    {{ form.processing ? 'Uploading...' : 'Save Photo' }}
                </button>

                <button
                    v-if="user.avatar_url"
                    type="button"
                    @click="removeAvatar"
                    class="px-3 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold transition-colors"
                >
                    Remove
                </button>
            </form>
        </div>

        <p v-if="form.errors.avatar" class="mt-2 text-xs text-rose-600">{{ form.errors.avatar }}</p>
    </section>
</template>
