<script setup>
defineProps({
    title: {
        type: String,
        default: '',
    },
    subtitle: {
        type: String,
        default: '',
    },
    elevated: {
        type: Boolean,
        default: false,
    },
    noPadding: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <div
        :class="[
            'bg-white rounded-2xl border border-slate-200/80 transition-all duration-200',
            elevated ? 'shadow-md border-slate-300' : 'shadow-sm',
        ]"
    >
        <!-- Card Header (if title or header/actions slot present) -->
        <div
            v-if="title || $slots.header || $slots.actions"
            class="px-6 py-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
        >
            <div>
                <slot name="header">
                    <h3 v-if="title" class="font-bold text-base text-slate-900 tracking-tight">{{ title }}</h3>
                    <p v-if="subtitle" class="text-xs text-slate-500 mt-0.5">{{ subtitle }}</p>
                </slot>
            </div>
            <div v-if="$slots.actions" class="flex items-center gap-2">
                <slot name="actions" />
            </div>
        </div>

        <!-- Card Body -->
        <div :class="noPadding ? '' : 'p-6'">
            <slot />
        </div>

        <!-- Card Footer -->
        <div
            v-if="$slots.footer"
            class="px-6 py-4 bg-slate-50/70 border-t border-slate-100 rounded-b-2xl"
        >
            <slot name="footer" />
        </div>
    </div>
</template>
