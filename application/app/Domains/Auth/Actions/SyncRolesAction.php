<?php

namespace App\Domains\Auth\Actions;

use App\Domains\Auth\Exceptions\CannotAssignRoleToDeletedUserException;
use App\Domains\Auth\Services\SuperAdminProtectionService;
use App\Domains\Auth\Support\RoleNormalizer;
use App\Models\User;

class SyncRolesAction
{
    public function __construct(
        protected SuperAdminProtectionService $protectionService
    ) {}

    /**
     * Synchronizes a user's roles within the protected transaction boundary.
     *
     * @param int|User $target
     * @param array<int|string|\Spatie\Permission\Models\Role> $roles
     * @return User
     * @throws CannotAssignRoleToDeletedUserException
     */
    public function execute(int|User $target, array $roles): User
    {
        $normalizedRoles = RoleNormalizer::normalize($roles);

        return $this->protectionService->executeProtected(
            $target,
            'sync',
            ['roles' => $normalizedRoles],
            function (User $freshUser) use ($normalizedRoles) {
                // Safeguard: Reject role sync on soft-deleted accounts
                if ($freshUser->trashed()) {
                    throw new CannotAssignRoleToDeletedUserException(
                        "Cannot synchronize roles on soft-deleted user #{$freshUser->id}."
                    );
                }

                $freshUser->syncRoles($normalizedRoles);
                return $freshUser;
            }
        );
    }
}
