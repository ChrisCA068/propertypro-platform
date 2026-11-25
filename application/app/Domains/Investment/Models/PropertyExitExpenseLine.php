<?php

namespace App\Domains\Investment\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PropertyExitExpenseLine extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'property_exit_expense_lines';

    protected $fillable = [
        'uuid',
        'property_exit_id',
        'category_name',
        'percentage_rate',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'percentage_rate' => 'decimal:4',
            'amount'          => 'decimal:2',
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
