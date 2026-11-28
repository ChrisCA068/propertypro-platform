<?php

namespace App\Domains\Partner\Models;

use App\Domains\Geography\Models\Concerns\HasBinaryUuid;
use App\Domains\Partner\Enums\ApiPullAuthType;
use App\Domains\Partner\Enums\FeedSourceType;
use App\Domains\Partner\Enums\FeedStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerListingFeed extends Model
{
    use HasBinaryUuid;

    protected $table = 'partner_listing_feeds';

    protected $fillable = [
        'uuid',
        'partner_id',
        'name',
        'source_type',
        'status',
        'endpoint_url',
        'auth_type',
        'auth_header_name',
        'encrypted_credentials',
        'sync_interval_minutes',
        'last_ingested_at',
        'last_synced_at',
        'last_sync_status',
        'last_sync_error',
        'created_by_id',
    ];

    protected $hidden = [
        'encrypted_credentials',
    ];

    protected function casts(): array
    {
        return [
            'partner_id'            => 'integer',
            'source_type'           => FeedSourceType::class,
            'status'                => FeedStatus::class,
            'auth_type'             => ApiPullAuthType::class,
            'encrypted_credentials' => 'encrypted:array',
            'sync_interval_minutes' => 'integer',
            'last_ingested_at'      => 'datetime',
            'last_synced_at'        => 'datetime',
            'created_by_id'         => 'integer',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function imports(): HasMany
    {
        return $this->hasMany(PartnerListingImport::class, 'partner_listing_feed_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
