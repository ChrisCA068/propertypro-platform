<?php

namespace App\Domains\LegalOwnership\Enums;

enum OwnershipTransactionType: string
{
    case INITIAL_ACQUISITION = 'initial_acquisition';
    case SECONDARY_TRANSFER  = 'secondary_transfer';
    case LEGAL_CORRECTION    = 'legal_correction';
    case ESTATE_TRANSMISSION = 'estate_transmission';
    case EXIT_LIQUIDATION    = 'exit_liquidation';

    public function label(): string
    {
        return match ($this) {
            self::INITIAL_ACQUISITION => 'Initial Fractional Acquisition',
            self::SECONDARY_TRANSFER  => 'Secondary Market Transfer',
            self::LEGAL_CORRECTION    => 'Legal Title Rectification',
            self::ESTATE_TRANSMISSION => 'Probate / Estate Transmission',
            self::EXIT_LIQUIDATION    => 'Property Exit Liquidation',
        };
    }
}
