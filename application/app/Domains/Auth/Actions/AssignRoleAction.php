<?php

namespace App\Domains\Auth\Actions;

use App\Domains\Auth\Exceptions\CannotAssignRoleToDeletedUserException;
use App\Domains\Auth\Services\SuperAdminProtectionService;
use App\Domains\Auth\Support\RoleNormalizer;
use App\Models\User;

class AssignRoleAction
{
    public function __construct(
        protected SuperAdminProtectionService $protectionService
    ) {}

    /**
     * Assigns a role to a user within the protected transaction boundary.
     *
     * @param int|User $target
     * @param string $role
     * @return User
     * @throws CannotAssignRoleToDeletedUserException
     */
    public function execute(int|User $target, string $role): User
    {
        $normalizedRole = RoleNormalizer::normalize([$role])[0];

        return $this->protectionService->executeProtected(
            $target,
            $normalizedRole === 'super_admin' ? 'grant' : 'assign',
            ['role' => $normalizedRole],
            function (User $freshUser) use ($normalizedRole) {
                // Safeguard: Reject role assignment to soft-deleted accounts
                if ($freshUser->trashed()) {
                    throw new CannotAssignRoleToDeletedUserException(
                        "Cannot assign role [{$normalizedRole}] to soft-deleted user #{$freshUser->id}. Account must be restored first."
                    );
                }

                $freshUser->assignRole($normalizedRole);
                return $freshUser;
            }
        );
    }
}
