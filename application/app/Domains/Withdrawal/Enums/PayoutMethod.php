<?php

namespace App\Domains\Withdrawal\Enums;

enum PayoutMethod: string
{
    case BANK_WIRE = 'bank_wire';
    case PAYSTACK_TRANSFER = 'paystack_transfer';
    case ACH = 'ach';
}
