<?php

namespace App\Domains\KYC\Models;

use App\Domains\KYC\Enums\KycStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KycProfile extends Model
{
    use HasFactory;

    protected $table = 'kyc_profiles';

    protected $fillable = [
        'user_id',
        'kyc_status',
        'verification_level',
        'nin_hash',
        'bvn_hash',
        'identity_verification_reference',
        'identity_verified_at',
        'submitted_at',
        'reviewed_by_id',
        'reviewed_at',
        'reviewer_notes',
    ];

    protected $hidden = [
        'nin_hash',
        'bvn_hash',
    ];

    protected function casts(): array
    {
        return [
            'kyc_status'           => KycStatus::class,
            'identity_verified_at' => 'datetime',
            'submitted_at'         => 'datetime',
            'reviewed_at'          => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(KycDocument::class);
    }
}
