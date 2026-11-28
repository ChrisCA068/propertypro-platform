<?php

namespace App\Domains\Agent\Models;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Geography\Models\Concerns\HasGeographicLocation;
use App\Domains\Geography\Services\GeographyConsistencyValidator;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AgentProfile extends Model
{
    use HasFactory, HasGeographicLocation;

    protected $table = 'agent_profiles';

    protected $fillable = [
        'user_id',
        'agency_name',
        'license_number',
        'business_address',
        'city',
        'state',
        'country',
        'country_id',
        'state_id',
        'lga_id',
        'locality_id',
        'district_id',
        'bank_name',
        'bank_code',
        'account_number_encrypted',
        'account_number_last4',
        'account_name',
        'bank_verification_status',
        'bank_verified_at',
        'bank_verification_reference',
        'agent_status',
        'admin_feedback',
        'reviewed_by_id',
        'reviewed_at',
        'submitted_at',
    ];

    protected $hidden = [
        'account_number_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'country_id'               => 'integer',
            'state_id'                 => 'integer',
            'lga_id'                   => 'integer',
            'locality_id'              => 'integer',
            'district_id'              => 'integer',
            'account_number_encrypted' => 'encrypted',
            'agent_status'             => AgentStatus::class,
            'bank_verified_at'         => 'datetime',
            'reviewed_at'              => 'datetime',
            'submitted_at'             => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $profile): void {
            app(GeographyConsistencyValidator::class)->validate([
                'country_id'  => $profile->country_id,
                'state_id'    => $profile->state_id,
                'lga_id'      => $profile->lga_id,
                'locality_id' => $profile->locality_id,
                'district_id' => $profile->district_id,
            ]);
        });
    }

    public function territories(): HasMany
    {
        return $this->hasMany(AgentTerritory::class, 'agent_profile_id');
    }

    public function primaryTerritory(): HasOne
    {
        return $this->hasOne(AgentTerritory::class, 'agent_profile_id')
            ->where('is_primary', true);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }
}
