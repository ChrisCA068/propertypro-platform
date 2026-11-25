<?php

use App\Domains\Agent\Actions\ReviewAgentAction;
use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Events\AgentReviewedEvent;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Auth\Actions\RegisterUserAction;
use App\Domains\Auth\DTOs\RegisterUserDTO;
use App\Domains\Auth\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Support\Facades\Event;

test('agent registration creates agent profile with pending review status', function () {
    $action = app(RegisterUserAction::class);

    $user = $action->execute(new RegisterUserDTO(
        firstName: 'Sarah',
        lastName: 'Agent',
        email: 'sarah.agent@example.com',
        password: 'Password123!',
        phone: '+15553334444',
        role: 'agent',
        agentDetails: [
            'agency_name' => 'Sarah Realty',
        ],
    ));

    expect($user->agentProfile)->not->toBeNull()
        ->and($user->agentProfile->agent_status)->toBe(AgentStatus::PENDING_REVIEW)
        ->and($user->agentProfile->agency_name)->toBe('Sarah Realty');
});

test('admin approval transitions agent status and ensures account status is active', function () {
    Event::fake([AgentReviewedEvent::class]);

    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $agentUser = User::factory()->create(['account_status' => AccountStatus::ACTIVE]);
    $agentProfile = AgentProfile::create([
        'user_id'      => $agentUser->id,
        'agency_name'  => 'Apex Realty',
        'agent_status' => AgentStatus::PENDING_REVIEW,
    ]);

    $reviewAction = app(ReviewAgentAction::class);
    $updatedProfile = $reviewAction->execute($agentProfile, AgentStatus::APPROVED, $admin);

    expect($updatedProfile->agent_status)->toBe(AgentStatus::APPROVED)
        ->and($updatedProfile->reviewed_by_id)->toBe($admin->id)
        ->and($updatedProfile->reviewed_at)->not->toBeNull()
        ->and($agentUser->fresh()->account_status)->toBe(AccountStatus::ACTIVE)
        ->and($agentUser->fresh()->hasRole('agent'))->toBeTrue();

    Event::assertDispatched(AgentReviewedEvent::class);
});

test('admin correction request records feedback and allows agent resubmission', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $agentUser = User::factory()->create();
    $agentUser->assignRole('agent');
    $agentProfile = AgentProfile::create([
        'user_id'      => $agentUser->id,
        'agency_name'  => 'Incomplete Agency',
        'agent_status' => AgentStatus::PENDING_REVIEW,
    ]);

    $reviewAction = app(ReviewAgentAction::class);

    // Admin requests correction
    $reviewAction->execute(
        $agentProfile,
        AgentStatus::CORRECTION_REQUIRED,
        $admin,
        'Please upload an active brokerage license number.'
    );

    expect($agentProfile->fresh()->agent_status)->toBe(AgentStatus::CORRECTION_REQUIRED)
        ->and($agentProfile->fresh()->admin_feedback)->toBe('Please upload an active brokerage license number.');

    // Agent resubmits corrected info
    $this->actingAs($agentUser)->post(route('agent.onboarding.resubmit'), [
        'agency_name'      => 'Incomplete Agency',
        'license_number'   => 'LIC-998877',
        'business_address' => '100 Main St, Ste 4',
        'city'             => 'Denver',
        'state'            => 'CO',
        'country'          => 'USA',
    ])->assertRedirect(route('agent.onboarding'));

    expect($agentProfile->fresh()->agent_status)->toBe(AgentStatus::PENDING_REVIEW)
        ->and($agentProfile->fresh()->license_number)->toBe('LIC-998877');
});

test('concurrent approval on already approved profile is idempotent', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $agentUser = User::factory()->create();
    $agentUser->assignRole('agent');
    $agentProfile = AgentProfile::create([
        'user_id'      => $agentUser->id,
        'agency_name'  => 'Idempotent Agency',
        'agent_status' => AgentStatus::APPROVED, // already approved
    ]);

    $reviewAction = app(ReviewAgentAction::class);

    // Calling again returns cleanly without error
    $result = $reviewAction->execute($agentProfile, AgentStatus::APPROVED, $admin);

    expect($result->agent_status)->toBe(AgentStatus::APPROVED);
});
