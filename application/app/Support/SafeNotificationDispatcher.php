<?php

namespace App\Support;

use App\Domains\Auth\Enums\AccountStatus;
use App\Models\User;
use App\Notifications\PlatformAlertNotification;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Dispatches database-only operational alerts after transaction commit.
 * Failures are isolated so they never abort completed business operations.
 * Uses a best-effort sequential dedup_key check (no schema-level unique constraint).
 */
class SafeNotificationDispatcher
{
    public function sendUnique(User $recipient, PlatformAlertNotification $notification): void
    {
        $recipientId = $recipient->id;

        DB::afterCommit(function () use ($recipientId, $notification): void {
            try {
                $freshRecipient = User::find($recipientId);
                if ($freshRecipient === null) {
                    return;
                }

                if ($notification->dedupKey !== null) {
                    $alreadyExists = $freshRecipient->notifications()
                        ->where('type', PlatformAlertNotification::class)
                        ->where('data->dedup_key', $notification->dedupKey)
                        ->exists();

                    if ($alreadyExists) {
                        return;
                    }
                }

                $freshRecipient->notify($notification);
            } catch (Throwable) {
                // Notification failures must never break already-committed business operations.
            }
        });
    }

    public function sendToPermissionAdmins(string $permission, PlatformAlertNotification $notification): void
    {
        DB::afterCommit(function () use ($permission, $notification): void {
            try {
                $admins = User::permission($permission)
                    ->where('account_status', AccountStatus::ACTIVE)
                    ->get();

                foreach ($admins as $admin) {
                    $dedupKey = $notification->dedupKey !== null
                        ? "{$notification->dedupKey}:user:{$admin->id}"
                        : null;

                    if ($dedupKey !== null) {
                        $alreadyExists = $admin->notifications()
                            ->where('type', PlatformAlertNotification::class)
                            ->where('data->dedup_key', $dedupKey)
                            ->exists();

                        if ($alreadyExists) {
                            continue;
                        }
                    }

                    $admin->notify(new PlatformAlertNotification(
                        title: $notification->title,
                        message: $notification->message,
                        category: $notification->category,
                        actionUrl: $notification->actionUrl,
                        dedupKey: $dedupKey,
                        entityType: $notification->entityType,
                        entityId: $notification->entityId,
                    ));
                }
            } catch (Throwable) {
                // Notification failures must never break already-committed business operations.
            }
        });
    }
}
