<?php

namespace App\Domains\Partner\Models;

use App\Domains\Partner\Enums\PartnerMemberRole;
use App\Domains\Partner\Enums\PartnerMemberStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class PartnerUser extends Pivot
{
    public $incrementing = true;

    protected $table = 'partner_users';

    protected $fillable = [
        'partner_id',
        'user_id',
        'role',
        'status',
        'invited_by_id',
        'joined_at',
    ];

    protected function casts(): array
    {
        return [
            'partner_id'    => 'integer',
            'user_id'       => 'integer',
            'role'          => PartnerMemberRole::class,
            'status'        => PartnerMemberStatus::class,
            'invited_by_id' => 'integer',
            'joined_at'     => 'datetime',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_id');
    }
}
