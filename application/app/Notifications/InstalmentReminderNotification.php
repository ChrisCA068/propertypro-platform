<?php

namespace App\Notifications;

use App\Domains\Investment\Models\Instalment;
use Illuminate\Notifications\Messages\MailMessage;

class InstalmentReminderNotification extends PlatformAlertNotification
{
    public function __construct(
        public readonly Instalment $instalment,
        public readonly string $reminderType, // 'upcoming' | 'overdue'
        string $dedupKey,
    ) {
        $propertyTitle = $this->instalment->investment?->property?->title ?? 'your property investment';
        $amount = number_format($this->instalment->remainingBalance(), 2);
        $dueDate = $this->instalment->due_date?->format('d M Y') ?? 'soon';
        $isOverdue = $this->reminderType === 'overdue';

        parent::__construct(
            title: $isOverdue ? 'Overdue Instalment Reminder' : 'Upcoming Instalment Due',
            message: $isOverdue
                ? "Instalment #{$this->instalment->instalment_number} for {$propertyTitle} (₦{$amount}) was due on {$dueDate}."
                : "Instalment #{$this->instalment->instalment_number} for {$propertyTitle} (₦{$amount}) is due on {$dueDate}.",
            category: 'investment',
            actionUrl: route('investor.instalments.show', $this->instalment->uuid),
            dedupKey: $dedupKey,
            entityType: Instalment::class,
            entityId: $this->instalment->id,
        );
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
        $propertyTitle = $this->instalment->investment?->property?->title ?? 'your property investment';
        $amount = number_format($this->instalment->remainingBalance(), 2);
        $dueDate = $this->instalment->due_date?->format('d M Y') ?? 'soon';
        $isOverdue = $this->reminderType === 'overdue';

        $subject = $isOverdue
            ? "Overdue Instalment Payment Reminder — {$propertyTitle}"
            : "Upcoming Instalment Payment Due — {$propertyTitle}";

        $intro = $isOverdue
            ? "Instalment #{$this->instalment->instalment_number} for {$propertyTitle} (₦{$amount}) was due on {$dueDate} and is now overdue."
            : "Instalment #{$this->instalment->instalment_number} for {$propertyTitle} (₦{$amount}) is due on {$dueDate}.";

        return (new MailMessage)
            ->subject($subject)
            ->greeting("Hello {$notifiable->name},")
            ->line($intro)
            ->line('Please complete settlement via Paystack or submit your bank transfer proof to keep your investment schedule in good standing.')
            ->action('Pay Instalment Now', route('investor.instalments.show', $this->instalment->uuid))
            ->line('Thank you for investing with PropertyPro.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $propertyTitle = $this->instalment->investment?->property?->title ?? 'your property investment';
        $amount = number_format($this->instalment->remainingBalance(), 2);
        $dueDate = $this->instalment->due_date?->format('d M Y') ?? 'soon';
        $isOverdue = $this->reminderType === 'overdue';

        return [
            'title'       => $isOverdue ? 'Overdue Instalment Reminder' : 'Upcoming Instalment Due',
            'message'     => $isOverdue
                ? "Instalment #{$this->instalment->instalment_number} for {$propertyTitle} (₦{$amount}) was due on {$dueDate}."
                : "Instalment #{$this->instalment->instalment_number} for {$propertyTitle} (₦{$amount}) is due on {$dueDate}.",
            'category'    => 'investment',
            'action_url'  => route('investor.instalments.show', $this->instalment->uuid),
            'dedup_key'   => $this->dedupKey,
            'entity_type' => Instalment::class,
            'entity_id'   => $this->instalment->id,
        ];
    }
}
