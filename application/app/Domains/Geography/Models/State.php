<?php

namespace App\Domains\Geography\Models;

use App\Domains\Geography\Models\Concerns\HasBinaryUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class State extends Model
{
    use HasBinaryUuid;

    public $timestamps = false;

    protected $table = 'states';

    protected $fillable = [
        'uuid',
        'country_id',
        'name',
        'code',
        'is_federal_capital',
    ];

    protected function casts(): array
    {
        return [
            'country_id'         => 'integer',
            'is_federal_capital' => 'boolean',
            'fct_country_id'     => 'integer',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_id');
    }

    public function lgas(): HasMany
    {
        return $this->hasMany(Lga::class, 'state_id');
    }

    public function localities(): HasMany
    {
        return $this->hasMany(Locality::class, 'state_id');
    }
}
