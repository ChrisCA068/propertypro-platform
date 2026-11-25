<?php

namespace App\Domains\Property\Enums;

enum InvestmentModel: string
{
    case FRACTIONAL = 'fractional';
    case WHOLE = 'whole';
    case HYBRID = 'hybrid';

    public function label(): string
    {
        return match ($this) {
            self::FRACTIONAL => 'Fractional Ownership',
            self::WHOLE      => 'Whole Property Syndication',
            self::HYBRID     => 'Hybrid (Fractional & Whole)',
        };
    }
}
