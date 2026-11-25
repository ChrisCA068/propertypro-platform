<?php

namespace App\Domains\Auth\Services;

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Auth\Exceptions\CannotDemoteLastSuperAdminException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class SuperAdminProtectionService
{
    /**
     * Executes a user lifecycle or role mutation within a guaranteed atomic boundary.
     *
     * @param int|User $target
     * @param string $operation 'grant'|'demote'|'remove'|'sync'|'suspend'|'deactivate'|'delete'|'restore'
     * @param array<string, mixed> $context Additional payload, e.g., target roles for 'sync'
     * @param callable(User $freshUser): mixed $mutationCallback The actual mutation executed inside the lock
     * @return mixed
     * @throws CannotDemoteLastSuperAdminException
     */
    public function executeProtected(int|User $target, string $operation, array $context, callable $mutationCallback): mixed
    {
        $userId = $target instanceof User ? $target->id : $target;

        return DB::transaction(function () use ($userId, $operation, $context, $mutationCallback) {
            // STEP 1: Lock the target user row FIRST
            $freshUser = User::withTrashed()
                ->where('id', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            $isSuperAdmin = $freshUser->hasRole('super_admin');

            // Determine if the operation is destructive to super_admin status
            $isDestructiveToSuperAdmin = false;

            if ($isSuperAdmin) {
                if (in_array($operation, ['demote', 'remove', 'suspend', 'deactivate', 'delete'], true)) {
                    $isDestructiveToSuperAdmin = true;
                } elseif ($operation === 'sync') {
                    $targetRoles = $context['roles'] ?? [];
                    // If target roles does not include 'super_admin', sync is a destructive demotion
                    if (! in_array('super_admin', $targetRoles, true)) {
                        $isDestructiveToSuperAdmin = true;
                    }
                }
            }

            // STEP 2: Only acquire the global super_admin role lock if super-admin status is involved
            // Ordinary users operating without super_admin bypass this lock completely (zero contention)
            if ($isDestructiveToSuperAdmin || $operation === 'grant') {
                Role::where('name', 'super_admin')->lockForUpdate()->firstOrFail();
            }

            // STEP 3: Enforce last-active-super-admin guard if operation is destructive
            if ($isDestructiveToSuperAdmin) {
                $isTargetCurrentlyActive = ($freshUser->account_status === AccountStatus::ACTIVE) && ! $freshUser->trashed();

                if ($isTargetCurrentlyActive) {
                    $activeCount = User::role('super_admin')
                        ->whereNull('deleted_at')
                        ->where('account_status', AccountStatus::ACTIVE->value)
                        ->where('id', '!=', $freshUser->id)
                        ->count();

                    if ($activeCount < 1) {
                        throw new CannotDemoteLastSuperAdminException(
                            "Cannot {$operation} user: The platform must retain at least one active, non-deleted Super Administrator."
                        );
                    }
                }
            }

            // STEP 4: Execute the actual database mutation INSIDE the lock boundary
            return $mutationCallback($freshUser);
        });
    }
}
