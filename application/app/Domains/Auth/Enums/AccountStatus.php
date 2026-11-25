<?php

namespace App\Domains\Auth\Enums;

enum AccountStatus: string
{
    case ACTIVE = 'active';
    case PENDING_VERIFICATION = 'pending_verification';
    case SUSPENDED = 'suspended';
    case DEACTIVATED = 'deactivated';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Active',
            self::PENDING_VERIFICATION => 'Pending Verification',
            self::SUSPENDED => 'Suspended',
            self::DEACTIVATED => 'Deactivated',
        };
    }
}
