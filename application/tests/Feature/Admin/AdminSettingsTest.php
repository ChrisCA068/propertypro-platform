<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Settings\Models\LegalDocument;
use App\Domains\Settings\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('role boundaries encryption masking smtp test email and legal publishing work on admin settings', function () {
    Mail::fake();

    $superAdmin = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $superAdmin->assignRole('super_admin');

    $admin = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $admin->assignRole('admin');

    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investor->assignRole('investor');

    // Investor is forbidden
    $this->actingAs($investor)->get(route('admin.settings.index'))->assertStatus(403);

    // Admin can view settings, update general & legal, but is forbidden from payment & SMTP
    $this->actingAs($admin)->get(route('admin.settings.index'))->assertStatus(200);
    $this->actingAs($admin)->post(route('admin.settings.general'), [
        'site_name'     => 'PropertyPro NG',
        'contact_email' => 'hello@propertypro.test',
        'timezone'      => 'Africa/Lagos',
    ])->assertRedirect();

    $this->actingAs($admin)->post(route('admin.settings.legal'), [
        'slug'         => 'terms',
        'title'        => 'Terms of Service',
        'content'      => 'Updated terms content.',
        'is_published' => true,
    ])->assertRedirect();

    expect(LegalDocument::where('slug', 'terms')->first()?->version)->toBe(1);

    $this->actingAs($admin)->post(route('admin.settings.payment'), [
        'paystack_mode'    => 'test',
        'flutterwave_mode' => 'test',
    ])->assertStatus(403);

    $this->actingAs($admin)->post(route('admin.settings.smtp.test'), [
        'recipient' => 'test@example.com',
    ])->assertStatus(403);

    // Super Admin can save encrypted payment secret & never see plaintext in Inertia props
    $this->actingAs($superAdmin)->post(route('admin.settings.payment'), [
        'paystack_mode'       => 'live',
        'paystack_public_key' => 'pk_live_123456',
        'paystack_secret_key' => 'sk_live_supersecret9999',
        'paystack_enabled'    => true,
        'flutterwave_mode'    => 'test',
    ])->assertRedirect();

    $rawDbValue = PlatformSetting::where('key', 'paystack_secret_key')->first()?->value;
    expect($rawDbValue)->not->toContain('sk_live_supersecret9999');

    $this->actingAs($superAdmin)
        ->get(route('admin.settings.index'))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Settings/Index')
            ->where('payment.paystack_secret_key', fn ($v) => str_contains($v, '••••') && ! str_contains($v, 'supersecret'))
        );

    // Super Admin can send test email
    $this->actingAs($superAdmin)->post(route('admin.settings.smtp.test'), [
        'recipient' => 'verify@example.com',
    ])->assertRedirect()->assertSessionHas('success');
});
