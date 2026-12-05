<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('investor can view alert center and mark all notifications as read', function () {
    $investor = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investor->assignRole('investor');

    KycProfile::create([
        'user_id'    => $investor->id,
        'kyc_status' => KycStatus::APPROVED,
    ]);

    DB::table('notifications')->insert([
        'id'              => (string) Str::uuid(),
        'type'            => 'App\\Notifications\\InstalmentReminderNotification',
        'notifiable_type' => User::class,
        'notifiable_id'   => $investor->id,
        'data'            => json_encode(['title' => 'Instalment Due Soon']),
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);

    $this->actingAs($investor)
        ->get(route('investor.alerts.index'))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Investor/Alerts')
            ->where('unreadCount', 1)
            ->has('notifications', 1)
        );

    $this->actingAs($investor)
        ->post(route('investor.alerts.read_all'))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($investor->fresh()->unreadNotifications()->count())->toBe(0);
});
