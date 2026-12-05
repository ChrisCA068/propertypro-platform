<?php

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('admin can view and filter audit logs while non-admins are forbidden', function () {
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

    AuditLog::create([
        'user_id'        => $admin->id,
        'action'         => 'investment.allotted',
        'auditable_type' => 'Investment',
        'auditable_id'   => 101,
        'ip_address'     => '127.0.0.1',
    ]);

    $this->actingAs($investor)->get(route('admin.audit.index'))->assertStatus(403);

    $this->actingAs($admin)
        ->get(route('admin.audit.index', ['search' => 'allotted']))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Audit/Index')
            ->has('logs.data', 1)
            ->where('logs.data.0.action', 'investment.allotted')
        );
});
