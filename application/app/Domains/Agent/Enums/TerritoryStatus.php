<?php

namespace App\Domains\Agent\Enums;

enum TerritoryStatus: string
{
    case ACTIVE = 'active';
    case SUSPENDED = 'suspended';
}
