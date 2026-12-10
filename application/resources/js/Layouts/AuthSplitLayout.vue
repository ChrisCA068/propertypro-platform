<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import PlatformFooter from '@/Components/PlatformFooter.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    title: {
        type: String,
        default: 'Security Clearance — PropertyPro',
    },
    pageHeading: {
        type: String,
        default: 'Welcome to PropertyPro',
    },
    pageSubheading: {
        type: String,
        default: 'Institutional Real Estate Investment',
    },
});
</script>

<template>
    <Head :title="title" />

    <div class="min-h-screen grid grid-cols-1 lg:grid-cols-2 bg-slate-50 font-sans antialiased selection:bg-blue-600 selection:text-white">
        <!-- Left Luxury Brand & Provenance Pane (Desktop Only) -->
        <div class="hidden lg:flex flex-col justify-between p-12 lg:p-16 bg-slate-950 text-white relative overflow-hidden border-r border-slate-900">
            <!-- Subtle Architectural Radial Glow -->
            <div class="absolute -top-32 -left-32 w-96 h-96 bg-blue-600/15 rounded-full blur-3xl pointer-events-none"></div>
            <div class="absolute -bottom-32 -right-32 w-96 h-96 bg-emerald-500/10 rounded-full blur-3xl pointer-events-none"></div>

            <!-- Top Brandmark -->
            <div class="relative z-10">
                <Link href="/" class="inline-flex items-center gap-3">
                    <ApplicationLogo text-color="text-white" />
                </Link>
            </div>

            <!-- Central Editorial Quote & Provenance -->
            <div class="relative z-10 space-y-8 my-auto py-12">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-blue-500/10 border border-blue-500/20 text-blue-400 text-xs font-bold uppercase tracking-wider">
                    <span>Institutional Wealth Infrastructure</span>
                </div>

                <h1 class="text-3xl xl:text-4xl font-black tracking-tight leading-tight text-white">
                    Legally Documented Real Estate Investment
                </h1>

                <p class="text-sm text-slate-400 leading-relaxed max-w-lg">
                    PropertyPro connects investors and property partners with Nigerian real estate opportunities. Ownership interests are supported by the applicable legal documentation and ownership structure.
                </p>

                <!-- Pillars of Security -->
                <div class="grid grid-cols-1 gap-4 pt-4 border-t border-slate-800/80">
                    <div class="flex items-center gap-3 text-xs text-slate-300">
                        <span class="h-6 w-6 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center font-bold">✓</span>
                        <span>Legal Title Due Diligence Enforced</span>
                    </div>
                    <div class="flex items-center gap-3 text-xs text-slate-300">
                        <span class="h-6 w-6 rounded-full bg-blue-500/20 text-blue-400 flex items-center justify-center font-bold">✓</span>
                        <span>Automated Rental Yields & Distribution Engine</span>
                    </div>
                    <div class="flex items-center gap-3 text-xs text-slate-300">
                        <span class="h-6 w-6 rounded-full bg-amber-500/20 text-amber-400 flex items-center justify-center font-bold">✓</span>
                        <span>Audited NGN Double-Entry Ledgers with Zero Mock Balances</span>
                    </div>
                </div>
            </div>

            <!-- Bottom Disclaimer & Partner Notice -->
            <div class="relative z-10 pt-6 border-t border-slate-900 text-xs text-slate-500 flex items-center justify-between">
                <span>&copy; {{ new Date().getFullYear() }} PropertyPro Technology Limited</span>
                <span>Secured Asset Infrastructure</span>
            </div>
        </div>

        <!-- Right Form Pane (Always Visible) -->
        <div class="flex flex-col justify-between p-6 sm:p-12 lg:p-16 bg-white min-h-screen">
            <!-- Top Navigation Bar -->
            <div class="flex items-center justify-between mb-8">
                <!-- Mobile Logo -->
                <div class="lg:hidden">
                    <Link href="/">
                        <ApplicationLogo text-color="text-slate-900" />
                    </Link>
                </div>

                <div class="hidden lg:block">
                    <!-- Placeholder spacer for desktop -->
                </div>

                <Link
                    href="/"
                    class="text-xs font-semibold text-slate-600 hover:text-blue-600 transition flex items-center gap-1.5"
                >
                    <span>&larr;</span> Back to Platform Home
                </Link>
            </div>

            <!-- Centered Form Container -->
            <div class="max-w-md w-full mx-auto my-auto space-y-6">
                <div class="space-y-1.5">
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                        {{ pageHeading }}
                    </h2>
                    <p class="text-xs text-slate-500 leading-relaxed">
                        {{ pageSubheading }}
                    </p>
                </div>

                <div class="pt-2">
                    <slot />
                </div>
            </div>

            <!-- Bottom Security Footer -->
            <div class="mt-8 pt-6 border-t border-slate-100 text-center text-[11px] text-slate-400 space-y-1">
                <div class="flex items-center justify-center gap-2">
                    <span>🔒 Protected access to your PropertyPro account.</span>
                    <span>•</span>
                    <span>NGN Financial Infrastructure</span>
                </div>
                <p>Double-Entry Ledger Verified Real Estate Platform</p>
            </div>
        </div>
        <PlatformFooter />
    </div>
</template>
