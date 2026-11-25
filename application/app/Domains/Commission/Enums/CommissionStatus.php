<?php

namespace App\Domains\Commission\Enums;

enum CommissionStatus: string
{
    case PENDING_HOLD = 'pending_hold';
    case APPROVED = 'approved';
    case CREDITED_TO_LEDGER = 'credited_to_ledger';
    case FORFEITED = 'forfeited';
    case CLAWBACK = 'clawback';

    public function isWithdrawable(): bool
    {
        return $this === self::CREDITED_TO_LEDGER;
    }
}
