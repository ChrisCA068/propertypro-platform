<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    label: {
        type: String,
        required: true,
    },
    value: {
        type: [String, Number],
        required: true,
    },
    currency: {
        type: String,
        default: '',
    },
    subtext: {
        type: String,
        default: '',
    },
    subtextValue: {
        type: [String, Number],
        default: '',
    },
    icon: {
        type: String,
        default: '',
    },
    variant: {
        type: String,
        default: 'default', // 'default', 'emerald', 'amber', 'blue', 'rose'
    },
    actionLabel: {
        type: String,
        default: '',
    },
    actionHref: {
        type: String,
        default: '',
    },
});

const isExternal = computed(() => {
    return /^https?:\/\//i.test(props.actionHref || '');
});

const formattedValue = computed(() => {
    if (typeof props.value === 'number') {
        return new Intl.NumberFormat('en-NG', { maximumFractionDigits: 2 }).format(props.value);
    }
    return props.value;
});

const variantStyles = computed(() => {
    switch (props.variant) {
        case 'emerald':
            return {
                iconBg: 'bg-emerald-50 text-emerald-600',
                valueColor: 'text-emerald-600',
            };
        case 'amber':
            return {
                iconBg: 'bg-amber-50 text-amber-600',
                valueColor: 'text-amber-600',
            };
        case 'blue':
            return {
                iconBg: 'bg-blue-50 text-blue-600',
                valueColor: 'text-blue-600',
            };
        case 'rose':
            return {
                iconBg: 'bg-rose-50 text-rose-600',
                valueColor: 'text-rose-600',
            };
        default:
            return {
                iconBg: 'bg-slate-100 text-slate-700',
                valueColor: 'text-slate-900',
            };
    }
});
</script>

<template>
    <div class="bg-white p-5 sm:p-6 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between hover:border-slate-300 transition-all duration-200">
        <div class="flex items-center justify-between gap-3 mb-2">
            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">{{ label }}</span>
            <div v-if="icon" :class="['h-9 w-9 rounded-xl flex items-center justify-center text-base shrink-0', variantStyles.iconBg]">
                <span>{{ icon }}</span>
            </div>
        </div>

        <div class="my-1">
            <div :class="['text-2xl sm:text-3xl font-mono font-extrabold tracking-tight flex items-baseline gap-1', variantStyles.valueColor]">
                <span v-if="currency" class="text-xl sm:text-2xl opacity-90">{{ currency }}</span>
                <span>{{ formattedValue }}</span>
            </div>
        </div>

        <div class="mt-2 pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
            <span v-if="subtext" class="text-slate-500">{{ subtext }}</span>
            <span v-if="subtextValue" class="font-mono font-bold text-slate-700">{{ subtextValue }}</span>
            <template v-if="actionLabel && actionHref">
                <a
                    v-if="isExternal"
                    :href="actionHref"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="font-semibold text-blue-600 hover:text-blue-700 inline-flex items-center gap-1 ml-auto"
                >
                    {{ actionLabel }} &rarr;
                </a>
                <Link
                    v-else
                    :href="actionHref"
                    class="font-semibold text-blue-600 hover:text-blue-700 inline-flex items-center gap-1 ml-auto"
                >
                    {{ actionLabel }} &rarr;
                </Link>
            </template>
            <slot name="footer" />
        </div>
    </div>
</template>
