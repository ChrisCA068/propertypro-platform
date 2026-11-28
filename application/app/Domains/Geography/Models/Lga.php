<?php

namespace App\Domains\Geography\Models;

use App\Domains\Geography\Models\Concerns\HasBinaryUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Lga extends Model
{
    use HasBinaryUuid;

    protected $table = 'lgas';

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

    public function localities(): BelongsToMany
    {
        return $this->belongsToMany(Locality::class, 'locality_lga', 'lga_id', 'locality_id')
            ->withTimestamps();
    }
}
