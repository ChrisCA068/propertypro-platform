<?php

namespace App\Domains\Settings\Models;

use Illuminate\Database\Eloquent\Model;

class LegalDocument extends Model
{
    protected $table = 'legal_documents';

    protected $fillable = [
        'slug',
        'title',
        'content',
        'version',
        'is_published',
        'published_at',
        'updated_by_id',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }
}
