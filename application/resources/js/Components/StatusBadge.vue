<script setup>
import { computed } from 'vue';

const props = defineProps({
    status: {
        type: String,
        default: '',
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

const normalizedStatus = computed(() => (props.status ? String(props.status).toLowerCase().replace(/[\s-]/g, '_') : ''));

const displayLabel = computed(() => {
    if (props.label) return props.label;
    if (!props.status) return 'Unknown';
    return String(props.status).replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
});

const styleConfig = computed(() => {
    const s = normalizedStatus.value;

    // Success / Cleared / Confirmed / Approved / Credited
    if ([
        'active',
        'available',
        'cleared_for_fractional_sale',
        'legally_confirmed',
        'confirmed',
        'verified',
        'distributed',
        'completed',
        'approved',
        'paid',
        'credited',
        'credited_to_ledger',
        'compliance_approved',
    ].includes(s)) {
        return {
            bg: 'bg-emerald-50 text-emerald-700 border-emerald-200/80',
            dot: 'bg-emerald-500',
        };
    }

    // Warning / Pending / Reserved / Partial
    if ([
        'pending',
        'reserved',
        'pending_payment',
        'payment_pending',
        'partially_paid',
        'pending_review',
        'pending_verification',
        'pending_documentation',
        'escrow_held',
        'calculated',
        'correction_required',
        'pending_due_diligence',
        'pending_hold',
    ].includes(s)) {
        return {
            bg: 'bg-amber-50 text-amber-700 border-amber-200/80',
            dot: 'bg-amber-500',
        };
    }

    // Info / Blue / Allocated / Processing
    if ([
        'proposed',
        'allotted',
        'allocated',
        'whole',
        'fractional',
        'title_verified',
        'processing',
        'initiated',
        'attended',
    ].includes(s)) {
        return {
            bg: 'bg-blue-50 text-blue-700 border-blue-200/80',
            dot: 'bg-blue-500',
        };
    }

    // Danger / Sold / Rejected / Restrict / Failed
    if ([
        'sold',
        'rejected',
        'overdue',
        'restricted_legal_hold',
        'terminated',
        'failed',
        'cancelled',
        'forfeited',
        'clawback',
        'suspended',
    ].includes(s)) {
        return {
            bg: 'bg-rose-50 text-rose-700 border-rose-200/80',
            dot: 'bg-rose-500',
        };
    }

    // Neutral / Slate (e.g. draft, unsubmitted, coming_soon, transferred, refunded, exited, archived, unknown)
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
