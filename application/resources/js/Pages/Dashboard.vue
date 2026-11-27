<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FinCard from '@/Components/FinCard.vue';
import { Head, Link } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-2xl font-black text-slate-900 tracking-tight">
                Account Overview
            </h1>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <FinCard
                    title="Welcome to PropertyPro"
                    subtitle="Real estate investment and asset management portal"
                >
                    <div class="space-y-4">
                        <p class="text-sm text-slate-600">
                            Your account is authenticated. Access your portfolio, legal deeds register, and rental distributions using the navigation bar.
                        </p>
                        <div class="flex flex-wrap gap-3 pt-2">
                            <Link
                                :href="route('investor.portfolio')"
                                class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white rounded-xl text-xs font-bold transition shadow-sm"
                            >
                                Investor Portfolio
                            </Link>
                            <Link
                                :href="route('properties.index')"
                                class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-xl text-xs font-bold transition"
                            >
                                Browse Marketplace
                            </Link>
                        </div>
                    </div>
                </FinCard>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
