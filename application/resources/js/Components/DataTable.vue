<script setup>
defineProps({
    columns: {
        type: Array,
        default: () => [],
    },
    itemsCount: {
        type: Number,
        default: 0,
    },
    emptyTitle: {
        type: String,
        default: 'No records found',
    },
    emptyMessage: {
        type: String,
        default: 'There are no active records matching this criteria.',
    },
    emptyIcon: {
        type: String,
        default: '📊',
    },
});
</script>

<template>
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        <!-- Table Header Slot if provided -->
        <div v-if="$slots.header" class="px-6 py-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <slot name="header" />
        </div>

        <!-- Table View -->
        <div v-if="itemsCount > 0" class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50/80 text-slate-500 uppercase tracking-wider font-semibold border-b border-slate-200/60">
                    <tr>
                        <th
                            v-for="(col, idx) in columns"
                            :key="idx"
                            :class="[
                                'px-6 py-3.5 whitespace-nowrap',
                                col.align === 'right' ? 'text-right' : col.align === 'center' ? 'text-center' : 'text-left',
                                col.class || '',
                            ]"
                        >
                            {{ col.label || col }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    <slot />
                </tbody>
            </table>
        </div>

        <!-- Empty State Slot -->
        <div v-else class="p-12 text-center space-y-3">
            <slot name="empty">
                <div class="h-12 w-12 rounded-2xl bg-slate-100 text-2xl flex items-center justify-center mx-auto text-slate-400">
                    {{ emptyIcon }}
                </div>
                <h4 class="font-bold text-sm text-slate-800">{{ emptyTitle }}</h4>
                <p class="text-xs text-slate-500 max-w-sm mx-auto leading-relaxed">{{ emptyMessage }}</p>
                <div v-if="$slots.emptyAction" class="pt-2">
                    <slot name="emptyAction" />
                </div>
            </slot>
        </div>

        <!-- Table Pagination / Footer Slot -->
        <div v-if="$slots.footer" class="px-6 py-4 bg-slate-50/60 border-t border-slate-100">
            <slot name="footer" />
        </div>
    </div>
</template>
