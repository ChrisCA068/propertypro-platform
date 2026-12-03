<?php

namespace App\Domains\Investment\Enums;

enum InstalmentStatus: string
{
    case PENDING = 'pending';
    case PARTIALLY_PAID = 'partially_paid';
    case PAID = 'paid';
    case OVERDUE = 'overdue';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
            self::PARTIALLY_PAID => 'Partially Paid',
            self::PAID => 'Paid',
            self::OVERDUE => 'Overdue',
            self::CANCELLED => 'Cancelled',
        };
    }

    public function isSettled(): bool
    {
        return $this === self::PAID;
    }

    public function isPayable(): bool
    {
        return in_array($this, [self::PENDING, self::PARTIALLY_PAID, self::OVERDUE], true);
    }
}
