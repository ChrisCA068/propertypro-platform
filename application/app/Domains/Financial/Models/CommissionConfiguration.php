<?php

namespace App\Domains\Financial\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CommissionConfiguration extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'commission_configurations';

    protected $fillable = [
        'uuid',
        'version',
        'name',
        'generation_1_percent',
        'generation_2_percent',
        'generation_3_percent',
        'max_total_pool_percent',
        'holding_period_days',
        'effective_from',
        'effective_to',
        'is_active',
        'change_reason',
        'created_by_id',
    ];

    protected function casts(): array
    {
        return [
            'version'                => 'integer',
            'generation_1_percent'   => 'decimal:4',
            'generation_2_percent'   => 'decimal:4',
            'generation_3_percent'   => 'decimal:4',
            'max_total_pool_percent' => 'decimal:4',
            'holding_period_days'    => 'integer',
            'effective_from'         => 'datetime',
            'effective_to'           => 'datetime',
            'is_active'              => 'boolean',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * Get the active commission configuration.
     */
    public static function getActive(): ?self
    {
        return self::where('is_active', true)
            ->where('effective_from', '<=', now())
            ->where(function ($q) {
                $q->whereNull('effective_to')
                  ->orWhere('effective_to', '>', now());
            })
            ->latest('version')
            ->first();
    }

    /**
     * Total allocated commission percent across all 3 generations.
     */
    public function totalAllocatedPercent(): float
    {
        return (float) ($this->generation_1_percent + $this->generation_2_percent + $this->generation_3_percent);
    }
}
