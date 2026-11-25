<?php

namespace App\Domains\LegalOwnership\Enums;

enum OwnershipStatus: string
{
    case PROPOSED              = 'proposed';
    case PENDING_DOCUMENTATION = 'pending_documentation';
    case LEGALLY_CONFIRMED     = 'legally_confirmed';
    case TRANSFERRED           = 'transferred';
    case TERMINATED            = 'terminated';

    /**
     * Determines whether the allocation reserves interest against the 100% property limit.
     */
    public function countsTowardsAllocation(): bool
    {
        return in_array($this, [
            self::PROPOSED,
            self::PENDING_DOCUMENTATION,
            self::LEGALLY_CONFIRMED,
        ], true);
    }

    public function isLegallyConfirmed(): bool
    {
        return $this === self::LEGALLY_CONFIRMED;
    }

    public function canTransfer(): bool
    {
        return $this === self::LEGALLY_CONFIRMED;
    }

    public function participatesInExit(): bool
    {
        return $this === self::LEGALLY_CONFIRMED;
    }
}
