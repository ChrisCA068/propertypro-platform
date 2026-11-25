<?php

namespace App\Domains\Financial\Enums;

enum LedgerAccountStatus: string
{
    case ACTIVE = 'active';
    case FROZEN = 'frozen';
    case CLOSED = 'closed';
}
