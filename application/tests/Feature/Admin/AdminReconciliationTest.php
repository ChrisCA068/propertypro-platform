<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('admin can view payment reconciliation monitor while non-admins are forbidden', function () {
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

    $this->actingAs($investor)->get(route('admin.reconciliation.index'))->assertStatus(403);

    $this->actingAs($admin)
        ->get(route('admin.reconciliation.index'))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Reconciliation/Index')
            ->has('summary')
            ->has('payments')
        );
});
