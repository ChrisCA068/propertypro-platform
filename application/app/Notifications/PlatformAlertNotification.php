<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class PlatformAlertNotification extends Notification
{
    public function __construct(
        public readonly string $title,
        public readonly string $message,
        public readonly string $category,
        public readonly ?string $actionUrl = null,
        public readonly ?string $dedupKey = null,
        public readonly ?string $entityType = null,
        public readonly int|string|null $entityId = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title'       => $this->title,
            'message'     => $this->message,
            'category'    => $this->category,
            'action_url'  => $this->actionUrl,
            'dedup_key'   => $this->dedupKey,
            'entity_type' => $this->entityType,
            'entity_id'   => $this->entityId,
        ];
    }
}
