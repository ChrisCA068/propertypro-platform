<?php

namespace App\Domains\KYC\Enums;

enum KycDocumentType: string
{
    case NATIONAL_ID = 'national_id';
    case PASSPORT = 'passport';
    case DRIVERS_LICENSE = 'drivers_license';
    case UTILITY_BILL = 'utility_bill';

    public function label(): string
    {
        return match ($this) {
            self::NATIONAL_ID => 'National ID',
            self::PASSPORT => 'International Passport',
            self::DRIVERS_LICENSE => "Driver's License",
            self::UTILITY_BILL => 'Utility Bill (Proof of Address)',
        };
    }
}
