<?php

namespace App\Domains\Property\Enums;

enum EnquiryStatus: string
{
    case NEW = 'new';
    case CONTACTED = 'contacted';
    case VIEWING_SCHEDULED = 'viewing_scheduled';
    case CLOSED_WON = 'closed_won';
    case CLOSED_LOST = 'closed_lost';
}
