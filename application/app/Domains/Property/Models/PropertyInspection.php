<?php

namespace App\Domains\Property\Models;

use App\Domains\Property\Enums\InspectionStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PropertyInspection extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'property_inspections';

    protected $fillable = [
        'uuid',
        'property_id',
        'user_id',
        'inspection_date',
        'time_slot',
        'attendees_count',
        'status',
        'notes',
        'admin_notes',
        'confirmed_by_id',
        'confirmed_at',
        'assigned_guide_id',
    ];

    protected function casts(): array
    {
        return [
            'inspection_date' => 'date',
            'status'          => InspectionStatus::class,
            'attendees_count' => 'integer',
            'confirmed_at'    => 'datetime',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_id');
    }

    public function assignedGuide(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_guide_id');
    }
}
