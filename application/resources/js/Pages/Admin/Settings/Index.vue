<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const props = defineProps({
    isSuperAdmin: Boolean,
    general: Object,
    branding: Object,
    frontend: Object,
    registration: Object,
    kyc: Object,
    property: Object,
    investment: Object,
    fractional: Object,
    reservation: Object,
    affiliate: Object,
    wallet: Object,
    withdrawal: Object,
    instalment: Object,
    dividend: Object,
    notifications: Object,
    documents: Object,
    invoice: Object,
    reports: Object,
    audit: Object,
    backup: Object,
    payment: Object,
    smtp: Object,
    banking: Object,
    sms: Object,
    security: Object,
    integrations: Object,
    legalDocuments: Array,
    scheduledTasks: Array,
    systemInfo: Object,
});

const activeTab = ref('general');
const searchQuery = ref('');

const categories = computed(() => {
    const all = [
        { id: 'general', label: 'General & Frontend', group: 'Core' },
        { id: 'branding', label: 'Branding & Appearance', group: 'Core' },
        { id: 'registration', label: 'User & Registration', group: 'Access' },
        { id: 'kyc', label: 'KYC & Compliance', group: 'Access' },
        { id: 'property', label: 'Property Settings', group: 'Assets' },
        { id: 'investment', label: 'Investment Rules', group: 'Assets' },
        { id: 'fractional', label: 'Fractional Ownership', group: 'Assets' },
        { id: 'reservation', label: 'Reservations (24h)', group: 'Assets' },
        { id: 'affiliate', label: 'Affiliate & 3-Gen Referral', group: 'Growth' },
        { id: 'wallet', label: 'Wallet & NGN Ledger', group: 'Finance' },
        { id: 'withdrawal', label: 'Withdrawals (₦10k Min)', group: 'Finance' },
        { id: 'instalment', label: 'Instalments', group: 'Finance' },
        { id: 'dividend', label: 'Dividends & WHT', group: 'Finance' },
        ...(props.isSuperAdmin ? [
            { id: 'payment', label: 'Payment Gateways', group: 'Super Admin' },
            { id: 'banking', label: 'Banking & Settlement', group: 'Super Admin' },
            { id: 'smtp', label: 'Email & SMTP', group: 'Super Admin' },
            { id: 'sms', label: 'SMS Provider', group: 'Super Admin' },
            { id: 'security', label: 'Security Policies', group: 'Super Admin' },
            { id: 'integrations', label: 'Integrations & API', group: 'Super Admin' },
        ] : []),
        { id: 'notifications', label: 'Notifications', group: 'Operations' },
        { id: 'documents', label: 'Documents & Storage', group: 'Operations' },
        { id: 'invoice', label: 'Invoices & Receipts', group: 'Operations' },
        { id: 'reports', label: 'Reports & Analytics', group: 'Operations' },
        { id: 'legal', label: 'Legal Documents', group: 'Governance' },
        { id: 'audit', label: 'Audit & Retention', group: 'Governance' },
        { id: 'backup', label: 'Backup & Recovery', group: 'System' },
        { id: 'cron', label: 'Scheduled Tasks', group: 'System' },
        { id: 'system', label: 'System Updates & Health', group: 'System' },
    ];

    if (!searchQuery.value.trim()) return all;
    const q = searchQuery.value.toLowerCase();
    return all.filter((c) => c.label.toLowerCase().includes(q) || c.group.toLowerCase().includes(q));
});

const categorySchemas = {
    branding: [
        { key: 'primary_color', label: 'Primary Color (Hex)', default: '#1d4ed8' },
        { key: 'secondary_color', label: 'Secondary Color (Hex)', default: '#0f172a' },
        { key: 'footer_text', label: 'Footer Text', default: 'PropertyPro a Subsidiary of Property Link Connect' },
        { key: 'developer_credit', label: 'Developer Credit', default: 'Developed by Weblify Digital Hub' },
    ],
    registration: [
        { key: 'registration_enabled', label: 'Public Registration', default: '1', toggle: true },
        { key: 'email_verification_required', label: 'Require Email Verification', default: '1', toggle: true },
        { key: 'session_timeout_minutes', label: 'Session Timeout (Minutes)', default: '120' },
        { key: 'max_login_attempts', label: 'Max Login Attempts', default: '5' },
    ],
    kyc: [
        { key: 'kyc_enabled', label: 'KYC Enforcement', default: '1', toggle: true },
        { key: 'allowed_formats', label: 'Allowed Formats', default: 'jpeg,png,pdf' },
        { key: 'max_document_kb', label: 'Max Document Size (KB)', default: '5120' },
    ],
    property: [
        { key: 'max_images_per_property', label: 'Max Images Per Property', default: '12' },
        { key: 'require_legal_clearance', label: 'Require Legal Clearance', default: '1', toggle: true },
    ],
    investment: [
        { key: 'min_investment_ngn', label: 'Minimum Investment (NGN)', default: '100000' },
        { key: 'max_investment_ngn', label: 'Maximum Investment (NGN)', default: '500000000' },
    ],
    fractional: [
        { key: 'fractional_enabled', label: 'Fractional Ownership', default: '1', toggle: true },
        { key: 'min_units', label: 'Minimum Ownership Units', default: '1' },
    ],
    reservation: [
        { key: 'reservation_expiry_hours', label: 'Default Expiry Period (Hours)', default: '24' },
        { key: 'prevent_duplicate_reservations', label: 'Prevent Duplicate Reservations', default: '1', toggle: true },
    ],
    affiliate: [
        { key: 'referral_enabled', label: 'Referral System', default: '1', toggle: true },
        { key: 'referral_generations', label: 'Generations (Fixed 3-Tier)', default: '3' },
        { key: 'holding_period_days', label: 'Commission Holding Period (Days)', default: '14' },
    ],
    wallet: [
        { key: 'currency_code', label: 'Platform Currency (NGN-Only)', default: 'NGN' },
        { key: 'daily_deposit_limit_ngn', label: 'Daily Deposit Limit (NGN)', default: '100000000' },
    ],
    withdrawal: [
        { key: 'min_withdrawal_ngn', label: 'Minimum Withdrawal (NGN)', default: '10000' },
        { key: 'max_withdrawal_ngn', label: 'Maximum Withdrawal (NGN)', default: '50000000' },
    ],
    instalment: [
        { key: 'instalments_enabled', label: 'Instalments Enabled', default: '1', toggle: true },
        { key: 'reminder_days_before', label: 'Reminder Days Before Due', default: '3' },
        { key: 'grace_period_days', label: 'Grace Period (Days)', default: '5' },
    ],
    dividend: [
        { key: 'require_distribution_approval', label: 'Require Admin Approval', default: '1', toggle: true },
        { key: 'wht_rate_percent', label: 'Statutory WHT Rate (%)', default: '10' },
    ],
    banking: [
        { key: 'settlement_bank_name', label: 'Settlement Bank Name', default: '' },
        { key: 'settlement_account_number', label: 'Settlement Account Number', default: '' },
        { key: 'bank_verification_api_key', label: 'Verification API Key (Encrypted)', default: '', secret: true },
    ],
    sms: [
        { key: 'sms_provider', label: 'SMS Provider', default: 'termii' },
        { key: 'sms_sender_id', label: 'Sender ID', default: 'PropertyPro' },
        { key: 'sms_api_key', label: 'SMS API Key (Encrypted)', default: '', secret: true },
    ],
    notifications: [
        { key: 'in_app_enabled', label: 'In-App Notifications', default: '1', toggle: true },
        { key: 'email_enabled', label: 'Email Notifications', default: '1', toggle: true },
    ],
    documents: [
        { key: 'max_upload_mb', label: 'Max Upload Size (MB)', default: '10' },
        { key: 'avatar_max_kb', label: 'Avatar Upload Limit (KB)', default: '2048' },
    ],
    invoice: [
        { key: 'invoice_prefix', label: 'Invoice Prefix', default: 'PP-INV-' },
        { key: 'receipt_prefix', label: 'Receipt Prefix', default: 'PP-RCP-' },
    ],
    reports: [
        { key: 'default_range_days', label: 'Default Date Range (Days)', default: '30' },
        { key: 'csv_formula_protection', label: 'CSV Formula Neutralization', default: '1', toggle: true },
    ],
    security: [
        { key: 'min_password_length', label: 'Minimum Password Length', default: '8' },
        { key: 'enforce_security_headers', label: 'Security Headers Enabled', default: '1', toggle: true },
    ],
    audit: [
        { key: 'audit_retention_days', label: 'Audit Log Retention (Days)', default: '365' },
    ],
    backup: [
        { key: 'backup_schedule', label: 'Backup Schedule', default: 'daily' },
        { key: 'backup_retention_days', label: 'Backup Retention (Days)', default: '30' },
    ],
    integrations: [
        { key: 'api_webhook_secret', label: 'Webhook Signing Secret (Encrypted)', default: '', secret: true },
    ],
};

const categoryState = reactive({});
Object.entries(categorySchemas).forEach(([cat, fields]) => {
    categoryState[cat] = {};
    fields.forEach((f) => {
        categoryState[cat][f.key] = props[cat]?.[f.key] ?? f.default;
    });
});

const savingCategory = ref(false);
const saveCategory = (category) => {
    savingCategory.value = true;
    router.post(
        route('admin.settings.category', category),
        { settings: categoryState[category] },
        {
            preserveScroll: true,
            onFinish: () => {
                savingCategory.value = false;
            },
        }
    );
};

const generalForm = useForm({
    site_name: props.general?.site_name || 'PropertyPro',
    site_description: props.general?.site_description || '',
    contact_email: props.general?.contact_email || 'support@propertypro.test',
    support_phone: props.general?.support_phone || '',
    business_address: props.general?.business_address || '',
    website_url: props.general?.website_url || '',
    timezone: props.general?.timezone || 'Africa/Lagos',
    hero_title: props.frontend?.hero_title || '',
    hero_subtitle: props.frontend?.hero_subtitle || '',
    seo_title: props.frontend?.seo_title || '',
    seo_description: props.frontend?.seo_description || '',
});

const paymentForm = useForm({
    paystack_mode: props.payment?.paystack_mode || 'test',
    paystack_public_key: props.payment?.paystack_public_key || '',
    paystack_secret_key: props.payment?.paystack_secret_key || '',
    paystack_enabled: props.payment?.paystack_enabled === '1',
    flutterwave_mode: props.payment?.flutterwave_mode || 'test',
    flutterwave_public_key: props.payment?.flutterwave_public_key || '',
    flutterwave_secret_key: props.payment?.flutterwave_secret_key || '',
    flutterwave_enabled: props.payment?.flutterwave_enabled === '1',
});

const smtpForm = useForm({
    mail_mailer: props.smtp?.mail_mailer || 'smtp',
    mail_host: props.smtp?.mail_host || '',
    mail_port: props.smtp?.mail_port || '587',
    mail_username: props.smtp?.mail_username || '',
    mail_password: props.smtp?.mail_password || '',
    mail_encryption: props.smtp?.mail_encryption || 'tls',
    mail_from_name: props.smtp?.mail_from_name || 'PropertyPro',
    mail_from_address: props.smtp?.mail_from_address || 'noreply@propertypro.test',
});

const testEmailForm = useForm({ recipient: '' });

const logoForm = useForm({ logo: null });
const uploadLogo = () => {
    logoForm.post(route('admin.settings.logo'), {
        preserveScroll: true,
        onSuccess: () => logoForm.reset(),
    });
};

const parsedMenu = (() => {
    try {
        return props.frontend?.header_menu ? JSON.parse(props.frontend.header_menu) : [];
    } catch {
        return [];
    }
})();

const headerMenuForm = useForm({
    items: parsedMenu.length ? parsedMenu : [{ label: 'Properties', url: '/properties' }],
});

const addMenuItem = () => headerMenuForm.items.push({ label: '', url: '/' });
const removeMenuItem = (idx) => headerMenuForm.items.splice(idx, 1);

const legalForm = useForm({
    slug: 'terms',
    title: 'Terms and Conditions',
    content: '',
    is_published: true,
});

const selectLegalDoc = (slug) => {
    const doc = props.legalDocuments?.find((d) => d.slug === slug);
    legalForm.slug = slug;
    legalForm.title = doc?.title || slug.toUpperCase();
    legalForm.content = doc?.content || '';
    legalForm.is_published = doc ? !!doc.is_published : true;
};
</script>

<template>
    <Head title="Platform Administration Settings — PropertyPro" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 tracking-tight">Administration Settings Centre</h1>
                    <p class="text-xs text-slate-500 mt-1">
                        Centralized platform configuration, encrypted credentials, policies, and system health.
                    </p>
                </div>
                <input
                    v-model="searchQuery"
                    type="text"
                    placeholder="Search settings categories..."
                    class="rounded-xl border-slate-200 text-xs px-3 py-2 w-64 focus:border-blue-500 focus:ring-blue-500"
                />
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-4 gap-6">
            <!-- Category Sidebar -->
            <aside class="glass-surface rounded-2xl p-3 space-y-1 h-fit">
                <button
                    v-for="cat in categories"
                    :key="cat.id"
                    type="button"
                    @click="activeTab = cat.id"
                    :class="[
                        'w-full text-left px-3 py-2 rounded-xl text-xs font-semibold flex items-center justify-between transition-all',
                        activeTab === cat.id ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'
                    ]"
                >
                    <span>{{ cat.label }}</span>
                    <span class="text-[10px] opacity-75">{{ cat.group }}</span>
                </button>
            </aside>

            <!-- Active Settings Panel -->
            <div class="lg:col-span-3 space-y-6">
                <!-- General & Frontend -->
                <form v-if="activeTab === 'general'" @submit.prevent="generalForm.post(route('admin.settings.general'))" class="glass-card p-6 space-y-4">
                    <h2 class="text-sm font-bold text-slate-900">General Site &amp; Frontend Configuration</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <div>
                            <label class="font-semibold text-slate-700">Platform Name</label>
                            <input v-model="generalForm.site_name" type="text" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Contact Email</label>
                            <input v-model="generalForm.contact_email" type="email" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Support Phone</label>
                            <input v-model="generalForm.support_phone" type="text" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Timezone</label>
                            <input v-model="generalForm.timezone" type="text" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="font-semibold text-slate-700">Homepage Hero Title</label>
                            <input v-model="generalForm.hero_title" type="text" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="font-semibold text-slate-700">SEO Title</label>
                            <input v-model="generalForm.seo_title" type="text" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                        </div>
                    </div>
                    <button type="submit" :disabled="generalForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold">
                        Save General &amp; Frontend Settings
                    </button>
                </form>

                <!-- Header Menu Editor (shown under General & Frontend) -->
                <form v-if="activeTab === 'general'" @submit.prevent="headerMenuForm.post(route('admin.settings.header_menu'))" class="glass-card p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-bold text-slate-900">Header Navigation Menu</h2>
                        <button type="button" @click="addMenuItem" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold text-slate-700">
                            + Add Link
                        </button>
                    </div>
                    <div class="space-y-2">
                        <div v-for="(item, idx) in headerMenuForm.items" :key="idx" class="flex items-center gap-2 text-xs">
                            <input v-model="item.label" type="text" placeholder="Label (e.g. Properties)" class="flex-1 rounded-xl border-slate-200 text-xs" />
                            <input v-model="item.url" type="text" placeholder="/properties" class="flex-1 rounded-xl border-slate-200 text-xs" />
                            <button type="button" @click="removeMenuItem(idx)" class="px-2.5 py-2 rounded-xl bg-rose-50 text-rose-600 font-semibold">
                                Remove
                            </button>
                        </div>
                    </div>
                    <button type="submit" :disabled="headerMenuForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold">
                        Save Header Menu
                    </button>
                </form>

                <!-- Payment Gateways (Super Admin Only) -->
                <form v-else-if="activeTab === 'payment' && isSuperAdmin" @submit.prevent="paymentForm.post(route('admin.settings.payment'))" class="glass-card p-6 space-y-4">
                    <h2 class="text-sm font-bold text-slate-900">Payment Gateway Configuration (Encrypted)</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <div>
                            <label class="font-semibold text-slate-700">Paystack Mode</label>
                            <select v-model="paymentForm.paystack_mode" class="mt-1 w-full rounded-xl border-slate-200 text-xs">
                                <option value="test">Test</option>
                                <option value="live">Live</option>
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Paystack Public Key</label>
                            <input v-model="paymentForm.paystack_public_key" type="text" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Paystack Secret Key (masked after save)</label>
                            <input v-model="paymentForm.paystack_secret_key" type="password" autocomplete="off" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Flutterwave Mode</label>
                            <select v-model="paymentForm.flutterwave_mode" class="mt-1 w-full rounded-xl border-slate-200 text-xs">
                                <option value="test">Test</option>
                                <option value="live">Live</option>
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Flutterwave Public Key</label>
                            <input v-model="paymentForm.flutterwave_public_key" type="text" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                        </div>
                        <div>
                            <label class="font-semibold text-slate-700">Flutterwave Secret Key (masked after save)</label>
                            <input v-model="paymentForm.flutterwave_secret_key" type="password" autocomplete="off" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                        </div>
                    </div>
                    <button type="submit" :disabled="paymentForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold">
                        Save Payment Credentials
                    </button>
                </form>

                <!-- Email & SMTP (Super Admin Only) -->
                <div v-else-if="activeTab === 'smtp' && isSuperAdmin" class="space-y-4">
                    <form @submit.prevent="smtpForm.post(route('admin.settings.smtp'))" class="glass-card p-6 space-y-4">
                        <h2 class="text-sm font-bold text-slate-900">Email &amp; SMTP Configuration</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                            <div>
                                <label class="font-semibold text-slate-700">SMTP Host</label>
                                <input v-model="smtpForm.mail_host" type="text" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                            </div>
                            <div>
                                <label class="font-semibold text-slate-700">SMTP Port</label>
                                <input v-model="smtpForm.mail_port" type="number" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                            </div>
                            <div>
                                <label class="font-semibold text-slate-700">Sender Name</label>
                                <input v-model="smtpForm.mail_from_name" type="text" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                            </div>
                            <div>
                                <label class="font-semibold text-slate-700">Sender Email</label>
                                <input v-model="smtpForm.mail_from_address" type="email" class="mt-1 w-full rounded-xl border-slate-200 text-xs" />
                            </div>
                        </div>
                        <button type="submit" :disabled="smtpForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold">
                            Save SMTP Settings
                        </button>
                    </form>

                    <form @submit.prevent="testEmailForm.post(route('admin.settings.smtp.test'))" class="glass-card p-6 flex flex-wrap items-center gap-3">
                        <input v-model="testEmailForm.recipient" type="email" placeholder="recipient@example.com" class="rounded-xl border-slate-200 text-xs w-64" />
                        <button type="submit" :disabled="testEmailForm.processing" class="px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold">
                            Send Test Email
                        </button>
                    </form>
                </div>

                <!-- Legal Documents -->
                <form v-else-if="activeTab === 'legal'" @submit.prevent="legalForm.post(route('admin.settings.legal'))" class="glass-card p-6 space-y-4">
                    <h2 class="text-sm font-bold text-slate-900">Terms, Conditions &amp; Legal Documents</h2>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="slug in ['terms', 'privacy', 'disclaimer', 'refund', 'risk']" :key="slug" type="button" @click="selectLegalDoc(slug)" class="px-3 py-1.5 rounded-lg bg-slate-100 text-xs font-semibold uppercase">
                            {{ slug }}
                        </button>
                    </div>
                    <input v-model="legalForm.title" type="text" class="w-full rounded-xl border-slate-200 text-xs" placeholder="Document Title" />
                    <textarea v-model="legalForm.content" rows="6" class="w-full rounded-xl border-slate-200 text-xs" placeholder="Legal policy content..."></textarea>
                    <button type="submit" :disabled="legalForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold">
                        Publish Legal Document
                    </button>
                </form>

                <!-- System Updates -->
                <div v-else-if="activeTab === 'system'" class="glass-card p-6 space-y-3 text-xs">
                    <h2 class="text-sm font-bold text-slate-900">System Compatibility &amp; Version Status</h2>
                    <p>App Version: <span class="font-semibold">{{ systemInfo?.app_version }}</span></p>
                    <p>Laravel Version: <span class="font-semibold">{{ systemInfo?.laravel_version }}</span></p>
                    <p>PHP Version: <span class="font-semibold">{{ systemInfo?.php_version }}</span></p>
                    <p>Environment: <span class="font-semibold uppercase">{{ systemInfo?.environment }}</span></p>
                    <p>Platform Currency: <span class="font-semibold">{{ systemInfo?.currency }} (Fixed)</span></p>
                    <div v-if="isSuperAdmin" class="pt-3">
                        <button
                            type="button"
                            @click="$inertia.post(route('admin.settings.system_check'))"
                            class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold transition-colors"
                        >
                            Run System Health &amp; Cache Refresh
                        </button>
                    </div>
                </div>

                <!-- Scheduled Tasks -->
                <div v-else-if="activeTab === 'cron'" class="glass-card p-6 space-y-3">
                    <h2 class="text-sm font-bold text-slate-900">Registered Scheduled Tasks</h2>
                    <div class="divide-y divide-slate-100 text-xs">
                        <div v-for="(task, i) in scheduledTasks" :key="i" class="py-2.5 flex items-center justify-between gap-4">
                            <span class="font-mono text-slate-800">{{ task.command }}</span>
                            <span class="font-mono text-indigo-600">{{ task.expression }}</span>
                        </div>
                    </div>
                </div>

                <!-- Generic Categorized Settings -->
                <div v-else-if="categorySchemas[activeTab]" class="space-y-4">
                    <form v-if="activeTab === 'branding'" @submit.prevent="uploadLogo" class="glass-card p-6 space-y-4">
                        <h2 class="text-sm font-bold text-slate-900">Site Logo Upload</h2>
                        <div class="flex flex-wrap items-center gap-4">
                            <img v-if="$page.props.siteBranding?.logo_url" :src="$page.props.siteBranding.logo_url" alt="Site Logo" class="h-12 w-auto rounded-lg border border-slate-200 p-1 bg-white" />
                            <input type="file" accept="image/jpeg,image/png,image/webp,image/svg+xml" @change="(e) => (logoForm.logo = e.target.files?.[0])" class="text-xs text-slate-600" />
                            <button type="submit" :disabled="!logoForm.logo || logoForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 disabled:opacity-50 text-white text-xs font-bold">
                                {{ logoForm.processing ? 'Uploading...' : 'Upload Logo' }}
                            </button>
                        </div>
                    </form>

                    <form
                        @submit.prevent="saveCategory(activeTab)"
                        class="glass-card p-6 space-y-4"
                    >
                    <h2 class="text-sm font-bold text-slate-900 capitalize">{{ activeTab }} Settings</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <div v-for="field in categorySchemas[activeTab]" :key="field.key">
                            <label class="font-semibold text-slate-700 block">{{ field.label }}</label>
                            <div v-if="field.toggle" class="mt-2 flex items-center gap-3">
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="categoryState[activeTab][field.key] === '1'"
                                    @click="categoryState[activeTab][field.key] = categoryState[activeTab][field.key] === '1' ? '0' : '1'"
                                    :class="[
                                        'relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none',
                                        categoryState[activeTab][field.key] === '1' ? 'bg-blue-600' : 'bg-slate-200'
                                    ]"
                                >
                                    <span
                                        :class="[
                                            'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out',
                                            categoryState[activeTab][field.key] === '1' ? 'translate-x-5' : 'translate-x-0'
                                        ]"
                                    />
                                </button>
                                <span class="text-xs font-bold" :class="categoryState[activeTab][field.key] === '1' ? 'text-blue-600' : 'text-slate-400'">
                                    {{ categoryState[activeTab][field.key] === '1' ? 'On' : 'Off' }}
                                </span>
                            </div>
                            <input
                                v-else
                                v-model="categoryState[activeTab][field.key]"
                                :type="field.secret ? 'password' : 'text'"
                                autocomplete="off"
                                class="mt-1 w-full rounded-xl border-slate-200 text-xs"
                            />
                        </div>
                    </div>
                    <button
                        type="submit"
                        :disabled="savingCategory"
                        class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 disabled:opacity-50 text-white text-xs font-bold"
                    >
                        {{ savingCategory ? 'Saving...' : 'Save Settings' }}
                    </button>
                </form>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
