<?php

namespace App\Domains\Partner\Enums;

enum ImportItemStatus: string
{
    case IMPORTED = 'imported';
    case UPDATED = 'updated';
    case SKIPPED_UNCHANGED = 'skipped_unchanged';
    case REJECTED = 'rejected';
}
