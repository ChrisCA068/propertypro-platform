<script setup>
import { usePage } from '@inertiajs/vue3';
import { AlertCircle, CheckCircle2, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    includeFlash: {
        type: Boolean,
        default: true,
    },
    errorKeys: {
        type: Array,
        default: () => [],
    },
    localWarning: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['dismiss-warning']);

const page = usePage();
const dismissedSuccess = ref(false);
const dismissedError = ref(false);

const successMessage = computed(() => {
    if (!props.includeFlash || dismissedSuccess.value) return '';
    return page.props.flash?.success || '';
});

const errorMessage = computed(() => {
    if (dismissedError.value) return '';
    if (props.includeFlash && page.props.flash?.error) return page.props.flash.error;
    const errors = page.props.errors || {};
    for (const key of props.errorKeys) {
        if (errors[key]) return errors[key];
    }
    return '';
});

watch(
    () => page.props.flash?.success,
    () => {
        dismissedSuccess.value = false;
    },
);

watch(
    () => [page.props.flash?.error, page.props.errors],
    () => {
        dismissedError.value = false;
    },
    { deep: true },
);
</script>

<template>
    <div v-if="successMessage || errorMessage || localWarning" class="space-y-3">
        <div
            v-if="successMessage"
            role="status"
            aria-live="polite"
            class="flex items-start justify-between gap-3 p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs sm:text-sm font-semibold shadow-sm"
        >
            <div class="flex items-start gap-2.5">
                <CheckCircle2 class="h-4 w-4 sm:h-5 sm:w-5 text-emerald-600 shrink-0 mt-0.5" />
                <span>{{ successMessage }}</span>
            </div>
            <button
                type="button"
                @click="dismissedSuccess = true"
                class="text-emerald-600 hover:text-emerald-900 p-0.5 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500"
                aria-label="Dismiss success notification"
            >
                <X class="h-4 w-4" />
            </button>
        </div>

        <div
            v-if="errorMessage"
            role="alert"
            aria-live="assertive"
            class="flex items-start justify-between gap-3 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm font-semibold shadow-sm"
        >
            <div class="flex items-start gap-2.5">
                <AlertCircle class="h-4 w-4 sm:h-5 sm:w-5 text-rose-600 shrink-0 mt-0.5" />
                <span>{{ errorMessage }}</span>
            </div>
            <button
                type="button"
                @click="dismissedError = true"
                class="text-rose-600 hover:text-rose-900 p-0.5 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500"
                aria-label="Dismiss error notification"
            >
                <X class="h-4 w-4" />
            </button>
        </div>

        <div
            v-if="localWarning"
            role="alert"
            aria-live="polite"
            class="flex items-start justify-between gap-3 p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs sm:text-sm font-semibold shadow-sm"
        >
            <div class="flex items-start gap-2.5">
                <AlertCircle class="h-4 w-4 sm:h-5 sm:w-5 text-amber-600 shrink-0 mt-0.5" />
                <span>{{ localWarning }}</span>
            </div>
            <button
                type="button"
                @click="emit('dismiss-warning')"
                class="text-amber-700 hover:text-amber-950 p-0.5 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
                aria-label="Dismiss warning notification"
            >
                <X class="h-4 w-4" />
            </button>
        </div>
    </div>
</template>
