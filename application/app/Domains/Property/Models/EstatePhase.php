<?php

namespace App\Domains\Property\Models;

use App\Domains\Property\Exceptions\PlotInventoryException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class EstatePhase extends Model
{
    use HasUuids;

    protected $table = 'estate_phases';

    protected $fillable = [
        'uuid',
        'estate_id',
        'name',
        'code',
        'description',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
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

    public function estate(): BelongsTo
    {
        return $this->belongsTo(Estate::class);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class, 'estate_phase_id');
    }

    public function plots(): HasMany
    {
        return $this->hasMany(PropertyPlot::class, 'estate_phase_id');
    }

    /**
     * Assert estate/phase consistency server-side (Refinement D).
     *
     * @throws PlotInventoryException
     */
    public static function assertBelongsToEstate(?int $estateId, ?int $phaseId): void
    {
        if ($phaseId === null) {
            return;
        }

        $phase = self::find($phaseId);
        if (! $phase) {
            throw new PlotInventoryException('Selected estate phase does not exist.');
        }

        if ($estateId === null || (int) $phase->estate_id !== (int) $estateId) {
            throw new PlotInventoryException(
                'Estate phase mismatch: the selected phase does not belong to the specified parent estate.'
            );
        }
    }
}
