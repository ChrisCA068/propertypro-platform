<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import FlashBanner from '@/Components/FlashBanner.vue';
import PlatformFooter from '@/Components/PlatformFooter.vue';
import { Link, router, usePage } from '@inertiajs/vue3';

const page = usePage();
const user = computed(() => page.props.auth.user);
const roles = computed(() => user.value?.roles || []);
const permissions = computed(() => user.value?.permissions || []);
const activeRole = computed(() => page.props.auth.activeRole || roles.value[0] || 'investor');
const availableRoles = computed(() => page.props.auth.availableRoles || []);
const canSwitchWorkspace = computed(() => availableRoles.value.includes('agent') && availableRoles.value.includes('investor'));

const isSuperAdmin = computed(() => activeRole.value === 'super_admin' || roles.value.includes('super_admin'));
const isAdmin = computed(() => activeRole.value === 'admin');
const isComplianceOfficer = computed(() => activeRole.value === 'compliance_officer');
const isAgent = computed(() => activeRole.value === 'agent');
const isInvestor = computed(() => activeRole.value === 'investor');

const switchWorkspace = (targetRole) => {
    if (targetRole === activeRole.value) return;
    router.post(route('role.switch'), { role: targetRole });
};

const sidebarCollapsed = ref(false);
const mobileMenuOpen = ref(false);
const mobileToggleBtn = ref(null);

const closeMobileMenu = (restoreFocus = false) => {
    if (!mobileMenuOpen.value) return;
    mobileMenuOpen.value = false;
    if (restoreFocus) {
        mobileToggleBtn.value?.focus();
    }
};

const toggleMobileMenu = () => {
    mobileMenuOpen.value = !mobileMenuOpen.value;
};

const handleKeyDown = (event) => {
    if (event.key === 'Escape' && mobileMenuOpen.value) {
        closeMobileMenu(true);
    }
};

const handleNavClick = (event) => {
    if (mobileMenuOpen.value && event.target.closest('a[href]')) {
        mobileMenuOpen.value = false;
    }
};

let removeNavigateListener = null;

onMounted(() => {
    const saved = localStorage.getItem('propertypro_sidebar_collapsed');
    if (saved !== null) {
        sidebarCollapsed.value = saved === 'true';
    }
    window.addEventListener('keydown', handleKeyDown);
    removeNavigateListener = router.on('navigate', () => {
        mobileMenuOpen.value = false;
    });
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeyDown);
    if (typeof removeNavigateListener === 'function') {
        removeNavigateListener();
    }
});

const toggleSidebar = () => {
    sidebarCollapsed.value = !sidebarCollapsed.value;
    localStorage.setItem('propertypro_sidebar_collapsed', sidebarCollapsed.value.toString());
};

const roleBadge = computed(() => {
    if (isSuperAdmin.value) return { text: 'Super Admin Console', color: 'bg-amber-500/10 text-amber-400 border-amber-500/20' };
    if (isAdmin.value) return { text: 'Operations Portal', color: 'bg-blue-500/10 text-blue-400 border-blue-500/20' };
    if (isComplianceOfficer.value) return { text: 'Compliance & KYC', color: 'bg-indigo-500/10 text-indigo-300 border-indigo-400/20' };
    if (isAgent.value) return { text: 'Partner Affiliate', color: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20' };
    return { text: 'Investor Wealth Portal', color: 'bg-blue-500/10 text-blue-300 border-blue-500/20' };
});
</script>

<template>
    <div class="min-h-screen bg-slate-50 text-slate-800 flex flex-col font-sans antialiased">
        <!-- Backdrop for mobile drawer -->
        <div
            v-if="mobileMenuOpen"
            class="fixed inset-0 z-40 bg-slate-950/70 backdrop-blur-sm lg:hidden transition-opacity"
            @click="mobileMenuOpen = false"
        />

        <div class="flex-1 flex overflow-hidden">
            <!-- Left Sidebar -->
            <aside
                id="app-sidebar-nav"
                aria-label="Primary sidebar navigation"
                :class="[
                    sidebarCollapsed ? 'w-64 lg:w-20' : 'w-64',
                    mobileMenuOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
                    'fixed inset-y-0 left-0 z-50 flex flex-col bg-slate-900 border-r border-slate-800/80 transition-all duration-300 ease-in-out lg:static shrink-0 select-none'
                ]"
            >
                <!-- Brand Header -->
                <div class="h-16 flex items-center justify-between px-4 border-b border-slate-800">
                    <Link :href="route('dashboard')" class="flex items-center gap-3 overflow-hidden">
                        <ApplicationLogo :compact="sidebarCollapsed" text-color="text-white" />
                    </Link>

                    <button
                        type="button"
                        aria-label="Close navigation menu"
                        class="lg:hidden text-slate-400 hover:text-white p-1 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400"
                        @click="closeMobileMenu(true)"
                    >
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Role Context Indicator -->
                <div v-if="!sidebarCollapsed" class="px-4 py-2.5 bg-slate-950/40 border-b border-slate-800/50">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Workspace</span>
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border" :class="roleBadge.color">
                            {{ roleBadge.text }}
                        </span>
                    </div>
                </div>

                <!-- Navigation Scroll Container -->
                <nav
                    aria-label="Workspace sections"
                    class="flex-1 overflow-y-auto px-3 py-4 space-y-6 scrollbar-thin scrollbar-thumb-slate-800"
                    @click="handleNavClick"
                >
                    <!-- General Links -->
                    <div class="space-y-1">
                        <div v-if="!sidebarCollapsed" class="px-3 text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-2">
                            Overview
                        </div>

                        <Link
                            :href="route('dashboard')"
                            :class="[
                                route().current('dashboard') || route().current('agent.dashboard')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm shadow-blue-500/20'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Dashboard' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Dashboard</span>
                        </Link>

                        <Link
                            :href="route('properties.index')"
                            :class="[
                                route().current('properties.*') && !route().current('admin.properties.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm shadow-blue-500/20'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Property Discovery' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Discover Properties</span>
                        </Link>

                        <Link
                            v-if="$page.props.auth.user?.has_partner_portal && !isSuperAdmin"
                            :href="route('partner.portal.index')"
                            :class="[
                                route().current('partner.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm shadow-blue-500/20'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Partner Portal' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7h18M3 12h18M3 17h18" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Partner Portal</span>
                        </Link>
                    </div>

                    <!-- Investor Wealth Portal (Visible to Investors & Super Admins) -->
                    <div v-if="isInvestor && !isSuperAdmin" class="space-y-1">
                        <div v-if="!sidebarCollapsed" class="px-3 text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-2">
                            Investor Wealth
                        </div>

                        <Link
                            :href="route('investor.portfolio')"
                            :class="[
                                route().current('investor.portfolio')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'My Portfolio' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Portfolio & Wallets</span>
                        </Link>

                        <Link
                            :href="route('investor.instalments')"
                            :class="[
                                route().current('investor.instalments*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Instalment Plans' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Instalment Plans</span>
                        </Link>

                        <Link
                            :href="route('investor.dividends.index')"
                            :class="[
                                route().current('investor.dividends.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Dividends & Yield' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Rental Dividends</span>
                        </Link>

                        <Link
                            :href="route('investor.statements.index')"
                            :class="[
                                route().current('investor.statements.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Account Statements' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Account Statements</span>
                        </Link>

                        <Link
                            :href="route('investor.vault.index')"
                            :class="[
                                route().current('investor.vault.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Document Vault' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Document Vault</span>
                        </Link>

                        <Link
                            :href="route('investor.exits.index')"
                            :class="[
                                route().current('investor.exits.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Exit & Liquidity' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Exit & Liquidity</span>
                        </Link>

                        <Link
                            :href="route('investor.alerts.index')"
                            :class="[
                                route().current('investor.alerts.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Alert Center' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Alert Center</span>
                        </Link>

                        <Link
                            :href="route('investor.ownership.index')"
                            :class="[
                                route().current('investor.ownership.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Legal Ownership Register' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Ownership Register</span>
                        </Link>

                        <Link
                            :href="route('investor.inspections.index')"
                            :class="[
                                route().current('investor.inspections.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Site Inspections' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Site Inspections</span>
                        </Link>

                        <Link
                            :href="route('withdrawals.index')"
                            :class="[
                                route().current('withdrawals.*') && !route().current('admin.withdrawals.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Withdrawals' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Withdraw Funds</span>
                        </Link>

                        <Link
                            :href="route('kyc.index')"
                            :class="[
                                route().current('kyc.*') && !route().current('admin.kyc.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'KYC Verification' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">KYC Verification</span>
                        </Link>

                        <Link
                            :href="route('favourites.index')"
                            :class="[
                                route().current('favourites.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Saved Properties' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Saved Properties</span>
                        </Link>
                    </div>

                    <!-- Agent Partner Portal (Visible to Agents & Super Admins) -->
                    <div v-if="isAgent || isSuperAdmin" class="space-y-1">
                        <div v-if="!sidebarCollapsed" class="px-3 text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-2">
                            Agent Partner
                        </div>

                        <Link
                            :href="route('agent.earnings')"
                            :class="[
                                route().current('agent.earnings')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Affiliate Network & Earnings' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Affiliate Network & Earnings</span>
                        </Link>

                        <Link
                            :href="route('agent.onboarding')"
                            :class="[
                                route().current('agent.onboarding')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Accreditation Status' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Accreditation Status</span>
                        </Link>

                        <Link
                            v-if="!isInvestor"
                            :href="route('withdrawals.index')"
                            :class="[
                                route().current('withdrawals.*') && !route().current('admin.withdrawals.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Withdrawal Desk' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Withdrawal Desk</span>
                        </Link>

                        <Link
                            v-if="!isInvestor"
                            :href="route('kyc.index')"
                            :class="[
                                route().current('kyc.*') && !route().current('admin.kyc.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'KYC Verification' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">KYC Verification</span>
                        </Link>
                    </div>

                    <!-- Compliance Officer KYC Desk -->
                    <div v-if="isComplianceOfficer && !isSuperAdmin && !isAdmin" class="space-y-1">
                        <div v-if="!sidebarCollapsed" class="px-3 text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-2">
                            Compliance Desk
                        </div>
                        <Link
                            v-if="isSuperAdmin || isAdmin || permissions.includes('review_kyc')"
                            :href="route('admin.kyc.index')"
                            :class="[
                                route().current('admin.kyc.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">KYC Compliance Desk</span>
                        </Link>
                    </div>

                    <!-- Administrator Operations (Super Admin & Admin Roles) -->
                    <div v-if="isSuperAdmin || isAdmin" class="space-y-1">
                        <div v-if="!sidebarCollapsed" class="px-3 text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-2">
                            Operations & Governance
                        </div>

                        <Link
                            v-if="isSuperAdmin || permissions.includes('manage_properties')"
                            :href="route('admin.estates.index')"
                            :class="[
                                route().current('admin.estates.*') || route().current('admin.properties.plots.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Estates & Plots' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Estates &amp; Plot Map</span>
                        </Link>

                        <Link
                            v-if="isSuperAdmin || permissions.includes('manage_geography')"
                            :href="route('admin.geography.index')"
                            :class="[
                                route().current('admin.geography.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Geography Hierarchy' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Geography Hierarchy</span>
                        </Link>

                        <Link
                            v-if="isSuperAdmin || permissions.includes('manage_partners')"
                            :href="route('admin.partners.index')"
                            :class="[
                                route().current('admin.partners.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Partners' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Partners &amp; Agencies</span>
                        </Link>

                        <Link
                            v-if="isSuperAdmin || permissions.includes('manage_properties')"
                            :href="route('admin.properties.index')"
                            :class="[
                                route().current('admin.properties.*') && !route().current('admin.properties.plots.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Properties Management' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Property Catalog</span>
                        </Link>

                        <Link
                            :href="route('admin.legal.clearance.index')"
                            :class="[
                                route().current('admin.legal.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Legal Title Clearance' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Legal Title Clearance</span>
                        </Link>

                        <Link
                            :href="route('admin.inspections.index')"
                            :class="[
                                route().current('admin.inspections.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Inspection Console' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Inspection Desk</span>
                        </Link>

                        <Link
                            :href="route('admin.enquiries.index')"
                            :class="[
                                route().current('admin.enquiries.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Property Enquiries' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Property Enquiries</span>
                        </Link>

                        <Link
                            :href="route('admin.payments.index')"
                            :class="[
                                route().current('admin.payments.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Payment Verification' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Offline Payments</span>
                        </Link>

                        <Link
                            :href="route('admin.withdrawals.index')"
                            :class="[
                                route().current('admin.withdrawals.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Withdrawals Desk' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Withdrawal Desk</span>
                        </Link>

                        <Link
                            :href="route('admin.reports.index')"
                            :class="[
                                route().current('admin.reports.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Financial Reports' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Financial Reports</span>
                        </Link>

                        <Link
                            :href="route('admin.exits.index')"
                            :class="[
                                route().current('admin.exits.*')
                                    ? 'bg-indigo-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Exit Approvals' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Exit Approvals</span>
                        </Link>

                        <Link
                            :href="route('admin.audit.index')"
                            :class="[
                                route().current('admin.audit.*')
                                    ? 'bg-indigo-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Audit Logs' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Audit Logs</span>
                        </Link>

                        <Link
                            :href="route('admin.reconciliation.index')"
                            :class="[
                                route().current('admin.reconciliation.*')
                                    ? 'bg-indigo-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Reconciliation' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Reconciliation</span>
                        </Link>

                        <Link
                            :href="route('admin.settings.index')"
                            :class="[
                                route().current('admin.settings.*')
                                    ? 'bg-indigo-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Platform Settings' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Platform Settings</span>
                        </Link>

                        <Link
                            :href="route('admin.agents.index')"
                            :class="[
                                route().current('admin.agents.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Agent Approvals' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Agent Approvals</span>
                        </Link>

                        <Link
                            v-if="isSuperAdmin || permissions.includes('review_kyc')"
                            :href="route('admin.kyc.index')"
                            :class="[
                                route().current('admin.kyc.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'KYC Desk' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">KYC Compliance Desk</span>
                        </Link>

                        <Link
                            v-if="isSuperAdmin"
                            :href="route('admin.configurations.index')"
                            :class="[
                                route().current('admin.configurations.*')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'System Policies' : ''"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Financial Policies</span>
                        </Link>
                    </div>
                </nav>

                <!-- Sidebar Footer: Collapse Toggle & User Profile Snapshot -->
                <div class="p-3 border-t border-slate-800 bg-slate-950/60 flex items-center justify-between">
                    <div v-if="!sidebarCollapsed" class="flex items-center gap-3 overflow-hidden">
                        <div class="h-9 w-9 rounded-full overflow-hidden bg-gradient-to-tr from-blue-600 to-indigo-700 flex items-center justify-center text-white font-bold text-xs ring-2 ring-white/10 shrink-0">
                            <img v-if="user?.avatar_url" :src="user.avatar_url" alt="Avatar" class="h-full w-full object-cover" />
                            <span v-else>{{ user?.name?.charAt(0) || 'U' }}</span>
                        </div>
                        <div class="flex flex-col min-w-0">
                            <span class="text-xs font-semibold text-white truncate">{{ user?.name }}</span>
                            <span class="text-[11px] text-slate-400 truncate">{{ user?.email }}</span>
                        </div>
                    </div>

                    <button
                        type="button"
                        class="hidden lg:flex p-2 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition-colors"
                        :title="sidebarCollapsed ? 'Expand Sidebar' : 'Collapse Sidebar'"
                        @click="toggleSidebar"
                    >
                        <svg
                            class="h-4 w-4 transition-transform duration-200"
                            :class="{ 'rotate-180': sidebarCollapsed }"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
                        </svg>
                    </button>
                </div>
            </aside>

            <!-- Main Application Viewport -->
            <div class="flex-1 flex flex-col min-w-0 overflow-y-auto">
                <!-- Sticky Top Navigation Header -->
                <header class="sticky top-0 z-30 h-16 bg-white/90 backdrop-blur-md border-b border-slate-200/80 px-4 sm:px-6 lg:px-8 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <!-- Mobile Hamburger Button -->
                        <button
                            ref="mobileToggleBtn"
                            type="button"
                            aria-controls="app-sidebar-nav"
                            :aria-expanded="mobileMenuOpen"
                            :aria-label="mobileMenuOpen ? 'Close navigation menu' : 'Open navigation menu'"
                            class="lg:hidden p-2 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                            @click="toggleMobileMenu"
                        >
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                        </button>

                        <!-- Dynamic Header Breadcrumbs -->
                        <div class="hidden sm:flex items-center gap-2 text-xs text-slate-500 font-medium">
                            <Link :href="route('dashboard')" class="hover:text-blue-600 transition-colors">PropertyPro</Link>
                            <span>/</span>
                            <span class="text-slate-800 font-semibold">{{ roleBadge.text }}</span>
                        </div>
                    </div>

                    <!-- Right Controls: Role Switcher, Currency Badge & Profile -->
                    <div class="flex items-center gap-2 sm:gap-4">
                        <!-- Hybrid Agent / Investor Role Switcher -->
                        <div v-if="canSwitchWorkspace" class="flex items-center rounded-xl bg-slate-100 p-0.5 border border-slate-200 text-[11px] font-bold">
                            <button
                                type="button"
                                @click="switchWorkspace('investor')"
                                :class="activeRole === 'investor' ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                                class="px-2.5 py-1 rounded-lg transition"
                            >
                                Investor
                            </button>
                            <button
                                type="button"
                                @click="switchWorkspace('agent')"
                                :class="activeRole === 'agent' ? 'bg-[#0B192C] text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                                class="px-2.5 py-1 rounded-lg transition"
                            >
                                Agent
                            </button>
                        </div>

                        <!-- Currency Indicator Pill -->
                        <div class="hidden md:flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 border border-slate-200 text-xs font-semibold text-slate-700">
                            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                            <span>Reporting: <span class="font-bold text-slate-900">NGN (₦)</span></span>
                        </div>

                        <!-- In-App Notification Bell Dropdown -->
                        <div class="relative">
                            <Dropdown align="right" width="80">
                                <template #trigger>
                                    <button
                                        type="button"
                                        aria-label="Notifications"
                                        class="relative p-2 rounded-full text-slate-600 hover:text-slate-900 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    >
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                        </svg>
                                        <span
                                            v-if="($page.props.auth.notifications?.unread_count || 0) > 0"
                                            class="absolute -top-0.5 -right-0.5 inline-flex items-center justify-center px-1.5 py-0.5 text-[10px] font-bold leading-none text-white bg-rose-600 rounded-full"
                                        >
                                            {{ $page.props.auth.notifications.unread_count > 99 ? '99+' : $page.props.auth.notifications.unread_count }}
                                        </span>
                                    </button>
                                </template>

                                <template #content>
                                    <div class="px-4 py-2.5 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
                                        <span class="text-xs font-bold text-slate-800">Notifications</span>
                                        <button
                                            v-if="($page.props.auth.notifications?.unread_count || 0) > 0"
                                            type="button"
                                            @click="router.post(route('notifications.read_all'), {}, { preserveScroll: true })"
                                            class="text-[11px] font-bold text-blue-600 hover:underline"
                                        >
                                            Mark all read
                                        </button>
                                    </div>
                                    <div v-if="!$page.props.auth.notifications?.recent?.length" class="px-4 py-6 text-center text-xs text-slate-400">
                                        No notifications yet.
                                    </div>
                                    <div v-else class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
                                        <div
                                            v-for="n in $page.props.auth.notifications.recent"
                                            :key="n.id"
                                            class="px-4 py-3 text-xs hover:bg-slate-50 transition"
                                            :class="!n.read_at ? 'bg-blue-50/40' : ''"
                                        >
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="font-bold text-slate-900">{{ n.data?.title }}</div>
                                                <span v-if="!n.read_at" class="mt-1 h-2 w-2 rounded-full bg-blue-600 shrink-0" />
                                            </div>
                                            <p class="text-[11px] text-slate-600 mt-0.5">{{ n.data?.message }}</p>
                                            <div class="mt-1.5 flex items-center justify-between text-[10px] text-slate-400">
                                                <span>{{ n.created_at }}</span>
                                                <button
                                                    v-if="!n.read_at"
                                                    type="button"
                                                    @click="router.patch(route('notifications.read', n.id), {}, { preserveScroll: true })"
                                                    class="font-bold text-blue-600 hover:underline"
                                                >
                                                    Mark read
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="px-4 py-2 border-t border-slate-100 bg-slate-50/50 text-center">
                                        <Link :href="route('notifications.index')" class="text-xs font-bold text-blue-600 hover:underline">
                                            View all notifications
                                        </Link>
                                    </div>
                                </template>
                            </Dropdown>
                        </div>

                        <!-- User Profile Dropdown -->
                        <div class="relative">
                            <Dropdown align="right" width="56">
                                <template #trigger>
                                    <button
                                        type="button"
                                        class="flex items-center gap-2.5 p-1 rounded-full text-slate-700 hover:text-slate-900 focus:outline-none ring-offset-2 focus:ring-2 focus:ring-blue-500"
                                    >
                                        <div class="h-8 w-8 rounded-full overflow-hidden bg-gradient-to-tr from-brand-900 to-blue-700 flex items-center justify-center text-white text-xs font-bold ring-2 ring-blue-500/30">
                                            <img v-if="user?.avatar_url" :src="user.avatar_url" alt="Avatar" class="h-full w-full object-cover" />
                                            <span v-else>{{ user?.name?.charAt(0) || 'U' }}</span>
                                        </div>
                                        <div class="hidden md:flex flex-col text-left">
                                            <span class="text-xs font-bold text-slate-800 leading-tight">{{ user?.name }}</span>
                                            <span class="text-[10px] text-slate-500 capitalize">{{ roles[0] || 'Investor' }}</span>
                                        </div>
                                        <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                </template>

                                <template #content>
                                    <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/50">
                                        <p class="text-xs font-semibold text-slate-800">{{ user?.name }}</p>
                                        <p class="text-xs text-slate-500 truncate">{{ user?.email }}</p>
                                        <div class="mt-2 flex items-center gap-1.5">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                </svg>
                                                Active Account
                                            </span>
                                        </div>
                                    </div>

                                    <DropdownLink :href="route('profile.edit')" class="flex items-center gap-2 py-2">
                                        <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                        </svg>
                                        Profile Settings
                                    </DropdownLink>

                                    <DropdownLink :href="route('properties.index')" class="flex items-center gap-2 py-2">
                                        <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                        </svg>
                                        Explore Opportunities
                                    </DropdownLink>

                                    <div class="border-t border-slate-100">
                                        <DropdownLink :href="route('logout')" method="post" as="button" class="flex items-center gap-2 py-2 text-rose-600 hover:bg-rose-50 font-medium">
                                            <svg class="h-4 w-4 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                            </svg>
                                            Sign Out
                                        </DropdownLink>
                                    </div>
                                </template>
                            </Dropdown>
                        </div>
                    </div>
                </header>

                <!-- Page Header (Optional Slot) -->
                <div v-if="$slots.header" class="bg-white border-b border-slate-200/80 px-4 sm:px-6 lg:px-8 py-4 sm:py-5">
                    <slot name="header" />
                </div>

                <!-- Flash Notifications -->
                <div v-if="$page.props.flash?.success || $page.props.flash?.error" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 w-full">
                    <FlashBanner />
                </div>

                <!-- Main Content Body -->
                <main class="flex-1 pb-20 lg:pb-0 liquid-gradient-bg animate-glass-in">
                    <slot />
                </main>

                <PlatformFooter />

                <!-- Dynamic Mobile Bottom Navigation -->
                <nav class="lg:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 backdrop-blur-md border-t border-slate-200 px-2 py-1.5 grid grid-cols-4 gap-1 text-[11px] font-bold shadow-lg">
                    <Link
                        :href="route('dashboard')"
                        :class="route().current('dashboard') || route().current('agent.dashboard') ? 'text-blue-600' : 'text-slate-500'"
                        class="flex flex-col items-center justify-center py-1 rounded-xl"
                    >
                        <span>Dashboard</span>
                    </Link>
                    <Link
                        :href="route('properties.index')"
                        :class="route().current('properties.*') ? 'text-blue-600' : 'text-slate-500'"
                        class="flex flex-col items-center justify-center py-1 rounded-xl"
                    >
                        <span>Properties</span>
                    </Link>
                    <Link
                        v-if="isAgent"
                        :href="route('agent.earnings')"
                        :class="route().current('agent.earnings') ? 'text-blue-600' : 'text-slate-500'"
                        class="flex flex-col items-center justify-center py-1 rounded-xl"
                    >
                        <span>Referrals</span>
                    </Link>
                    <Link
                        v-else-if="isComplianceOfficer"
                        :href="route('admin.kyc.index')"
                        :class="route().current('admin.kyc.*') ? 'text-blue-600' : 'text-slate-500'"
                        class="flex flex-col items-center justify-center py-1 rounded-xl"
                    >
                        <span>KYC Desk</span>
                    </Link>
                    <Link
                        v-else
                        :href="route('investor.portfolio')"
                        :class="route().current('investor.portfolio') ? 'text-blue-600' : 'text-slate-500'"
                        class="flex flex-col items-center justify-center py-1 rounded-xl"
                    >
                        <span>Portfolio</span>
                    </Link>
                    <Link
                        :href="route('profile.edit')"
                        :class="route().current('profile.*') ? 'text-blue-600' : 'text-slate-500'"
                        class="flex flex-col items-center justify-center py-1 rounded-xl"
                    >
                        <span>Profile</span>
                    </Link>
                </nav>

                <!-- Platform Footer -->
                <footer class="border-t border-slate-200 bg-white py-6 px-4 sm:px-6 lg:px-8 text-center text-xs text-slate-500">
                    <div class="max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-3">
                        <p>&copy; {{ new Date().getFullYear() }} PropertyPro Institutional Real Estate Platform. All rights reserved.</p>
                        <div class="flex items-center gap-4 text-slate-400">
                            <span>Double-Entry Ledger Verified</span>
                            <span>&bull;</span>
                            <span>Legal Title Clearances Enforced</span>
                        </div>
                    </div>
                </footer>

                        <!-- Settings (Super Admin only) -->
                        <Link
                            :href="route('admin.configurations.index')"
                            :class="[
                                route().current('admin.configurations.index')
                                    ? 'bg-blue-600 text-white font-semibold shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70 hover:text-white',
                                'group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors'
                            ]"
                            :title="sidebarCollapsed ? 'Settings' : ''"
                            v-if="isSuperAdmin"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M12 8v4l3 3m6-6a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span v-if="!sidebarCollapsed" class="truncate">Settings</span>
                        </Link>
            </div>
        </div>
    </div>
</template>
