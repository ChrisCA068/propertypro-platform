<?php

namespace App\Domains\Investment\Enums;

enum InvestmentStatus: string
{
    case PENDING_PAYMENT = 'pending_payment';
    case ESCROW_HELD = 'escrow_held';
    case ALLOTTED = 'allotted';
    case ACTIVE = 'active';
    case EXITED = 'exited';
    case CANCELLED = 'cancelled';
    case REFUNDED = 'refunded';

    public function isCompleted(): bool
    {
        return in_array($this, [self::ALLOTTED, self::ACTIVE, self::EXITED], true);
    }
}
