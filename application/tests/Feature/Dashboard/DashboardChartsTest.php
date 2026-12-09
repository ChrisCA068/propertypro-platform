<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Auth\Enums\AccountStatus;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

test('all role dashboards render with database-backed chart props', function () {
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

    $agent = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $agent->assignRole('agent');

    AgentProfile::create([
        'user_id'             => $agent->id,
        'agent_status'        => AgentStatus::APPROVED,
        'agency_name'         => 'Ikoyi Partners',
        'license_number'      => 'LIC-2026-999',
        'years_of_experience' => 4,
    ]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Dashboard')
            ->has('charts.platformMix.labels')
            ->has('charts.actionQueue.labels')
        );

    $this->actingAs($investor)
        ->get(route('dashboard'))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Investor/Dashboard')
            ->has('charts.allocation.labels')
            ->has('charts.yieldBreakdown.labels')
        );

    $this->actingAs($agent)
        ->get(route('dashboard'))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Agent/Dashboard')
            ->has('charts.genealogy.labels')
            ->has('charts.commissions.labels')
        );
});
