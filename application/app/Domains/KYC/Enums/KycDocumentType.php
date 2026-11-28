<?php

namespace App\Domains\KYC\Enums;

enum KycDocumentType: string
{
    case NIN_EVIDENCE = 'nin_evidence';
    case NATIONAL_ID = 'national_id';
    case PASSPORT = 'passport';
    case DRIVERS_LICENSE = 'drivers_license';
    case PASSPORT_PHOTO = 'passport_photo';
    case UTILITY_BILL = 'utility_bill';
    case GOVERNMENT_ID = 'government_id';
    case PROOF_OF_ADDRESS = 'proof_of_address';

    public function label(): string
    {
        return match ($this) {
            self::NIN_EVIDENCE     => 'NIN Slip / Verification Evidence',
            self::NATIONAL_ID      => 'National ID (NIN Card)',
            self::PASSPORT         => 'International Passport',
            self::DRIVERS_LICENSE  => "Driver's License",
            self::PASSPORT_PHOTO   => 'Passport Photograph',
            self::UTILITY_BILL     => 'Utility Bill (Proof of Address)',
            self::GOVERNMENT_ID    => 'Government-Issued ID',
            self::PROOF_OF_ADDRESS => 'Proof of Residential Address',
        };
    }
}
