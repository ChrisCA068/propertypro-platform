<?php

namespace App\Domains\LegalOwnership\Models;

use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PropertyOwnershipRecord extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'property_ownership_records';

    protected $fillable = [
        'uuid',
        'certificate_number',
        'property_id',
        'user_id',
        'investment_id',
        'ownership_percentage',
        'units_count',
        'acquisition_value',
        'acquisition_date',
        'status',
        'legal_instrument_type',
        'legal_registration_reference',
        'confirmed_at',
        'terminated_at',
        'transferred_to_record_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status'               => OwnershipStatus::class,
            'ownership_percentage' => 'decimal:6',
            'units_count'          => 'integer',
            'acquisition_value'    => 'decimal:2',
            'acquisition_date'     => 'datetime',
            'confirmed_at'         => 'datetime',
            'terminated_at'        => 'datetime',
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

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'property_id');
    }

    public function investor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function investment(): BelongsTo
    {
        return $this->belongsTo(Investment::class, 'investment_id');
    }

    public function transferredToRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyOwnershipRecord::class, 'transferred_to_record_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(OwnershipDocument::class, 'ownership_record_id');
    }

    public function outgoingTransactions(): HasMany
    {
        return $this->hasMany(PropertyOwnershipTransaction::class, 'from_ownership_record_id');
    }

    public function incomingTransactions(): HasMany
    {
        return $this->hasMany(PropertyOwnershipTransaction::class, 'to_ownership_record_id');
    }

    public function rentalSettlements(): HasMany
    {
        return $this->hasMany(\App\Domains\RentalYield\Models\PropertyRentalSettlement::class, 'ownership_record_id');
    }
}
