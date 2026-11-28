<?php

namespace App\Domains\Property\Enums;

enum PlotStatus: string
{
    case AVAILABLE = 'available';
    case RESERVED = 'reserved';
    case PAYMENT_PENDING = 'payment_pending';
    case PARTIALLY_PAID = 'partially_paid';
    case ALLOCATED = 'allocated';
    case SOLD = 'sold';
    case SUSPENDED = 'suspended';
    case UNAVAILABLE = 'unavailable';

    public function label(): string
    {
        return match ($this) {
            self::AVAILABLE       => 'Available',
            self::RESERVED        => 'Reserved',
            self::PAYMENT_PENDING => 'Payment Pending',
            self::PARTIALLY_PAID  => 'Partially Paid',
            self::ALLOCATED       => 'Allocated',
            self::SOLD            => 'Sold',
            self::SUSPENDED       => 'Suspended',
            self::UNAVAILABLE     => 'Unavailable',
        };
    }

    public function visualColor(): string
    {
        return match ($this) {
            self::AVAILABLE                               => 'green',
            self::RESERVED, self::PAYMENT_PENDING, self::PARTIALLY_PAID => 'amber',
            self::SOLD                                    => 'red',
            self::ALLOCATED                               => 'blue',
            self::SUSPENDED, self::UNAVAILABLE            => 'grey',
        };
    }

    public function canReserve(): bool
    {
        return $this === self::AVAILABLE;
    }

    public function isTerminalSold(): bool
    {
        return $this === self::SOLD;
    }

    /**
     * Controlled lifecycle transitions per Phase 3 Refinement E.
     * Sold plots are terminal and cannot revert to available or any other status.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::AVAILABLE => [
                self::RESERVED,
                self::ALLOCATED,
                self::SUSPENDED,
                self::UNAVAILABLE,
            ],
            self::RESERVED => [
                self::PAYMENT_PENDING,
                self::ALLOCATED,
                self::AVAILABLE,
                self::SUSPENDED,
                self::UNAVAILABLE,
            ],
            self::PAYMENT_PENDING => [
                self::PARTIALLY_PAID,
                self::ALLOCATED,
                self::AVAILABLE,
                self::SUSPENDED,
                self::UNAVAILABLE,
            ],
            self::PARTIALLY_PAID => [
                self::ALLOCATED,
                self::SOLD,
                self::AVAILABLE,
                self::SUSPENDED,
                self::UNAVAILABLE,
            ],
            self::ALLOCATED => [
                self::SOLD,
                self::AVAILABLE,
                self::SUSPENDED,
            ],
            self::SOLD => [],
            self::SUSPENDED => [
                self::AVAILABLE,
                self::UNAVAILABLE,
            ],
            self::UNAVAILABLE => [
                self::AVAILABLE,
                self::SUSPENDED,
            ],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
