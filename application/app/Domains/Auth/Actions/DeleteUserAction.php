<?php

namespace App\Domains\Auth\Actions;

use App\Domains\Auth\Services\SuperAdminProtectionService;
use App\Models\User;

class DeleteUserAction
{
    public function __construct(
        protected SuperAdminProtectionService $protectionService
    ) {}

    /**
     * Soft-deletes a user within the protected transaction boundary.
     *
     * @param int|User $target
     * @return bool
     */
    public function execute(int|User $target): bool
    {
        return $this->protectionService->executeProtected(
            $target,
            'delete',
            [],
            function (User $freshUser) {
                return (bool) $freshUser->delete();
            }
        );
    }
}
