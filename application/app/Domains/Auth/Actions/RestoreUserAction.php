<?php

namespace App\Domains\Auth\Actions;

use App\Domains\Auth\Services\SuperAdminProtectionService;
use App\Models\User;

class RestoreUserAction
{
    public function __construct(
        protected SuperAdminProtectionService $protectionService
    ) {}

    /**
     * Restores a soft-deleted user.
     * Preserves existing account_status without automatically reactivating.
     *
     * @param int|User $target
     * @return User
     */
    public function execute(int|User $target): User
    {
        return $this->protectionService->executeProtected(
            $target,
            'restore',
            [],
            function (User $freshUser) {
                $freshUser->restore();
                return $freshUser;
            }
        );
    }
}
