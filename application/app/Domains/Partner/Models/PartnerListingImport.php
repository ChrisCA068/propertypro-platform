<?php

namespace App\Domains\Partner\Models;

use App\Domains\Partner\Enums\ImportItemStatus;
use App\Domains\Property\Models\Property;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerListingImport extends Model
{
    protected $table = 'partner_listing_imports';

    protected $fillable = [
        'partner_listing_feed_id',
        'partner_id',
        'external_listing_id',
        'property_id',
        'payload_hash',
        'status',
        'error_message',
        'raw_payload',
        'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'partner_listing_feed_id' => 'integer',
            'partner_id'              => 'integer',
            'property_id'             => 'integer',
            'status'                  => ImportItemStatus::class,
            'raw_payload'             => 'array',
            'imported_at'             => 'datetime',
        ];
    }

    public function feed(): BelongsTo
    {
        return $this->belongsTo(PartnerListingFeed::class, 'partner_listing_feed_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'property_id');
    }
}
