<?php

namespace App\Domains\Property\Enums;

enum InspectionStatus: string
{
    case PENDING = 'pending';
    case CONFIRMED = 'confirmed';
    case ATTENDED = 'attended';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING   => 'Pending Confirmation',
            self::CONFIRMED => 'Confirmed',
            self::ATTENDED  => 'Attended',
            self::CANCELLED => 'Cancelled',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::PENDING   => 'amber',
            self::CONFIRMED => 'emerald',
            self::ATTENDED  => 'blue',
            self::CANCELLED => 'rose',
        };
    }

    public function isCancellable(): bool
    {
        return in_array($this, [self::PENDING, self::CONFIRMED], true);
    }
}
