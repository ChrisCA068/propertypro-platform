<?php

namespace App\Domains\Auth\Actions;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Auth\Exceptions\InvalidAccountStateException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReactivateUserAction
{
    /**
     * Reactivates a suspended or deactivated account.
     * Requires an explicit administrative actor and creates an audit trail.
     *
     * @param int|User $target
     * @param User $adminActor
     * @return User
     * @throws InvalidAccountStateException
     */
    public function execute(int|User $target, User $adminActor): User
    {
        $userId = $target instanceof User ? $target->id : $target;

        return DB::transaction(function () use ($userId, $adminActor) {
            $user = User::where('id', $userId)->lockForUpdate()->firstOrFail();

            if ($user->trashed()) {
                throw new InvalidAccountStateException(
                    "Cannot reactivate a soft-deleted account #{$userId}. The record must be restored first."
                );
            }

            $oldStatus = $user->account_status;

            $user->update([
                'account_status' => AccountStatus::ACTIVE,
                'deactivated_at' => null,
            ]);

            AuditLog::create([
                'actor_id'    => $adminActor->id,
                'action'      => 'account_reactivated',
                'entity_type' => User::class,
                'entity_id'   => $user->id,
                'old_values'  => ['account_status' => $oldStatus->value],
                'new_values'  => ['account_status' => AccountStatus::ACTIVE->value],
                'ip_address'  => request()->ip(),
                'user_agent'  => request()->userAgent(),
            ]);

            return $user;
        });
    }
}
