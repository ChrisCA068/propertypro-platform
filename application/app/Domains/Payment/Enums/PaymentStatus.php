<?php

namespace App\Domains\Payment\Enums;

enum PaymentStatus: string
{
    case INITIATED = 'initiated';
    case PENDING_VERIFICATION = 'pending_verification';
    case VERIFIED = 'verified';
    case FAILED = 'failed';
    case REJECTED = 'rejected';

    public function isSuccessful(): bool
    {
        return $this === self::VERIFIED;
    }
}
