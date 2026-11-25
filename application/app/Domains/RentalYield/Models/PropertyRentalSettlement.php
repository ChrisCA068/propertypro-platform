<?php

namespace App\Domains\RentalYield\Models;

use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\RentalYield\Enums\RentalSettlementStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PropertyRentalSettlement extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'property_rental_settlements';

    protected $fillable = [
        'uuid',
        'rental_distribution_id',
        'ownership_record_id',
        'user_id',
        'ownership_percentage',
        'gross_dividend',
        'withholding_tax',
        'net_dividend_payable',
        'status',
        'credited_at',
    ];

    protected function casts(): array
    {
        return [
            'ownership_percentage' => 'decimal:6',
            'gross_dividend'       => 'decimal:2',
            'withholding_tax'      => 'decimal:2',
            'net_dividend_payable' => 'decimal:2',
            'status'               => RentalSettlementStatus::class,
            'credited_at'          => 'datetime',
        ];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function distribution(): BelongsTo
    {
        return $this->belongsTo(PropertyRentalDistribution::class, 'rental_distribution_id');
    }

    public function rentalDistribution(): BelongsTo
    {
        return $this->distribution();
    }

    public function ownershipRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyOwnershipRecord::class, 'ownership_record_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
