<?php

namespace App\Domains\Auth\Actions;

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Auth\Services\SuperAdminProtectionService;
use App\Models\User;

class DeactivateUserAction
{
    public function __construct(
        protected SuperAdminProtectionService $protectionService
    ) {}

    /**
     * Deactivates a user's account within the protected transaction boundary.
     *
     * @param int|User $target
     * @return User
     */
    public function execute(int|User $target): User
    {
        return $this->protectionService->executeProtected(
            $target,
            'deactivate',
            [],
            function (User $freshUser) {
                $freshUser->update([
                    'account_status' => AccountStatus::DEACTIVATED,
                    'deactivated_at' => now(),
                ]);
                return $freshUser;
            }
        );
    }
}
