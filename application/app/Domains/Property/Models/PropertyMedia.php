<?php

namespace App\Domains\Property\Models;

use App\Domains\Property\Enums\MediaType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertyMedia extends Model
{
    use HasFactory;

    protected $table = 'property_media';

    protected $fillable = [
        'property_id',
        'media_type',
        'file_disk',
        'file_path',
        'file_name',
        'file_mime_type',
        'file_size_bytes',
        'is_featured',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'media_type'      => MediaType::class,
            'is_featured'     => 'boolean',
            'sort_order'      => 'integer',
            'file_size_bytes' => 'integer',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
