<?php

namespace App\Domains\Property\Enums;

enum PropertyStatus: string
{
    case DRAFT = 'draft';
    case COMING_SOON = 'coming_soon';
    case ACTIVE = 'active';
    case FULLY_FUNDED = 'fully_funded';
    case UNDER_MANAGEMENT = 'under_management';
    case EXITED = 'exited';
    case ARCHIVED = 'archived';
    case AVAILABLE = 'available';
    case RESERVED = 'reserved';
    case PAYMENT_PENDING = 'payment_pending';
    case PARTIALLY_PAID = 'partially_paid';
    case ALLOCATED = 'allocated';
    case SOLD = 'sold';
    case SUSPENDED = 'suspended';
    case UNAVAILABLE = 'unavailable';

    /**
     * Preserve existing investment eligibility strictly for ACTIVE properties (Refinement A).
     */
    public function isInvestable(): bool
    {
        return $this === self::ACTIVE;
    }

    public function label(): string
    {
        return match ($this) {
            self::DRAFT            => 'Draft',
            self::COMING_SOON      => 'Coming Soon',
            self::ACTIVE           => 'Active',
            self::FULLY_FUNDED     => 'Fully Funded',
            self::UNDER_MANAGEMENT => 'Under Management',
            self::EXITED           => 'Exited',
            self::ARCHIVED         => 'Archived',
            self::AVAILABLE        => 'Available',
            self::RESERVED         => 'Reserved',
            self::PAYMENT_PENDING  => 'Payment Pending',
            self::PARTIALLY_PAID   => 'Partially Paid',
            self::ALLOCATED        => 'Allocated',
            self::SOLD             => 'Sold',
            self::SUSPENDED        => 'Suspended',
            self::UNAVAILABLE      => 'Unavailable',
        };
    }
}
