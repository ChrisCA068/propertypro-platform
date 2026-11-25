<?php

use App\Domains\Auth\Actions\AssignRoleAction;
use App\Domains\Auth\Actions\DeactivateUserAction;
use App\Domains\Auth\Actions\DeleteUserAction;
use App\Domains\Auth\Actions\RemoveRoleAction;
use App\Domains\Auth\Actions\RestoreUserAction;
use App\Domains\Auth\Actions\SuspendUserAction;
use App\Domains\Auth\Actions\SyncRolesAction;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Auth\Exceptions\CannotAssignRoleToDeletedUserException;
use App\Domains\Auth\Exceptions\CannotDemoteLastSuperAdminException;
use App\Models\User;

test('ordinary user can be deleted, suspended and deactivated when only one super admin exists', function () {
    // Only one super admin exists in the system
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super_admin');

    $ordinaryUser = User::factory()->create();
    $ordinaryUser->assignRole('investor');

    // Suspension
    $suspendAction = app(SuspendUserAction::class);
    $suspended = $suspendAction->execute($ordinaryUser);
    expect($suspended->account_status)->toBe(AccountStatus::SUSPENDED);

    // Deactivation
    $deactivateAction = app(DeactivateUserAction::class);
    $deactivated = $deactivateAction->execute($ordinaryUser);
    expect($deactivated->account_status)->toBe(AccountStatus::DEACTIVATED)
        ->and($deactivated->deactivated_at)->not->toBeNull();

    // Soft deletion
    $deleteAction = app(DeleteUserAction::class);
    $deleted = $deleteAction->execute($ordinaryUser);
    expect($deleted)->toBeTrue();
    $this->assertSoftDeleted('users', ['id' => $ordinaryUser->id]);
});

test('demoting or removing role from the last active super admin throws exception', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super_admin');

    $removeRoleAction = app(RemoveRoleAction::class);

    expect(fn () => $removeRoleAction->execute($superAdmin, 'super_admin'))
        ->toThrow(CannotDemoteLastSuperAdminException::class);

    expect($superAdmin->fresh()->hasRole('super_admin'))->toBeTrue();
});

test('deleting the last active super admin throws exception', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super_admin');

    $deleteAction = app(DeleteUserAction::class);

    expect(fn () => $deleteAction->execute($superAdmin))
        ->toThrow(CannotDemoteLastSuperAdminException::class);

    $this->assertNotSoftDeleted('users', ['id' => $superAdmin->id]);
});

test('suspending or deactivating the last active super admin throws exception', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super_admin');

    $suspendAction = app(SuspendUserAction::class);
    expect(fn () => $suspendAction->execute($superAdmin))
        ->toThrow(CannotDemoteLastSuperAdminException::class);

    $deactivateAction = app(DeactivateUserAction::class);
    expect(fn () => $deactivateAction->execute($superAdmin))
        ->toThrow(CannotDemoteLastSuperAdminException::class);

    expect($superAdmin->fresh()->account_status)->toBe(AccountStatus::ACTIVE);
});

test('syncing roles without super_admin on the last active super admin throws exception', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super_admin');

    $syncRolesAction = app(SyncRolesAction::class);

    // Attempting to sync roles to only ['admin', 'investor']
    expect(fn () => $syncRolesAction->execute($superAdmin, ['admin', 'investor']))
        ->toThrow(CannotDemoteLastSuperAdminException::class);

    expect($superAdmin->fresh()->hasRole('super_admin'))->toBeTrue();
});

test('super admin operations succeed when another active super admin exists', function () {
    $superAdmin1 = User::factory()->create();
    $superAdmin1->assignRole('super_admin');

    $superAdmin2 = User::factory()->create();
    $superAdmin2->assignRole('super_admin');

    $removeRoleAction = app(RemoveRoleAction::class);
    $removeRoleAction->execute($superAdmin2, 'super_admin');

    expect($superAdmin2->fresh()->hasRole('super_admin'))->toBeFalse()
        ->and($superAdmin1->fresh()->hasRole('super_admin'))->toBeTrue();
});

test('suspended or soft-deleted super admins do not count toward active super admin count', function () {
    $activeSuperAdmin = User::factory()->create(['account_status' => AccountStatus::ACTIVE]);
    $activeSuperAdmin->assignRole('super_admin');

    $suspendedSuperAdmin = User::factory()->create(['account_status' => AccountStatus::SUSPENDED]);
    $suspendedSuperAdmin->assignRole('super_admin');

    $deletedSuperAdmin = User::factory()->create(['account_status' => AccountStatus::ACTIVE]);
    $deletedSuperAdmin->assignRole('super_admin');
    $deletedSuperAdmin->delete();

    // Active super admin count is 1. Demoting the only active super admin must fail.
    $removeRoleAction = app(RemoveRoleAction::class);
    expect(fn () => $removeRoleAction->execute($activeSuperAdmin, 'super_admin'))
        ->toThrow(CannotDemoteLastSuperAdminException::class);
});

test('assigning or syncing roles to soft-deleted user throws exception', function () {
    $user = User::factory()->create();
    $user->delete();

    $assignRoleAction = app(AssignRoleAction::class);
    expect(fn () => $assignRoleAction->execute($user, 'admin'))
        ->toThrow(CannotAssignRoleToDeletedUserException::class);

    $syncRolesAction = app(SyncRolesAction::class);
    expect(fn () => $syncRolesAction->execute($user, ['investor']))
        ->toThrow(CannotAssignRoleToDeletedUserException::class);
});

test('restoring soft-deleted user preserves previous account status without automatic reactivation', function () {
    $user = User::factory()->create([
        'account_status' => AccountStatus::SUSPENDED,
    ]);
    $user->delete();

    $restoreAction = app(RestoreUserAction::class);
    $restoredUser = $restoreAction->execute($user);

    expect($restoredUser->trashed())->toBeFalse()
        ->and($restoredUser->fresh()->account_status)->toBe(AccountStatus::SUSPENDED);
});

test('stale in-memory model reloads fresh database state under lock', function () {
    $user = User::factory()->create(['account_status' => AccountStatus::ACTIVE]);
    $user->assignRole('super_admin');

    // Create a stale clone where roles are cleared in-memory
    $staleUserInstance = User::find($user->id);
    $staleUserInstance->unsetRelation('roles');

    $deleteAction = app(DeleteUserAction::class);

    // Protection service must reload from DB under lock and catch that it is the last super admin
    expect(fn () => $deleteAction->execute($staleUserInstance))
        ->toThrow(CannotDemoteLastSuperAdminException::class);
});
