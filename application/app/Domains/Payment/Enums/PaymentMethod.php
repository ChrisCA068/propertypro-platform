<?php

namespace App\Domains\Payment\Enums;

enum PaymentMethod: string
{
    case PAYSTACK = 'paystack';
    case OFFLINE_BANK_TRANSFER = 'offline_bank_transfer';

    public function label(): string
    {
        return match ($this) {
            self::PAYSTACK              => 'Paystack Online Payment',
            self::OFFLINE_BANK_TRANSFER => 'Offline Bank Transfer',
        };
    }
}
