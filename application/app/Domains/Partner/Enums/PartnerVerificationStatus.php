<?php

namespace App\Domains\Partner\Enums;

enum PartnerVerificationStatus: string
{
    case PENDING = 'pending';
    case VERIFIED = 'verified';
    case REJECTED = 'rejected';
    case SUSPENDED = 'suspended';
}
