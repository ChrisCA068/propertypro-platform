<script setup>
import { useCompareStore } from '@/Utils/compareStore';
import { Link } from '@inertiajs/vue3';
import { Scale, X } from 'lucide-vue-next';
import { onMounted } from 'vue';

const {
    compareSlugs,
    compareQueryIds,
    syncFromStorage,
    removeCompare,
    clearCompare,
} = useCompareStore();

onMounted(() => {
    syncFromStorage();
});
</script>

<template>
    <aside
        v-if="compareSlugs.length > 0"
        aria-label="Property comparison tray"
        class="fixed bottom-4 inset-x-4 sm:inset-x-auto sm:right-6 z-50 bg-slate-900 text-white rounded-2xl shadow-2xl border border-slate-700 p-4 space-y-3 max-w-md ml-auto"
    >
        <div class="flex items-center justify-between gap-4 text-xs">
            <div class="flex items-center gap-2">
                <Scale class="h-4 w-4 text-blue-400 shrink-0" />
                <span class="font-bold">{{ compareSlugs.length }} / 4 selected to compare</span>
            </div>
            <div class="flex items-center gap-2">
                <Link
                    :href="route('properties.compare', { ids: compareQueryIds })"
                    class="px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400"
                >
                    Compare Now &rarr;
                </Link>
                <button
                    type="button"
                    @click="clearCompare"
                    class="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400"
                    title="Clear all compared properties"
                    aria-label="Clear all compared properties"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>
        </div>

        <div class="flex flex-wrap gap-1.5">
            <span
                v-for="slug in compareSlugs"
                :key="slug"
                class="inline-flex items-center gap-1 pl-2.5 pr-1 py-1 rounded-lg bg-slate-800 border border-slate-700 text-[11px] font-medium text-slate-200 max-w-[180px]"
            >
                <span class="truncate">{{ slug }}</span>
                <button
                    type="button"
                    @click="removeCompare(slug)"
                    class="p-0.5 rounded hover:bg-slate-700 text-slate-400 hover:text-white focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-blue-400"
                    :aria-label="`Remove ${slug} from comparison`"
                >
                    <X class="h-3 w-3" />
                </button>
            </span>
        </div>
    </aside>
</template>
