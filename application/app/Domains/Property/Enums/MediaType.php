<?php

namespace App\Domains\Property\Enums;

enum MediaType: string
{
    case IMAGE = 'image';
    case FLOOR_PLAN = 'floor_plan';
    case BROCHURE = 'brochure';
    case VIRTUAL_TOUR = 'virtual_tour';
    case VIDEO = 'video';
}
