<?php

namespace App\Domains\Partner\Models;

use App\Domains\Geography\Models\Concerns\HasBinaryUuid;
use App\Domains\Geography\Models\Concerns\HasGeographicLocation;
use App\Domains\Geography\Services\GeographyConsistencyValidator;
use App\Domains\Partner\Enums\PartnerType;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Partner extends Model
{
    use HasBinaryUuid, HasGeographicLocation;

    protected $table = 'partners';

    protected $fillable = [
        'uuid',
        'name',
        'slug',
        'partner_type',
        'registration_number',
        'email',
        'phone',
        'business_address',
        'country_id',
        'state_id',
        'lga_id',
        'locality_id',
        'district_id',
        'verification_status',
        'created_by_id',
        'verified_by_id',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'partner_type'        => PartnerType::class,
            'verification_status' => PartnerVerificationStatus::class,
            'country_id'          => 'integer',
            'state_id'            => 'integer',
            'lga_id'              => 'integer',
            'locality_id'         => 'integer',
            'district_id'         => 'integer',
            'verified_at'         => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $partner): void {
            app(GeographyConsistencyValidator::class)->validate([
                'country_id'  => $partner->country_id,
                'state_id'    => $partner->state_id,
                'lga_id'      => $partner->lga_id,
                'locality_id' => $partner->locality_id,
                'district_id' => $partner->district_id,
            ]);
        });
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(PartnerUser::class, 'partner_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'partner_users', 'partner_id', 'user_id')
            ->using(PartnerUser::class)
            ->withPivot(['role', 'status', 'invited_by_id', 'joined_at'])
            ->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_id');
    }

    public function listingFeeds(): HasMany
    {
        return $this->hasMany(PartnerListingFeed::class, 'partner_id');
    }

    public function listingImports(): HasMany
    {
        return $this->hasMany(PartnerListingImport::class, 'partner_id');
    }
}
