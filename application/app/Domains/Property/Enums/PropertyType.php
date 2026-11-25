<?php

namespace App\Domains\Property\Enums;

enum PropertyType: string
{
    case RESIDENTIAL = 'residential';
    case COMMERCIAL = 'commercial';
    case INDUSTRIAL = 'industrial';
    case LAND = 'land';
    case MIXED_USE = 'mixed_use';

    public function label(): string
    {
        return match ($this) {
            self::RESIDENTIAL => 'Residential',
            self::COMMERCIAL  => 'Commercial',
            self::INDUSTRIAL  => 'Industrial',
            self::LAND        => 'Land',
            self::MIXED_USE   => 'Mixed Use',
        };
    }
}
