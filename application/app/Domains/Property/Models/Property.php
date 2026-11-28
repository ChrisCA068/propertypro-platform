<?php

namespace App\Domains\Property\Models;

use App\Domains\Financial\Models\Currency;
use App\Domains\Geography\Models\Concerns\HasGeographicLocation;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipStructure;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\LegalOwnership\Models\PropertyOwnershipTransaction;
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
    use HasFactory, HasGeographicLocation, HasUuids, SoftDeletes;

    protected $table = 'properties';

    protected $fillable = [
        'uuid',
        'title',
        'slug',
        'property_code',
        'property_type',
        'estate_id',
        'estate_phase_id',
        'investment_model',
        'ownership_structure',
        'total_legal_ownership_percent',
        'allocated_legal_ownership_percent',
        'legal_clearance_status',
        'title_document_type',
        'title_registration_number',
        'issuing_land_registry',
        'regulatory_framework_notes',
        'legal_counsel_signoff_by',
        'legal_cleared_at',
        'status',
        'currency',
        'price_total',
        'price_per_unit',
        'total_units',
        'available_units',
        'min_investment_amount',
        'max_investment_amount',
        'projected_tenure_months',
        'land_size_sqm',
        'unit_size_sqm',
        'expected_roi_percent',
        'supports_outright',
        'supports_instalments',
        'is_featured',
        'popularity_score',
        'location_address',
        'location_city',
        'location_state',
        'location_country',
        'country_id',
        'state_id',
        'lga_id',
        'locality_id',
        'district_id',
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
            'property_type'                     => PropertyType::class,
            'investment_model'                  => InvestmentModel::class,
            'ownership_structure'               => OwnershipStructure::class,
            'total_legal_ownership_percent'     => 'decimal:6',
            'allocated_legal_ownership_percent' => 'decimal:6',
            'legal_clearance_status'            => LegalClearanceStatus::class,
            'legal_cleared_at'                  => 'datetime',
            'status'                            => PropertyStatus::class,
            'price_total'             => 'decimal:2',
            'price_per_unit'          => 'decimal:2',
            'total_units'             => 'integer',
            'available_units'         => 'integer',
            'min_investment_amount'   => 'decimal:2',
            'max_investment_amount'   => 'decimal:2',
            'projected_tenure_months' => 'integer',
            'land_size_sqm'           => 'decimal:2',
            'unit_size_sqm'           => 'decimal:2',
            'expected_roi_percent'    => 'decimal:2',
            'supports_outright'       => 'boolean',
            'supports_instalments'    => 'boolean',
            'is_featured'             => 'boolean',
            'popularity_score'        => 'integer',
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

    public function estate(): BelongsTo
    {
        return $this->belongsTo(Estate::class);
    }

    public function estatePhase(): BelongsTo
    {
        return $this->belongsTo(EstatePhase::class, 'estate_phase_id');
    }

    public function plots(): HasMany
    {
        return $this->hasMany(PropertyPlot::class)->orderBy('grid_row')->orderBy('grid_col')->orderBy('id');
    }

    public function favourites(): HasMany
    {
        return $this->hasMany(PropertyFavourite::class);
    }

    public function favouritedBy(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'property_favourites')
            ->withPivot('notify_on_availability')
            ->withTimestamps();
    }

    public function media(): HasMany
    {
        return $this->hasMany(PropertyMedia::class)->orderByDesc('is_featured')->orderBy('sort_order');
    }

    public function ownershipRecords(): HasMany
    {
        return $this->hasMany(PropertyOwnershipRecord::class, 'property_id');
    }

    public function ownershipTransactions(): HasMany
    {
        return $this->hasMany(PropertyOwnershipTransaction::class, 'property_id');
    }

    public function legalCounselSignoff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'legal_counsel_signoff_by');
    }

    public function featuredMedia(): HasMany
    {
        return $this->hasMany(PropertyMedia::class)->where('is_featured', true);
    }

    public function enquiries(): HasMany
    {
        return $this->hasMany(PropertyEnquiry::class);
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(PropertyInspection::class);
    }

    public function rentalDistributions(): HasMany
    {
        return $this->hasMany(\App\Domains\RentalYield\Models\PropertyRentalDistribution::class);
    }
}
