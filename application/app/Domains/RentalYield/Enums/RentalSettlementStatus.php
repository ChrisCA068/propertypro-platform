<?php

namespace App\Domains\RentalYield\Enums;

enum RentalSettlementStatus: string
{
    case PENDING = 'pending';
    case CREDITED = 'credited';

    public function label(): string
    {
        return match ($this) {
            self::PENDING  => 'Pending Crediting',
            self::CREDITED => 'Credited to Wallet',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::PENDING  => 'amber',
            self::CREDITED => 'emerald',
        };
    }
}
