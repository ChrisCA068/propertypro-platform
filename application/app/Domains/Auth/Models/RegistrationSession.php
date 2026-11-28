<?php

namespace App\Domains\Auth\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RegistrationSession extends Model
{
    use HasUuids;

    protected $table = 'registration_sessions';

    protected $fillable = [
        'uuid',
        'token_hash',
        'account_type',
        'referral_code',
        'sponsor_user_id',
        'current_stage',
        'max_completed_stage',
        'email',
        'phone',
        'payload_encrypted',
        'temp_files_json',
        'status',
        'completed_user_id',
        'expires_at',
    ];

    protected $hidden = [
        'token_hash',
        'payload_encrypted',
        'temp_files_json',
    ];

    protected function casts(): array
    {
        return [
            'current_stage'       => 'integer',
            'max_completed_stage' => 'integer',
            'payload_encrypted'   => 'encrypted:array',
            'temp_files_json'     => 'array',
            'expires_at'          => 'datetime',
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

    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sponsor_user_id');
    }

    public function completedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_user_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast() || $this->status === 'expired';
    }
}
