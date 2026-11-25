<?php

namespace App\Domains\Investment\Enums;

enum ExitStatus: string
{
    case DRAFT = 'draft';
    case APPROVED = 'approved';
    case SETTLED = 'settled';
}
