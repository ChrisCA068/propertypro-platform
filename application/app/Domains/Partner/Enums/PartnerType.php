<?php

namespace App\Domains\Partner\Enums;

enum PartnerType: string
{
    case DEVELOPER = 'developer';
    case AGENCY = 'agency';
    case BROKERAGE = 'brokerage';
    case INSTITUTIONAL = 'institutional';
}
