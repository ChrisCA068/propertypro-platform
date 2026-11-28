<?php

namespace App\Domains\Geography\Models;

use App\Domains\Geography\Models\Concerns\HasBinaryUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class District extends Model
{
    use HasBinaryUuid;

    protected $table = 'districts';

    protected $fillable = [
        'uuid',
        'locality_id',
        'name',
        'code',
    ];

    protected function casts(): array
    {
        return [
            'locality_id' => 'integer',
        ];
    }

    public function locality(): BelongsTo
    {
        return $this->belongsTo(Locality::class, 'locality_id');
    }
}
