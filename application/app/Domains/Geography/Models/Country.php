<?php

namespace App\Domains\Geography\Models;

use App\Domains\Geography\Models\Concerns\HasBinaryUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    use HasBinaryUuid;

    protected $table = 'countries';

    protected $fillable = [
        'uuid',
        'name',
        'iso_code',
    ];

    public function states(): HasMany
    {
        return $this->hasMany(State::class, 'country_id');
    }
}
