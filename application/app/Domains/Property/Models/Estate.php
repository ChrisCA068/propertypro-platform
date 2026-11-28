<?php

namespace App\Domains\Property\Models;

use App\Domains\Geography\Models\Concerns\HasGeographicLocation;
use App\Domains\Property\Enums\PropertyStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Estate extends Model
{
    use HasGeographicLocation, HasUuids, SoftDeletes;

    protected $table = 'estates';

    protected $fillable = [
        'uuid',
        'name',
        'slug',
        'code',
        'location_address',
        'city',
        'state',
        'country',
        'country_id',
        'state_id',
        'lga_id',
        'locality_id',
        'district_id',
        'total_area_sqm',
        'title_document_type',
        'title_status',
        'description',
        'is_featured',
        'status',
        'created_by_id',
    ];

    protected function casts(): array
    {
        return [
            'total_area_sqm' => 'decimal:2',
            'is_featured'    => 'boolean',
            'status'         => PropertyStatus::class,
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

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function phases(): HasMany
    {
        return $this->hasMany(EstatePhase::class)->orderBy('sort_order')->orderBy('id');
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }
}
