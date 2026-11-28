<?php

namespace App\Domains\Property\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertyFavourite extends Model
{
    protected $table = 'property_favourites';

    protected $fillable = [
        'user_id',
        'property_id',
        'notify_on_availability',
    ];

    protected function casts(): array
    {
        return [
            'notify_on_availability' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
