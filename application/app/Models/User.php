<?php

namespace App\Models;

use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Auth\Models\UserConsent;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\Partner\Models\Partner;
use App\Domains\Partner\Models\PartnerUser;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyFavourite;
use App\Domains\Referral\Exceptions\ImmutableSponsorException;
use App\Domains\Referral\Models\ReferralRelationship;
use App\Domains\Referral\Services\ReferralService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Auth\MustVerifyEmail;

class User extends Authenticatable implements \Illuminate\Contracts\Auth\MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles, SoftDeletes, HasUuids, MustVerifyEmail;

    /**
     * The primary key for the model.
     * Guaranteed to remain an auto-incrementing integer.
     */
    protected $primaryKey = 'id';
    protected $keyType = 'int';
    public $incrementing = true;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'first_name',
        'last_name',
        'name',
        'email',
        'avatar_path',
        'phone',
        'date_of_birth',
        'residential_address',
        'state',
        'lga',
        'city',
        'nationality',
        'profile_photo_disk',
        'profile_photo_path',
        'password',
        'account_status',
        'referral_code',
        'referred_by_id',
        'deactivated_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'profile_photo_path',
    ];

    /**
     * Explicitly target the 'uuid' column for unique identifier generation.
     * Prevents Eloquent from targeting the integer primary key.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * Generate an RFC 4122 compliant UUID v4 string.
     */
    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    /**
     * Resolve route model bindings using the public UUID column.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'date_of_birth'     => 'date',
            'password'          => 'hashed',
            'account_status'    => AccountStatus::class,
            'deactivated_at'    => 'datetime',
            'deleted_at'        => 'datetime',
        ];
    }

    /**
     * Bootstrap model events.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user) {
            // Auto-generate collision-resistant referral code if not already set
            if (empty($user->referral_code)) {
                $user->referral_code = app(ReferralService::class)->generateUniqueCode();
            }

            // Sync names prior to creation
            $user->syncNames();
        });

        static::saving(function (User $user) {
            $user->syncNames();
        });

        static::updating(function (User $user) {
            // Guard: Referral sponsor is strictly immutable once assigned
            if ($user->isDirty('referred_by_id') && $user->getOriginal('referred_by_id') !== null) {
                throw new ImmutableSponsorException('The referring sponsor cannot be modified once assigned.');
            }
        });
    }

    /**
     * Synchronizes first_name, last_name, and legacy name in memory before persisting.
     */
    protected function syncNames(): void
    {
        $first = trim((string)($this->first_name ?? ''));
        $last = trim((string)($this->last_name ?? ''));
        $name = trim((string)($this->name ?? ''));

        if ($first !== '' || $last !== '') {
            $this->attributes['name'] = trim("{$first} {$last}");
        } elseif ($name !== '') {
            $parts = explode(' ', $name, 2);
            $this->attributes['first_name'] = $parts[0];
            $this->attributes['last_name'] = $parts[1] ?? '';
        }
    }

    /**
     * Name Mutator and Accessor: Guarantees bidirectional consistency.
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn ($value, $attributes) => trim(($attributes['first_name'] ?? '') . ' ' . ($attributes['last_name'] ?? '')) ?: ($value ?? ''),
            set: function (?string $value, array $attributes) {
                $value = trim((string)$value);
                $parts = explode(' ', $value, 2);
                $first = $parts[0] !== '' ? $parts[0] : ($attributes['first_name'] ?? 'User');
                $last = $parts[1] ?? ($attributes['last_name'] ?? '');

                return [
                    'name'       => $value,
                    'first_name' => $first,
                    'last_name'  => $last,
                ];
            }
        );
    }

    protected function firstName(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value, array $attributes) => [
                'first_name' => trim((string)$value),
                'name'       => trim(trim((string)$value) . ' ' . ($attributes['last_name'] ?? '')),
            ]
        );
    }

    protected function lastName(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value, array $attributes) => [
                'last_name' => trim((string)$value),
                'name'      => trim(($attributes['first_name'] ?? '') . ' ' . trim((string)$value)),
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function agentProfile(): HasOne
    {
        return $this->hasOne(AgentProfile::class);
    }

    public function partnerMemberships(): HasMany
    {
        return $this->hasMany(PartnerUser::class, 'user_id');
    }

    public function partners(): BelongsToMany
    {
        return $this->belongsToMany(Partner::class, 'partner_users', 'user_id', 'partner_id')
            ->using(PartnerUser::class)
            ->withPivot(['role', 'status', 'invited_by_id', 'joined_at'])
            ->withTimestamps();
    }

    public function kycProfile(): HasOne
    {
        return $this->hasOne(KycProfile::class);
    }

    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by_id');
    }

    public function directReferrals(): HasMany
    {
        return $this->hasMany(User::class, 'referred_by_id');
    }

    public function ancestorRelationships(): HasMany
    {
        return $this->hasMany(ReferralRelationship::class, 'descendant_id');
    }

    public function descendantRelationships(): HasMany
    {
        return $this->hasMany(ReferralRelationship::class, 'ancestor_id');
    }

    public function consents(): HasMany
    {
        return $this->hasMany(UserConsent::class);
    }

    public function propertyFavourites(): HasMany
    {
        return $this->hasMany(PropertyFavourite::class);
    }

    public function favouriteProperties(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Property::class, 'property_favourites')
            ->withPivot('notify_on_availability')
            ->withTimestamps();
    }
}
