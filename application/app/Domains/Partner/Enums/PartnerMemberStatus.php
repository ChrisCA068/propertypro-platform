<?php

namespace App\Domains\Partner\Enums;

enum PartnerMemberStatus: string
{
    case INVITED = 'invited';
    case ACTIVE = 'active';
    case SUSPENDED = 'suspended';
}
