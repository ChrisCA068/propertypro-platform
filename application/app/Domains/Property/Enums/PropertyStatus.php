<?php

namespace App\Domains\Property\Enums;

enum PropertyStatus: string
{
    case DRAFT = 'draft';
    case COMING_SOON = 'coming_soon';
    case ACTIVE = 'active';
    case FULLY_FUNDED = 'fully_funded';
    case UNDER_MANAGEMENT = 'under_management';
    case EXITED = 'exited';
    case ARCHIVED = 'archived';

    public function isInvestable(): bool
    {
        return $this === self::ACTIVE;
    }
}
