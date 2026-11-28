<?php

namespace App\Domains\Partner\Enums;

enum FeedStatus: string
{
    case ACTIVE = 'active';
    case PAUSED = 'paused';
    case DISABLED = 'disabled';
}
