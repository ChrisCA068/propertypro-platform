<?php

namespace App\Domains\LegalOwnership\Enums;

enum LegalClearanceStatus: string
{
    case PENDING_DUE_DILIGENCE        = 'pending_due_diligence';
    case TITLE_VERIFIED               = 'title_verified';
    case CLEARED_FOR_FRACTIONAL_SALE  = 'cleared_for_fractional_sale';
    case RESTRICTED_LEGAL_HOLD        = 'restricted_legal_hold';

    public function isCleared(): bool
    {
        return $this === self::CLEARED_FOR_FRACTIONAL_SALE;
    }

    public function label(): string
    {
        return match ($this) {
            self::PENDING_DUE_DILIGENCE        => 'Pending Legal Due Diligence',
            self::TITLE_VERIFIED               => 'Root of Title Verified',
            self::CLEARED_FOR_FRACTIONAL_SALE  => 'Cleared for Fractional Sale & Perfection',
            self::RESTRICTED_LEGAL_HOLD        => 'Restricted / Legal Compliance Hold',
        };
    }
}
