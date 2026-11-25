<?php

namespace App\Domains\Investment\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PropertyExitTaxLine extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'property_exit_tax_lines';

    protected $fillable = [
        'uuid',
        'property_exit_id',
        'tax_name',
        'tax_rate_percent',
        'taxable_base_amount',
        'tax_amount',
    ];

    protected function casts(): array
    {
        return [
            'tax_rate_percent'    => 'decimal:4',
            'taxable_base_amount' => 'decimal:2',
            'tax_amount'          => 'decimal:2',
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

    public function propertyExit(): BelongsTo
    {
        return $this->belongsTo(PropertyExit::class, 'property_exit_id');
    }
}
