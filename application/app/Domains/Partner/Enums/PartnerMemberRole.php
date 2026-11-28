<?php

namespace App\Domains\Partner\Enums;

enum PartnerMemberRole: string
{
    case OWNER = 'owner';
    case ADMIN = 'admin';
    case MEMBER = 'member';
}
