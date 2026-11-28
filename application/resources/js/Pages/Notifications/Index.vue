<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Bell, CheckCheck } from 'lucide-vue-next';

const props = defineProps({
    notifications: { type: Object, required: true },
    filter: { type: String, default: 'all' },
    unreadCount: { type: Number, default: 0 },
});

const applyFilter = (nextFilter) => {
    router.get(route('notifications.index'), { filter: nextFilter }, { preserveState: true, replace: true });
};

const markRead = (id) => {
    router.patch(route('notifications.read', id), {}, { preserveScroll: true });
};

const markAllRead = () => {
    router.post(route('notifications.read_all'), {}, { preserveScroll: true });
};
</script>

<template>
    <Head title="Notifications — PropertyPro" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="font-bold text-xl text-slate-900 leading-tight flex items-center gap-2">
                        <Bell class="h-5 w-5 text-blue-600" />
                        Notifications Inbox
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">Operational alerts and activity updates ({{ unreadCount }} unread).</p>
                </div>
                <button
                    v-if="unreadCount > 0"
                    type="button"
                    @click="markAllRead"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold"
                >
                    <CheckCheck class="h-4 w-4" /> Mark All as Read
                </button>
            </div>
        </template>

        <div class="py-8 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 flex gap-2 text-xs">
                <button
                    type="button"
                    @click="applyFilter('all')"
                    class="px-3 py-1.5 rounded-xl font-bold"
                    :class="filter === 'all' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'"
                >
                    All
                </button>
                <button
                    type="button"
                    @click="applyFilter('unread')"
                    class="px-3 py-1.5 rounded-xl font-bold"
                    :class="filter === 'unread' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'"
                >
                    Unread ({{ unreadCount }})
                </button>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 divide-y divide-slate-100 overflow-hidden">
                <div v-if="!notifications.data || notifications.data.length === 0" class="p-10 text-center text-xs text-slate-400">
                    No notifications match the selected filter.
                </div>
                <div
                    v-for="item in notifications.data"
                    :key="item.id"
                    class="p-5 flex flex-wrap items-start justify-between gap-4 text-xs"
                    :class="!item.read_at ? 'bg-blue-50/40' : ''"
                >
                    <div class="space-y-1 max-w-2xl">
                        <div class="flex items-center gap-2">
                            <span v-if="!item.read_at" class="h-2 w-2 rounded-full bg-blue-600 shrink-0" />
                            <span class="font-bold text-slate-900 text-sm">{{ item.data?.title }}</span>
                            <span v-if="item.data?.category" class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-bold uppercase text-[10px]">
                                {{ item.data.category }}
                            </span>
                        </div>
                        <p class="text-slate-600">{{ item.data?.message }}</p>
                        <div class="text-[11px] text-slate-400">{{ item.created_at }}</div>
                    </div>

                    <div class="flex items-center gap-3">
                        <Link v-if="item.data?.action_url" :href="item.data.action_url" class="text-blue-600 font-bold hover:underline">
                            Open
                        </Link>
                        <button
                            v-if="!item.read_at"
                            type="button"
                            @click="markRead(item.id)"
                            class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold"
                        >
                            Mark Read
                        </button>
                        <span v-else class="text-[11px] text-slate-400">Read</span>
                    </div>
                </div>
            </div>

            <div v-if="notifications.links && notifications.links.length > 3" class="flex flex-wrap justify-end gap-1 text-xs">
                <Link
                    v-for="(link, idx) in notifications.links"
                    :key="idx"
                    :href="link.url || '#'"
                    preserve-scroll
                    class="px-3 py-1.5 rounded-xl border font-bold"
                    :class="link.active ? 'bg-blue-600 text-white border-blue-600' : (link.url ? 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' : 'bg-slate-100 text-slate-400 border-slate-200 pointer-events-none')"
                >
                    <span v-html="link.label" />
                </Link>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
