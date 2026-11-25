<?php

namespace App\Domains\Auth\Actions;

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Auth\Services\SuperAdminProtectionService;
use App\Models\User;

class SuspendUserAction
{
    public function __construct(
        protected SuperAdminProtectionService $protectionService
    ) {}

    /**
     * Suspends a user's account within the protected transaction boundary.
     *
     * @param int|User $target
     * @return User
     */
    public function execute(int|User $target): User
    {
        return $this->protectionService->executeProtected(
            $target,
            'suspend',
            [],
            function (User $freshUser) {
                $freshUser->update(['account_status' => AccountStatus::SUSPENDED]);
                return $freshUser;
            }
        );
    }
}
