<?php

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Auth\Actions\RegisterUserAction;
use App\Domains\Auth\DTOs\RegisterUserDTO;
use App\Domains\KYC\Enums\KycStatus;
use App\Models\User;

test('shared registration generates uuid referral code and assigns role for investor', function () {
    $action = app(RegisterUserAction::class);

    $dto = new RegisterUserDTO(
        firstName: 'Elena',
        lastName: 'Rostova',
        email: 'elena.rostova@example.com',
        password: 'Password123!',
        phone: '+15551234567',
        role: 'investor',
    );

    $user = $action->execute($dto);

    expect($user->uuid)->not->toBeNull()
        ->and($user->referral_code)->toHaveLength(8)
        ->and($user->hasRole('investor'))->toBeTrue()
        ->and($user->agentProfile)->toBeNull()
        ->and($user->kycProfile)->not->toBeNull()
        ->and($user->kycProfile->kyc_status)->toBe(KycStatus::UNSUBMITTED);
});

test('shared registration generates agent profile with pending review status for agent', function () {
    $action = app(RegisterUserAction::class);

    $dto = new RegisterUserDTO(
        firstName: 'Marcus',
        lastName: 'Vance',
        email: 'marcus.vance@example.com',
        password: 'Password123!',
        phone: '+15559876543',
        role: 'agent',
        agentDetails: [
            'agency_name' => 'Vance Capital Real Estate',
            'city'        => 'Austin',
        ],
    );

    $user = $action->execute($dto);

    expect($user->hasRole('agent'))->toBeTrue()
        ->and($user->agentProfile)->not->toBeNull()
        ->and($user->agentProfile->agent_status)->toBe(AgentStatus::PENDING_REVIEW)
        ->and($user->agentProfile->agency_name)->toBe('Vance Capital Real Estate')
        ->and($user->agentProfile->city)->toBe('Austin');
});

test('both investor and agent registrations share identical genealogy integrity under sponsor', function () {
    $sponsor = User::factory()->create();
    $action = app(RegisterUserAction::class);

    // Investor under sponsor
    $investorDto = new RegisterUserDTO(
        firstName: 'Inv',
        lastName: 'One',
        email: 'inv.one@example.com',
        password: 'Password123!',
        role: 'investor',
        sponsorCode: $sponsor->referral_code,
    );
    $investor = $action->execute($investorDto);

    // Agent under sponsor
    $agentDto = new RegisterUserDTO(
        firstName: 'Agt',
        lastName: 'Two',
        email: 'agt.two@example.com',
        password: 'Password123!',
        role: 'agent',
        sponsorCode: $sponsor->referral_code,
    );
    $agent = $action->execute($agentDto);

    expect($investor->referred_by_id)->toBe($sponsor->id)
        ->and($agent->referred_by_id)->toBe($sponsor->id)
        ->and($investor->ancestorRelationships()->where('depth', 1)->first()->ancestor_id)->toBe($sponsor->id)
        ->and($agent->ancestorRelationships()->where('depth', 1)->first()->ancestor_id)->toBe($sponsor->id);
});
