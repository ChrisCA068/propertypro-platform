<?php

namespace App\Domains\Financial\Enums;

enum PostingDirection: string
{
    case DEBIT = 'debit';
    case CREDIT = 'credit';
}
