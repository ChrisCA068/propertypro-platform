<?php

use App\Domains\Auth\Actions\RegisterUserAction;
use App\Domains\Auth\DTOs\RegisterUserDTO;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Referral\Exceptions\CircularReferralException;
use App\Domains\Referral\Exceptions\ImmutableSponsorException;
use App\Domains\Referral\Exceptions\SelfReferralException;
use App\Domains\Referral\Models\ReferralRelationship;
use App\Domains\Referral\Services\ReferralService;
use App\Models\User;

test('self referral is rejected by referral service', function () {
    $user = User::factory()->create();
    $service = app(ReferralService::class);

    expect(fn () => $service->buildClosureTree($user, $user))
        ->toThrow(SelfReferralException::class);
});

test('sponsor assignment is strictly immutable after registration', function () {
    $sponsor1 = User::factory()->create();
    $sponsor2 = User::factory()->create();

    $user = User::factory()->create([
        'referred_by_id' => $sponsor1->id,
    ]);

    expect($user->referred_by_id)->toBe($sponsor1->id);

    // Attempting to change sponsor post-registration throws exception
    expect(fn () => $user->update(['referred_by_id' => $sponsor2->id]))
        ->toThrow(ImmutableSponsorException::class);
});

test('circular referrals are strictly prevented', function () {
    $service = app(ReferralService::class);

    $userA = User::factory()->create();
    $userB = User::factory()->create();

    // A refers B
    $service->buildClosureTree($userA, $userB);

    // Now B attempts to refer A (Circular: A -> B -> A)
    expect(fn () => $service->buildClosureTree($userB, $userA))
        ->toThrow(CircularReferralException::class);
});

test('three generation referral closure tree is created accurately', function () {
    $action = app(RegisterUserAction::class);

    // Generation 1: Root Agent
    $userA = User::factory()->create();

    // Generation 2: B registers under A
    $userB = $action->execute(new RegisterUserDTO('B_First', 'B_Last', 'b@example.com', 'Pass123!', sponsorCode: $userA->referral_code));

    // Generation 3: C registers under B
    $userC = $action->execute(new RegisterUserDTO('C_First', 'C_Last', 'c@example.com', 'Pass123!', sponsorCode: $userB->referral_code));

    // Generation 4: D registers under C
    $userD = $action->execute(new RegisterUserDTO('D_First', 'D_Last', 'd@example.com', 'Pass123!', sponsorCode: $userC->referral_code));

    // Assert C's ancestry: C has B at depth 1, A at depth 2
    expect(ReferralRelationship::where('descendant_id', $userC->id)->where('depth', 1)->first()->ancestor_id)->toBe($userB->id)
        ->and(ReferralRelationship::where('descendant_id', $userC->id)->where('depth', 2)->first()->ancestor_id)->toBe($userA->id);

    // Assert D's ancestry: D has C at depth 1, B at depth 2, A at depth 3
    expect(ReferralRelationship::where('descendant_id', $userD->id)->where('depth', 1)->first()->ancestor_id)->toBe($userC->id)
        ->and(ReferralRelationship::where('descendant_id', $userD->id)->where('depth', 2)->first()->ancestor_id)->toBe($userB->id)
        ->and(ReferralRelationship::where('descendant_id', $userD->id)->where('depth', 3)->first()->ancestor_id)->toBe($userA->id);
});

test('relationships beyond depth 3 are not created', function () {
    $action = app(RegisterUserAction::class);

    $userA = User::factory()->create();
    $userB = $action->execute(new RegisterUserDTO('B', 'U', 'b.depth@example.com', 'Pass123!', sponsorCode: $userA->referral_code));
    $userC = $action->execute(new RegisterUserDTO('C', 'U', 'c.depth@example.com', 'Pass123!', sponsorCode: $userB->referral_code));
    $userD = $action->execute(new RegisterUserDTO('D', 'U', 'd.depth@example.com', 'Pass123!', sponsorCode: $userC->referral_code));
    $userE = $action->execute(new RegisterUserDTO('E', 'U', 'e.depth@example.com', 'Pass123!', sponsorCode: $userD->referral_code));

    // E has D at depth 1, C at depth 2, B at depth 3. E should NOT have A (depth 4)
    $eAncestors = ReferralRelationship::where('descendant_id', $userE->id)->pluck('ancestor_id')->all();

    expect($eAncestors)->toContain($userD->id)
        ->and($eAncestors)->toContain($userC->id)
        ->and($eAncestors)->toContain($userB->id)
        ->and($eAncestors)->not->toContain($userA->id)
        ->and(ReferralRelationship::where('descendant_id', $userE->id)->max('depth'))->toBe(3);
});

test('soft deletion and deactivation preserves the referral closure tree', function () {
    $action = app(RegisterUserAction::class);

    $userA = User::factory()->create();
    $userB = $action->execute(new RegisterUserDTO('B_Del', 'User', 'b.del@example.com', 'Pass123!', sponsorCode: $userA->referral_code));

    // Deactivate User A
    $userA->update(['account_status' => AccountStatus::DEACTIVATED]);
    // Soft delete User A
    $userA->delete();

    // Verify User A is soft-deleted
    expect($userA->fresh()->trashed())->toBeTrue();

    // Verify referral tree edge (A -> B, depth 1) remains 100% intact for future financial audits
    $edge = ReferralRelationship::where('ancestor_id', $userA->id)->where('descendant_id', $userB->id)->first();
    expect($edge)->not->toBeNull()
        ->and($edge->depth)->toBe(1);
});
