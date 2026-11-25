<?php

namespace App\Domains\Auth\Enums;

enum PublicRegistrationRole: string
{
    case INVESTOR = 'investor';
    case AGENT = 'agent';

    /**
     * @return array<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
