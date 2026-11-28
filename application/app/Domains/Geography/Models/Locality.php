<?php

namespace App\Domains\Geography\Models;

use App\Domains\Geography\Models\Concerns\HasBinaryUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Locality extends Model
{
    use HasBinaryUuid;

    protected $table = 'localities';

    protected $fillable = [
        'uuid',
        'state_id',
        'name',
        'code',
    ];

    protected function casts(): array
    {
        return [
            'state_id' => 'integer',
        ];
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class, 'state_id');
    }

    public function lgas(): BelongsToMany
    {
        return $this->belongsToMany(Lga::class, 'locality_lga', 'locality_id', 'lga_id')
            ->withTimestamps();
    }

    public function districts(): HasMany
    {
        return $this->hasMany(District::class, 'locality_id');
    }
}
