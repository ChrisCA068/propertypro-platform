<?php

namespace App\Domains\Auth\Actions;

use App\Domains\Auth\Services\SuperAdminProtectionService;
use App\Domains\Auth\Support\RoleNormalizer;
use App\Models\User;

class RemoveRoleAction
{
    public function __construct(
        protected SuperAdminProtectionService $protectionService
    ) {}

    /**
     * Removes a role from a user within the protected transaction boundary.
     *
     * @param int|User $target
     * @param string $role
     * @return User
     */
    public function execute(int|User $target, string $role): User
    {
        $normalizedRole = RoleNormalizer::normalize([$role])[0];

        return $this->protectionService->executeProtected(
            $target,
            $normalizedRole === 'super_admin' ? 'demote' : 'remove',
            ['role' => $normalizedRole],
            function (User $freshUser) use ($normalizedRole) {
                $freshUser->removeRole($normalizedRole);
                return $freshUser;
            }
        );
    }
}
