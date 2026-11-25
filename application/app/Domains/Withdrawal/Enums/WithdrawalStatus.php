<?php

namespace App\Domains\Withdrawal\Enums;

enum WithdrawalStatus: string
{
    case PENDING_REVIEW = 'pending_review';
    case COMPLIANCE_APPROVED = 'compliance_approved';
    case PROCESSING = 'processing';
    case COMPLETED = 'completed';
    case REJECTED = 'rejected';
    case CANCELLED = 'cancelled';

    public function isPending(): bool
    {
        return in_array($this, [self::PENDING_REVIEW, self::COMPLIANCE_APPROVED, self::PROCESSING], true);
    }
}
