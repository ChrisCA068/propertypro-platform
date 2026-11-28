<?php

namespace App\Notifications;

use App\Domains\Property\Models\Property;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PropertyAvailabilityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Property $property,
        public readonly string $reason
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Availability Alert: {$this->property->title} — PropertyPro")
            ->greeting("Hello {$notifiable->name},")
            ->line("Good news regarding a property in your PropertyPro favourites list:")
            ->line("**{$this->property->title}** ({$this->property->location_city}, {$this->property->location_state}) — {$this->reason}")
            ->action('View Property Details', route('properties.show', $this->property->slug))
            ->line('You received this alert because availability notifications are enabled on your saved property.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'property_id'   => $this->property->id,
            'property_uuid' => $this->property->uuid,
            'property_slug' => $this->property->slug,
            'title'         => $this->property->title,
            'reason'        => $this->reason,
            'url'           => route('properties.show', $this->property->slug),
        ];
    }
}
