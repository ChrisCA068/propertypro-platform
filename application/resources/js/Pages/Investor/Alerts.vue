<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    notifications: Array,
    unreadCount: Number,
});

const marking = ref(false);

const markAllRead = () => {
    marking.value = true;
    router.post(
        route('investor.alerts.read_all'),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                marking.value = false;
            },
        }
    );
};
</script>

<template>
    <Head title="Alert & Notification Center — PropertyPro" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Alert & Notification Center</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Instalment reminders, dividend distributions, and compliance updates ({{ unreadCount }} unread).
                    </p>
                </div>

                <button
                    v-if="unreadCount > 0"
                    type="button"
                    :disabled="marking"
                    @click="markAllRead"
                    class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white text-xs font-bold transition-colors"
                >
                    {{ marking ? 'Marking...' : 'Mark All as Read' }}
                </button>
            </div>
        </template>

        <div class="py-8 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div v-if="!notifications?.length" class="p-6 text-xs text-slate-500">
                    You have no notifications yet.
                </div>

                <div v-else class="divide-y divide-slate-100">
                    <div
                        v-for="item in notifications"
                        :key="item.id"
                        :class="['px-6 py-4 flex items-start justify-between gap-4', !item.read_at ? 'bg-indigo-50/40' : '']"
                    >
                        <div>
                            <p class="text-sm font-semibold text-slate-900">
                                {{ item.data?.title || item.data?.message || item.type }}
                            </p>
                            <p v-if="item.data?.body || item.data?.subtitle" class="text-xs text-slate-500 mt-0.5">
                                {{ item.data?.body || item.data?.subtitle }}
                            </p>
                            <p class="text-[11px] text-slate-400 mt-1">{{ item.created_at }}</p>
                        </div>
                        <span
                            :class="[
                                'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase',
                                item.read_at ? 'bg-slate-100 text-slate-500' : 'bg-indigo-100 text-indigo-700'
                            ]"
                        >
                            {{ item.read_at ? 'Read' : 'Unread' }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
