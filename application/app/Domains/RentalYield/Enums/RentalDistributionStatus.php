<?php

namespace App\Domains\RentalYield\Enums;

enum RentalDistributionStatus: string
{
    case DRAFT = 'draft';
    case CALCULATED = 'calculated';
    case APPROVED = 'approved';
    case DISTRIBUTED = 'distributed';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT       => 'Draft',
            self::CALCULATED  => 'Calculated & Staged',
            self::APPROVED    => 'Approved',
            self::DISTRIBUTED => 'Distributed & Paid',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::DRAFT       => 'gray',
            self::CALCULATED  => 'amber',
            self::APPROVED    => 'blue',
            self::DISTRIBUTED => 'emerald',
        };
    }

    public function canExecute(): bool
    {
        return in_array($this, [self::CALCULATED, self::APPROVED], true);
    }
}
