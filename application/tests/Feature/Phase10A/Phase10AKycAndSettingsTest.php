<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Settings\Models\PlatformSetting;
use App\Domains\Settings\Services\PlatformSettingsService;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('both admin and super admin can access kyc compliance desk while investors are forbidden', function () {
    $admin = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $admin->assignRole('admin');

    $superAdmin = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $superAdmin->assignRole('super_admin');

    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investor->assignRole('investor');

    $this->actingAs($investor)->get(route('admin.kyc.index'))->assertStatus(403);
    $this->actingAs($admin)->get(route('admin.kyc.index'))->assertStatus(200);
    $this->actingAs($superAdmin)->get(route('admin.kyc.index'))->assertStatus(200);
});

test('admin can update operational categories but is forbidden from super admin categories and cache invalidates', function () {
    $admin = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $admin->assignRole('admin');

    $superAdmin = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $superAdmin->assignRole('super_admin');

    // Admin can update operational category (e.g. withdrawal)
    $this->actingAs($admin)
        ->post(route('admin.settings.category', 'withdrawal'), [
            'settings' => ['min_withdrawal_ngn' => '10000'],
        ])
        ->assertRedirect();

    $service = app(PlatformSettingsService::class);
    expect($service->getValue('withdrawal', 'min_withdrawal_ngn'))->toBe('10000');

    // Cache invalidation check
    $this->actingAs($admin)
        ->post(route('admin.settings.category', 'withdrawal'), [
            'settings' => ['min_withdrawal_ngn' => '15000'],
        ])
        ->assertRedirect();

    expect($service->getValue('withdrawal', 'min_withdrawal_ngn'))->toBe('15000');

    // Admin is forbidden from super_admin-only categories
    $this->actingAs($admin)
        ->post(route('admin.settings.category', 'banking'), [
            'settings' => ['settlement_bank_name' => 'Test Bank'],
        ])
        ->assertStatus(403);

    // Super Admin can save encrypted banking secret & it is masked
    $this->actingAs($superAdmin)
        ->post(route('admin.settings.category', 'banking'), [
            'settings' => [
                'settlement_bank_name'      => 'Zenith Bank',
                'bank_verification_api_key' => 'zb_live_secret_998877',
            ],
        ])
        ->assertRedirect();

    $raw = PlatformSetting::where('key', 'bank_verification_api_key')->first()?->value;
    expect($raw)->not->toContain('zb_live_secret_998877');
    expect($service->getGroup('banking', maskSecrets: true)['bank_verification_api_key'])->toContain('••••');
});

test('admin can upload site logo and update header navigation menu', function () {
    \Illuminate\Support\Facades\Storage::fake('public');

    $admin = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $admin->assignRole('admin');

    $logo = \Illuminate\Http\UploadedFile::fake()->image('site-logo.png', 200, 60);
    $this->actingAs($admin)
        ->post(route('admin.settings.logo'), ['logo' => $logo])
        ->assertRedirect();

    $service = app(PlatformSettingsService::class);
    $logoPath = $service->getValue('branding', 'site_logo_path');
    expect($logoPath)->not->toBeNull();
    \Illuminate\Support\Facades\Storage::disk('public')->assertExists($logoPath);

    $this->actingAs($admin)
        ->post(route('admin.settings.header_menu'), [
            'items' => [
                ['label' => 'Properties', 'url' => '/properties'],
                ['label' => 'About Us', 'url' => '/about'],
            ],
        ])
        ->assertRedirect();

    $menu = json_decode((string) $service->getValue('frontend', 'header_menu'), true);
    expect($menu)->toHaveCount(2)
        ->and($menu[0]['label'])->toBe('Properties');
});
