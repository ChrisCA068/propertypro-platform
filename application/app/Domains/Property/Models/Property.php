<?php

namespace App\Domains\Property\Models;

use App\Domains\Financial\Models\Currency;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Property extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'properties';

    protected $fillable = [
        'uuid',
        'title',
        'slug',
        'property_type',
        'investment_model',
        'status',
        'currency',
        'price_total',
        'price_per_unit',
        'total_units',
        'available_units',
        'min_investment_amount',
        'max_investment_amount',
        'projected_tenure_months',
        'location_address',
        'location_city',
        'location_state',
        'location_country',
        'location_postal_code',
        'latitude',
        'longitude',
        'description',
        'features',
        'created_by_id',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'property_type'           => PropertyType::class,
            'investment_model'        => InvestmentModel::class,
            'status'                  => PropertyStatus::class,
            'price_total'             => 'decimal:2',
            'price_per_unit'          => 'decimal:2',
            'total_units'             => 'integer',
            'available_units'         => 'integer',
            'min_investment_amount'   => 'decimal:2',
            'max_investment_amount'   => 'decimal:2',
            'projected_tenure_months' => 'integer',
            'latitude'                => 'decimal:7',
            'longitude'               => 'decimal:7',
            'features'                => 'array',
            'published_at'            => 'datetime',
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
        return 'slug';
    }

    public function currencyRelation(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'code');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(PropertyMedia::class)->orderBy('sort_order');
    }

    public function featuredMedia(): HasMany
    {
        return $this->hasMany(PropertyMedia::class)->where('is_featured', true);
    }

    public function enquiries(): HasMany
    {
        return $this->hasMany(PropertyEnquiry::class);
    }
}
