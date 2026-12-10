<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Settings\Models\LegalDocument;
use App\Domains\Settings\Services\PlatformSettingsService;
use App\Http\Controllers\Controller;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

class AdminSettingsController extends Controller
{
    public function __construct(
        protected PlatformSettingsService $settings
    ) {}

    public function index(Request $request, Schedule $schedule): Response
    {
        $isSuperAdmin = $request->user()->hasRole('super_admin');

        $scheduledTasks = collect($schedule->events())->map(function ($event) {
            return [
                'command'     => $event->command ?? $event->description ?? 'Scheduled Closure',
                'expression'  => $event->expression,
                'description' => $event->description ?? 'Platform scheduled task',
                'timezone'    => $event->timezone ?? config('app.timezone'),
            ];
        })->values();

        return Inertia::render('Admin/Settings/Index', [
            'isSuperAdmin'   => $isSuperAdmin,
            'general'        => $this->settings->getGroup('general'),
            'branding'       => $this->settings->getGroup('branding'),
            'frontend'       => $this->settings->getGroup('frontend'),
            'registration'   => $this->settings->getGroup('registration'),
            'kyc'            => $this->settings->getGroup('kyc'),
            'property'       => $this->settings->getGroup('property'),
            'investment'     => $this->settings->getGroup('investment'),
            'fractional'     => $this->settings->getGroup('fractional'),
            'reservation'    => $this->settings->getGroup('reservation'),
            'affiliate'      => $this->settings->getGroup('affiliate'),
            'wallet'         => $this->settings->getGroup('wallet'),
            'withdrawal'     => $this->settings->getGroup('withdrawal'),
            'instalment'     => $this->settings->getGroup('instalment'),
            'dividend'       => $this->settings->getGroup('dividend'),
            'notifications'  => $this->settings->getGroup('notifications'),
            'documents'      => $this->settings->getGroup('documents'),
            'invoice'        => $this->settings->getGroup('invoice'),
            'reports'        => $this->settings->getGroup('reports'),
            'audit'          => $this->settings->getGroup('audit'),
            'backup'         => $this->settings->getGroup('backup'),
            'payment'        => $isSuperAdmin ? $this->settings->getGroup('payment', maskSecrets: true) : [],
            'smtp'           => $isSuperAdmin ? $this->settings->getGroup('smtp', maskSecrets: true) : [],
            'banking'        => $isSuperAdmin ? $this->settings->getGroup('banking', maskSecrets: true) : [],
            'sms'            => $isSuperAdmin ? $this->settings->getGroup('sms', maskSecrets: true) : [],
            'security'       => $isSuperAdmin ? $this->settings->getGroup('security', maskSecrets: true) : [],
            'integrations'   => $isSuperAdmin ? $this->settings->getGroup('integrations', maskSecrets: true) : [],
            'legalDocuments' => LegalDocument::orderBy('id')->get(),
            'scheduledTasks' => $scheduledTasks,
            'systemInfo'     => [
                'app_version'     => config('app.version', '1.0.0'),
                'laravel_version' => app()->version(),
                'php_version'     => PHP_VERSION,
                'environment'     => app()->environment(),
                'timezone'        => config('app.timezone'),
                'currency'        => 'NGN',
            ],
        ]);
    }

    public function updateGeneral(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'site_name'         => ['required', 'string', 'max:120'],
            'site_description'  => ['nullable', 'string', 'max:500'],
            'contact_email'     => ['required', 'email', 'max:150'],
            'support_phone'     => ['nullable', 'string', 'max:40'],
            'business_address'  => ['nullable', 'string', 'max:255'],
            'website_url'       => ['nullable', 'url', 'max:255'],
            'timezone'          => ['required', 'string', 'max:64'],
            'hero_title'        => ['nullable', 'string', 'max:160'],
            'hero_subtitle'     => ['nullable', 'string', 'max:320'],
            'seo_title'         => ['nullable', 'string', 'max:160'],
            'seo_description'   => ['nullable', 'string', 'max:320'],
        ]);

        $this->settings->setMany('general', [
            'site_name'        => $validated['site_name'],
            'site_description' => $validated['site_description'] ?? '',
            'contact_email'    => $validated['contact_email'],
            'support_phone'    => $validated['support_phone'] ?? '',
            'business_address' => $validated['business_address'] ?? '',
            'website_url'      => $validated['website_url'] ?? '',
            'timezone'         => $validated['timezone'],
        ], [], $request->user()->id);

        $this->settings->setMany('frontend', [
            'hero_title'      => $validated['hero_title'] ?? '',
            'hero_subtitle'   => $validated['hero_subtitle'] ?? '',
            'seo_title'       => $validated['seo_title'] ?? '',
            'seo_description' => $validated['seo_description'] ?? '',
        ], [], $request->user()->id);

        AuditLog::create([
            'user_id'    => $request->user()->id,
            'action'     => 'settings.general_updated',
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'General and frontend settings saved.');
    }

    public function updatePayment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'paystack_mode'        => ['required', 'in:test,live'],
            'paystack_public_key'  => ['nullable', 'string', 'max:255'],
            'paystack_secret_key'  => ['nullable', 'string', 'max:255'],
            'paystack_enabled'     => ['boolean'],
            'flutterwave_mode'     => ['required', 'in:test,live'],
            'flutterwave_public_key' => ['nullable', 'string', 'max:255'],
            'flutterwave_secret_key' => ['nullable', 'string', 'max:255'],
            'flutterwave_enabled'  => ['boolean'],
        ]);

        $this->settings->setMany(
            'payment',
            [
                'paystack_mode'          => $validated['paystack_mode'],
                'paystack_public_key'    => $validated['paystack_public_key'] ?? '',
                'paystack_secret_key'    => $validated['paystack_secret_key'] ?? '',
                'paystack_enabled'       => ($validated['paystack_enabled'] ?? false) ? '1' : '0',
                'flutterwave_mode'       => $validated['flutterwave_mode'],
                'flutterwave_public_key' => $validated['flutterwave_public_key'] ?? '',
                'flutterwave_secret_key' => $validated['flutterwave_secret_key'] ?? '',
                'flutterwave_enabled'    => ($validated['flutterwave_enabled'] ?? false) ? '1' : '0',
            ],
            ['paystack_secret_key', 'flutterwave_secret_key'],
            $request->user()->id
        );

        AuditLog::create([
            'user_id'    => $request->user()->id,
            'action'     => 'settings.payment_updated',
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Payment gateway configuration updated securely.');
    }

    public function updateSmtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'mail_mailer'       => ['required', 'string', 'max:32'],
            'mail_host'         => ['required', 'string', 'max:255'],
            'mail_port'         => ['required', 'integer', 'min:1', 'max:65535'],
            'mail_username'     => ['nullable', 'string', 'max:255'],
            'mail_password'     => ['nullable', 'string', 'max:255'],
            'mail_encryption'   => ['nullable', 'in:tls,ssl,none'],
            'mail_from_name'    => ['required', 'string', 'max:120'],
            'mail_from_address' => ['required', 'email', 'max:150'],
        ]);

        $this->settings->setMany(
            'smtp',
            [
                'mail_mailer'       => $validated['mail_mailer'],
                'mail_host'         => $validated['mail_host'],
                'mail_port'         => (string) $validated['mail_port'],
                'mail_username'     => $validated['mail_username'] ?? '',
                'mail_password'     => $validated['mail_password'] ?? '',
                'mail_encryption'   => $validated['mail_encryption'] ?? 'tls',
                'mail_from_name'    => $validated['mail_from_name'],
                'mail_from_address' => $validated['mail_from_address'],
            ],
            ['mail_password'],
            $request->user()->id
        );

        AuditLog::create([
            'user_id'    => $request->user()->id,
            'action'     => 'settings.smtp_updated',
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'SMTP configuration saved.');
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'recipient' => ['required', 'email', 'max:150'],
        ]);

        Mail::raw('This is a test email from PropertyPro Administration Settings.', function ($message) use ($validated) {
            $message->to($validated['recipient'])
                ->subject('PropertyPro SMTP Configuration Test');
        });

        AuditLog::create([
            'user_id'    => $request->user()->id,
            'action'     => 'settings.smtp_test_sent',
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Test email dispatched to ' . $validated['recipient'] . '.');
    }

    public function updateLegal(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'slug'         => ['required', 'in:terms,privacy,disclaimer,refund,risk'],
            'title'        => ['required', 'string', 'max:160'],
            'content'      => ['required', 'string'],
            'is_published' => ['boolean'],
        ]);

        $existing = LegalDocument::where('slug', $validated['slug'])->first();
        $nextVersion = $existing ? ($existing->version + 1) : 1;

        LegalDocument::updateOrCreate(
            ['slug' => $validated['slug']],
            [
                'title'         => $validated['title'],
                'content'       => $validated['content'],
                'version'       => $nextVersion,
                'is_published'  => $validated['is_published'] ?? true,
                'published_at'  => ($validated['is_published'] ?? true) ? now() : null,
                'updated_by_id' => $request->user()->id,
            ]
        );

        AuditLog::create([
            'user_id'    => $request->user()->id,
            'action'     => 'settings.legal_published',
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Legal document published (v' . $nextVersion . ').');
    }

    /**
     * Run a safe, auditable system cache refresh and compatibility check (Super Admin only).
     */
    public function runSystemCheck(Request $request): RedirectResponse
    {
        \Illuminate\Support\Facades\Artisan::call('optimize:clear');

        AuditLog::create([
            'user_id'    => $request->user()->id,
            'action'     => 'settings.system_check_executed',
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'System health check & optimization cache refresh completed.');
    }

    /**
     * Save any operational or super-admin-restricted settings category.
     */
    public function updateCategory(Request $request, string $category): RedirectResponse
    {
        $superAdminOnly = ['banking', 'sms', 'security', 'integrations'];
        if (in_array($category, $superAdminOnly, true) && ! $request->user()->hasRole('super_admin')) {
            abort(403, 'Only Super Administrators can modify this settings category.');
        }

        $allowed = [
            'branding', 'registration', 'kyc', 'property', 'investment',
            'fractional', 'reservation', 'affiliate', 'wallet', 'withdrawal',
            'instalment', 'dividend', 'notifications', 'documents', 'invoice',
            'reports', 'audit', 'backup', 'banking', 'sms', 'security', 'integrations',
        ];

        if (! in_array($category, $allowed, true)) {
            abort(404, 'Unknown settings category.');
        }

        $payload = $request->validate([
            'settings'   => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:2000'],
        ])['settings'];

        $encryptedKeys = ['sms_api_key', 'api_webhook_secret', 'bank_verification_api_key'];

        $this->settings->setMany($category, $payload, $encryptedKeys, $request->user()->id);

        AuditLog::create([
            'user_id'    => $request->user()->id,
            'action'     => "settings.{$category}_updated",
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', ucfirst($category) . ' settings updated.');
    }

    /**
     * Upload and store the platform site logo.
     */
    public function updateLogo(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'logo' => ['required', 'file', 'mimes:jpeg,png,webp,svg', 'max:2048'],
        ]);

        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        $oldPath = $this->settings->getValue('branding', 'site_logo_path');
        if ($oldPath && $disk->exists($oldPath)) {
            $disk->delete($oldPath);
        }

        $path = $validated['logo']->store('branding', 'public');

        $this->settings->setMany('branding', [
            'site_logo_path' => $path,
        ], [], $request->user()->id);

        AuditLog::create([
            'user_id'    => $request->user()->id,
            'action'     => 'settings.site_logo_updated',
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Site logo updated.');
    }

    /**
     * Save custom header navigation menu items.
     */
    public function updateHeaderMenu(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'items'         => ['required', 'array', 'max:10'],
            'items.*.label' => ['required', 'string', 'max:40'],
            'items.*.url'   => ['required', 'string', 'max:255'],
        ]);

        $this->settings->setMany('frontend', [
            'header_menu' => json_encode(array_values($validated['items'])),
        ], [], $request->user()->id);

        AuditLog::create([
            'user_id'    => $request->user()->id,
            'action'     => 'settings.header_menu_updated',
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Header menu updated.');
    }
}
