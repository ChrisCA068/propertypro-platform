<?php

namespace App\Domains\Property\Models;

use App\Domains\Property\Enums\MediaType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PropertyMedia extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'property_media';

    protected $fillable = [
        'uuid',
        'property_id',
        'media_type',
        'title',
        'file_disk',
        'file_path',
        'external_url',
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

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function getUrlAttribute(): ?string
    {
        if ($this->external_url) {
            return $this->external_url;
        }

        if ($this->file_path && $this->file_disk) {
            return Storage::disk($this->file_disk)->url($this->file_path);
        }

        return null;
    }
}
