<?php

namespace App\Domains\KYC\Enums;

enum KycStatus: string
{
    case UNSUBMITTED = 'unsubmitted';
    case PENDING_REVIEW = 'pending_review';
    case CORRECTION_REQUIRED = 'correction_required';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::UNSUBMITTED => 'Unsubmitted',
            self::PENDING_REVIEW => 'Pending Review',
            self::CORRECTION_REQUIRED => 'Correction Required',
            self::APPROVED => 'Approved',
            self::REJECTED => 'Rejected',
        };
    }
}
