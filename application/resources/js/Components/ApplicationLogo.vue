<script setup>
defineProps({
    compact: {
        type: Boolean,
        default: false,
    },
    textColor: {
        type: String,
        default: 'text-slate-900',
    },
});
</script>

<template>
    <div class="flex items-center gap-3 select-none">
        <!-- Modern Fintech Real Estate Crest Icon -->
        <div class="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-600 via-blue-600 to-indigo-800 shadow-md shadow-brand-900/40 ring-1 ring-white/20">
            <svg class="h-6 w-6 text-white" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <!-- Outer architectural geometric frame -->
                <path d="M3 21H21" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                <path d="M5 21V7L12 3L19 7V21" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                <!-- Fractional pillar lines -->
                <path d="M9 10V17" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                <path d="M12 8V17" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                <path d="M15 10V17" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                <!-- Modern accent dot / legal verification seal -->
                <circle cx="12" cy="5.5" r="1.2" fill="#60A5FA"/>
            </svg>
        </div>

        <!-- Typography Wordmark -->
        <div v-if="!compact" class="flex flex-col leading-none">
            <div class="flex items-center gap-1.5">
                <span class="font-extrabold text-lg tracking-tight" :class="textColor">Property<span class="text-blue-500">Pro</span></span>
                <span class="rounded bg-blue-500/20 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-blue-400 ring-1 ring-inset ring-blue-500/30">PRO</span>
            </div>
            <span class="text-[9px] font-semibold tracking-widest text-slate-400 uppercase mt-0.5">Real Estate Investment</span>
        </div>
    </div>
</template>
