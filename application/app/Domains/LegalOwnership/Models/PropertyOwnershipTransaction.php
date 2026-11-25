<?php

namespace App\Domains\LegalOwnership\Models;

use App\Domains\Financial\Models\Currency;
use App\Domains\LegalOwnership\Enums\OwnershipTransactionType;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PropertyOwnershipTransaction extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'property_ownership_transactions';

    protected $fillable = [
        'uuid',
        'property_id',
        'from_ownership_record_id',
        'to_ownership_record_id',
        'from_user_id',
        'to_user_id',
        'transaction_type',
        'ownership_percentage',
        'units_count',
        'consideration_amount',
        'currency',
        'effective_date',
        'legal_instrument_reference',
        'performed_by_id',
        'audit_notes',
    ];

    protected function casts(): array
    {
        return [
            'transaction_type'     => OwnershipTransactionType::class,
            'ownership_percentage' => 'decimal:6',
            'units_count'          => 'integer',
            'consideration_amount' => 'decimal:2',
            'effective_date'       => 'date',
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

    public function fromRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyOwnershipRecord::class, 'from_ownership_record_id');
    }

    public function toRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyOwnershipRecord::class, 'to_ownership_record_id');
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by_id');
    }

    public function currencyRelation(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'code');
    }
}
