<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/test-financial-transaction', function () {
        return response()->json(['status' => 'authorized']);
    })->middleware(['auth', 'account.active', 'financial.access']);
});

test('suspended or deactivated account is logged out and blocked from active routes', function () {
    $suspendedUser = User::factory()->create([
        'account_status' => AccountStatus::SUSPENDED,
    ]);

    $response = $this->actingAs($suspendedUser)->get(route('dashboard'));

    $response->assertRedirect(route('login'));
    $this->assertGuest();
});

test('user without verified email is redirected to verification notice on financial route', function () {
    $unverifiedUser = User::factory()->unverified()->create([
        'account_status' => AccountStatus::ACTIVE,
    ]);

    KycProfile::create([
        'user_id'    => $unverifiedUser->id,
        'kyc_status' => KycStatus::APPROVED,
    ]);

    $response = $this->actingAs($unverifiedUser)
        ->get('/test-financial-transaction');

    $response->assertRedirect(route('verification.notice'));
});

test('user with unapproved kyc is blocked from financial execution', function () {
    $user = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);

    KycProfile::create([
        'user_id'    => $user->id,
        'kyc_status' => KycStatus::PENDING_REVIEW,
    ]);

    // HTML / Inertia request redirects with warning flash
    $response = $this->actingAs($user)
        ->get('/test-financial-transaction');

    $response->assertRedirect(route('dashboard'));

    // JSON / API request returns 403 Forbidden with payload
    $apiResponse = $this->actingAs($user)
        ->getJson('/test-financial-transaction');

    $apiResponse->assertForbidden()
        ->assertJson([
            'message'    => 'KYC identity verification is required before executing financial transactions.',
            'kyc_status' => 'pending_review',
        ]);
});

test('user with approved kyc and verified email can execute financial transactions', function () {
    $user = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);

    KycProfile::create([
        'user_id'    => $user->id,
        'kyc_status' => KycStatus::APPROVED,
    ]);

    $response = $this->actingAs($user)
        ->getJson('/test-financial-transaction');

    $response->assertOk()
        ->assertJson(['status' => 'authorized']);
});

test('agent without approved agent status is redirected to agent onboarding', function () {
    $agentUser = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $agentUser->assignRole('agent');

    AgentProfile::create([
        'user_id'      => $agentUser->id,
        'agency_name'  => 'Apex Properties',
        'agent_status' => AgentStatus::PENDING_REVIEW,
    ]);

    $response = $this->actingAs($agentUser)->get(route('agent.dashboard'));

    $response->assertRedirect(route('agent.onboarding'));
});

test('approved agent can access agent portal', function () {
    $agentUser = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $agentUser->assignRole('agent');

    AgentProfile::create([
        'user_id'      => $agentUser->id,
        'agency_name'  => 'Apex Properties',
        'agent_status' => AgentStatus::APPROVED,
    ]);

    $response = $this->actingAs($agentUser)->get(route('agent.dashboard'));

    $response->assertOk();
});
