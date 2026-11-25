<?php

namespace App\Domains\LegalOwnership\Enums;

enum OwnershipStructure: string
{
    case DIRECT_DEED_OF_ASSIGNMENT    = 'direct_deed_of_assignment';
    case SPV_SHAREHOLDING             = 'spv_shareholding';
    case TRUST_BENEFICIARY            = 'trust_beneficiary';
    case TENANCY_IN_COMMON            = 'tenancy_in_common';
    case CONTRACTUAL_SUBDIVIDED_TITLE = 'contractual_subdivided_title';

    public function label(): string
    {
        return match ($this) {
            self::DIRECT_DEED_OF_ASSIGNMENT    => 'Direct Deed of Assignment / Sublease',
            self::SPV_SHAREHOLDING             => 'Special Purpose Vehicle (SPV) Equity Shares',
            self::TRUST_BENEFICIARY            => 'Trust Deed Beneficial Certificate',
            self::TENANCY_IN_COMMON            => 'Tenancy-in-Common Fractional Title',
            self::CONTRACTUAL_SUBDIVIDED_TITLE => 'Contractually Subdivided Registered Title',
        };
    }
}
