<?php

namespace App\Domains\Property\Enums;

enum PropertyType: string
{
    case RESIDENTIAL = 'residential';
    case COMMERCIAL = 'commercial';
    case INDUSTRIAL = 'industrial';
    case LAND = 'land';
    case MIXED_USE = 'mixed_use';
    case RESIDENTIAL_LAND = 'residential_land';
    case COMMERCIAL_LAND = 'commercial_land';
    case RESIDENTIAL_HOUSE = 'residential_house';
    case COMMERCIAL_BUILDING = 'commercial_building';
    case APARTMENT = 'apartment';
    case OFF_PLAN = 'off_plan';
    case RENTAL_INVESTMENT = 'rental_investment';
    case FRACTIONAL_OPPORTUNITY = 'fractional_opportunity';

    public function label(): string
    {
        return match ($this) {
            self::RESIDENTIAL            => 'Residential',
            self::COMMERCIAL             => 'Commercial',
            self::INDUSTRIAL             => 'Industrial',
            self::LAND                   => 'Land',
            self::MIXED_USE              => 'Mixed Use',
            self::RESIDENTIAL_LAND       => 'Residential Land',
            self::COMMERCIAL_LAND        => 'Commercial Land',
            self::RESIDENTIAL_HOUSE      => 'Residential House',
            self::COMMERCIAL_BUILDING    => 'Commercial Building',
            self::APARTMENT              => 'Apartment',
            self::OFF_PLAN               => 'Off-Plan Development',
            self::RENTAL_INVESTMENT      => 'Rental Investment',
            self::FRACTIONAL_OPPORTUNITY => 'Fractional Opportunity',
        };
    }
}
