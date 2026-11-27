<script setup>
import { computed } from 'vue';

const props = defineProps({
    status: {
        type: String,
        required: true,
    },
    label: {
        type: String,
        default: '',
    },
    pulse: {
        type: Boolean,
        default: false,
    },
    size: {
        type: String,
        default: 'md', // 'sm', 'md', 'lg'
    },
});

const normalizedStatus = computed(() => (props.status || '').toLowerCase().replace(/[\s-]/g, '_'));

const displayLabel = computed(() => {
    if (props.label) return props.label;
    return (props.status || '').replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
});

const styleConfig = computed(() => {
    const s = normalizedStatus.value;

    // Success / Cleared / Confirmed
    if (['active', 'cleared_for_fractional_sale', 'legally_confirmed', 'confirmed', 'verified', 'distributed', 'completed', 'approved', 'credited'].includes(s)) {
        return {
            bg: 'bg-emerald-50 text-emerald-700 border-emerald-200/80',
            dot: 'bg-emerald-500',
        };
    }

    // Warning / Pending / Staged
    if (['pending', 'pending_payment', 'pending_review', 'pending_verification', 'pending_documentation', 'escrow_held', 'staged', 'calculated', 'correction_required', 'pending_due_diligence'].includes(s)) {
        return {
            bg: 'bg-amber-50 text-amber-700 border-amber-200/80',
            dot: 'bg-amber-500',
        };
    }

    // Info / Blue
    if (['proposed', 'allotted', 'whole', 'fractional', 'title_verified', 'scheduled'].includes(s)) {
        return {
            bg: 'bg-blue-50 text-blue-700 border-blue-200/80',
            dot: 'bg-blue-500',
        };
    }

    // Danger / Rejected / Restrict
    if (['rejected', 'restricted_legal_hold', 'terminated', 'failed', 'cancelled'].includes(s)) {
        return {
            bg: 'bg-rose-50 text-rose-700 border-rose-200/80',
            dot: 'bg-rose-500',
        };
    }

    // Neutral / Slate
    return {
        bg: 'bg-slate-100 text-slate-700 border-slate-200',
        dot: 'bg-slate-400',
    };
});

const sizeClasses = computed(() => {
    switch (props.size) {
        case 'sm':
            return 'px-2 py-0.5 text-[10px] gap-1';
        case 'lg':
            return 'px-3 py-1.5 text-xs gap-2';
        default:
            return 'px-2.5 py-1 text-[11px] gap-1.5';
    }
});
</script>

<template>
    <span
        :class="[
            'inline-flex items-center font-bold border rounded-full tracking-wide uppercase shrink-0 transition-colors',
            styleConfig.bg,
            sizeClasses,
        ]"
    >
        <span
            v-if="pulse"
            class="relative flex h-2 w-2 shrink-0"
        >
            <span :class="['animate-ping absolute inline-flex h-full w-full rounded-full opacity-75', styleConfig.dot]"></span>
            <span :class="['relative inline-flex rounded-full h-2 w-2', styleConfig.dot]"></span>
        </span>
        <span v-else :class="['h-1.5 w-1.5 rounded-full shrink-0', styleConfig.dot]"></span>
        <span>{{ displayLabel }}</span>
    </span>
</template>
