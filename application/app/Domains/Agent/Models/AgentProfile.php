<?php

namespace App\Domains\Agent\Models;

use App\Domains\Agent\Enums\AgentStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentProfile extends Model
{
    use HasFactory;

    protected $table = 'agent_profiles';

    protected $fillable = [
        'user_id',
        'agency_name',
        'license_number',
        'business_address',
        'city',
        'state',
        'country',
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
            'account_number_encrypted' => 'encrypted',
            'agent_status'             => AgentStatus::class,
            'bank_verified_at'         => 'datetime',
            'reviewed_at'              => 'datetime',
            'submitted_at'             => 'datetime',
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
}
