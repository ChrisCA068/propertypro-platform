<?php

namespace App\Domains\Agent\Enums;

enum AgentStatus: string
{
    case DRAFT = 'draft';
    case PENDING_REVIEW = 'pending_review';
    case CORRECTION_REQUIRED = 'correction_required';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case SUSPENDED = 'suspended';
    case DEACTIVATED = 'deactivated';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT               => 'Draft',
            self::PENDING_REVIEW      => 'Pending Review',
            self::CORRECTION_REQUIRED => 'Correction Required',
            self::APPROVED            => 'Approved',
            self::REJECTED            => 'Rejected',
            self::SUSPENDED           => 'Suspended',
            self::DEACTIVATED         => 'Deactivated',
        };
    }
}
