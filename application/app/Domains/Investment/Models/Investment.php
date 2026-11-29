<?php

namespace App\Domains\Investment\Models;

use App\Domains\Financial\Models\Currency;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Models\Payment;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Investment extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'investments';

    protected $fillable = [
        'uuid',
        'investment_model',
        'user_id',
        'property_id',
        'currency',
        'units_count',
        'unit_price',
        'total_amount',
        'status',
        'payment_method',
        'ownership_record_id',
        'reserved_until',
        'allotted_at',
        'exit_id',
    ];

    protected function casts(): array
    {
        return [
            'investment_model' => InvestmentModel::class,
            'status'           => InvestmentStatus::class,
            'payment_method'   => PaymentMethod::class,
            'units_count'      => 'integer',
            'unit_price'       => 'decimal:2',
            'total_amount'     => 'decimal:2',
            'reserved_until'   => 'datetime',
            'allotted_at'      => 'datetime',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function currencyRelation(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'code');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Instalments belonging to this investment.
     */
    public function instalments(): HasMany
    {
        return $this->hasMany(\App\Domains\Investment\Models\Instalment::class);
    }

    public function exit(): BelongsTo
    {
        return $this->belongsTo(PropertyExit::class, 'exit_id');
    }

    public function ownershipRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyOwnershipRecord::class, 'ownership_record_id');
    }
}
