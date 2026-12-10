<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    isSuperAdmin: Boolean,
    general: Object,
    frontend: Object,
    payment: Object,
    smtp: Object,
    legalDocuments: Array,
    scheduledTasks: Array,
    systemInfo: Object,
});

const activeTab = ref('general');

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

const testEmailForm = useForm({
    recipient: '',
});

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
            <div>
                <h1 class="text-2xl font-black text-slate-900 tracking-tight">Administration Settings</h1>
                <p class="text-xs text-slate-500 mt-1">
                    Centralized platform configuration, payment gateways, SMTP, legal policies, and scheduled tasks.
                </p>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <!-- Tabs -->
            <div class="glass-surface rounded-2xl p-2 flex flex-wrap gap-2">
                <button
                    v-for="tab in [
                        { id: 'general', label: 'General & Frontend' },
                        ...(isSuperAdmin ? [{ id: 'payment', label: 'Payment Gateways' }, { id: 'smtp', label: 'Email & SMTP' }] : []),
                        { id: 'legal', label: 'Legal Documents' },
                        { id: 'system', label: 'System Updates' },
                        { id: 'cron', label: 'Scheduled Tasks' },
                    ]"
                    :key="tab.id"
                    type="button"
                    @click="activeTab = tab.id"
                    :class="[
                        'px-4 py-2 rounded-xl text-xs font-bold transition-all',
                        activeTab === tab.id ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'
                    ]"
                >
                    {{ tab.label }}
                </button>
            </div>

            <!-- General & Frontend -->
            <form v-if="activeTab === 'general'" @submit.prevent="generalForm.post(route('admin.settings.general'))" class="glass-card p-6 space-y-4">
                <h2 class="text-sm font-bold text-slate-900">General Site & Frontend Configuration</h2>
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
                    Save General & Frontend Settings
                </button>
            </form>

            <!-- Payment Gateways (Super Admin Only) -->
            <form v-if="activeTab === 'payment' && isSuperAdmin" @submit.prevent="paymentForm.post(route('admin.settings.payment'))" class="glass-card p-6 space-y-4">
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
            <div v-if="activeTab === 'smtp' && isSuperAdmin" class="space-y-4">
                <form @submit.prevent="smtpForm.post(route('admin.settings.smtp'))" class="glass-card p-6 space-y-4">
                    <h2 class="text-sm font-bold text-slate-900">Email & SMTP Configuration</h2>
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
            <form v-if="activeTab === 'legal'" @submit.prevent="legalForm.post(route('admin.settings.legal'))" class="glass-card p-6 space-y-4">
                <h2 class="text-sm font-bold text-slate-900">Terms, Conditions & Legal Documents</h2>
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
            <div v-if="activeTab === 'system'" class="glass-card p-6 space-y-3 text-xs">
                <h2 class="text-sm font-bold text-slate-900">System Compatibility & Version Status</h2>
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
            <div v-if="activeTab === 'cron'" class="glass-card p-6 space-y-3">
                <h2 class="text-sm font-bold text-slate-900">Registered Scheduled Tasks</h2>
                <div class="divide-y divide-slate-100 text-xs">
                    <div v-for="(task, i) in scheduledTasks" :key="i" class="py-2.5 flex items-center justify-between gap-4">
                        <span class="font-mono text-slate-800">{{ task.command }}</span>
                        <span class="font-mono text-indigo-600">{{ task.expression }}</span>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
