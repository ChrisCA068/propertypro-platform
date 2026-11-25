<?php

namespace App\Domains\Financial\Enums;

enum AccountType: string
{
    case ASSET = 'asset';
    case LIABILITY = 'liability';
    case EQUITY = 'equity';
    case REVENUE = 'revenue';
    case EXPENSE = 'expense';

    /**
     * Determines whether debits increase the account balance.
     */
    public function isDebitNormal(): bool
    {
        return match ($this) {
            self::ASSET, self::EXPENSE => true,
            self::LIABILITY, self::EQUITY, self::REVENUE => false,
        };
    }
}
