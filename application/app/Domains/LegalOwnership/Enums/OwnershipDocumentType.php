<?php

namespace App\Domains\LegalOwnership\Enums;

enum OwnershipDocumentType: string
{
    case DEED_OF_ASSIGNMENT              = 'deed_of_assignment';
    case CONTRACT_OF_SALE                = 'contract_of_sale';
    case SPV_SHARE_CERTIFICATE           = 'spv_share_certificate';
    case TRUST_DEED_CERTIFICATE          = 'trust_deed_certificate';
    case FRACTIONAL_ALLOCATION_SCHEDULE  = 'fractional_allocation_schedule';
    case STAMP_DUTY_RECEIPT              = 'stamp_duty_receipt';
    case TITLE_PERFECTION_FILING         = 'title_perfection_filing';

    public function label(): string
    {
        return match ($this) {
            self::DEED_OF_ASSIGNMENT             => 'Deed of Assignment / Sublease',
            self::CONTRACT_OF_SALE               => 'Executed Contract of Sale',
            self::SPV_SHARE_CERTIFICATE          => 'SPV Equity Share Certificate',
            self::TRUST_DEED_CERTIFICATE         => 'Master Trust Beneficial Certificate',
            self::FRACTIONAL_ALLOCATION_SCHEDULE => 'Verified Fractional Allocation Schedule',
            self::STAMP_DUTY_RECEIPT             => 'Statutory Stamp Duty Payment Receipt',
            self::TITLE_PERFECTION_FILING        => 'Land Bureau Perfection Filing Record',
        };
    }
}
