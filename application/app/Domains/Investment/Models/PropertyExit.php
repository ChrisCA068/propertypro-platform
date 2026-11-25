<?php

namespace App\Domains\Investment\Models;

use App\Domains\Financial\Models\Currency;
use App\Domains\Investment\Enums\ExitStatus;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PropertyExit extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'property_exits';

    protected $fillable = [
        'uuid',
        'property_id',
        'currency',
        'exit_date',
        'current_valuation',
        'total_acquisition_cost',
        'gross_gain_or_loss',
        'total_exit_expenses',
        'total_taxes',
        'gross_exit_valuation',
        'total_acquisition_value',
        'gross_capital_gain',
        'total_deductions_expenses',
        'net_distributable_proceeds',
        'tax_rule_reference',
        'status',
        'approved_by_id',
        'settled_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'exit_date'                  => 'date',
            'current_valuation'          => 'decimal:2',
            'total_acquisition_cost'     => 'decimal:2',
            'gross_gain_or_loss'         => 'decimal:2',
            'total_exit_expenses'        => 'decimal:2',
            'total_taxes'                => 'decimal:2',
            'gross_exit_valuation'       => 'decimal:2',
            'total_acquisition_value'    => 'decimal:2',
            'gross_capital_gain'         => 'decimal:2',
            'total_deductions_expenses'  => 'decimal:2',
            'net_distributable_proceeds' => 'decimal:2',
            'status'                     => ExitStatus::class,
            'settled_at'                 => 'datetime',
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

    public function currencyRelation(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'code');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(InvestmentExitSettlement::class);
    }

    public function expenseLines(): HasMany
    {
        return $this->hasMany(PropertyExitExpenseLine::class, 'property_exit_id');
    }

    public function taxLines(): HasMany
    {
        return $this->hasMany(PropertyExitTaxLine::class, 'property_exit_id');
    }
}
