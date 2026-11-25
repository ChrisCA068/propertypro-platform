<?php

namespace App\Domains\RentalYield\Models;

use App\Domains\Financial\Models\LedgerJournalEntry;
use App\Domains\Property\Models\Property;
use App\Domains\RentalYield\Enums\RentalDistributionStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PropertyRentalDistribution extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'property_rental_distributions';

    protected $fillable = [
        'uuid',
        'property_id',
        'period_start_date',
        'period_end_date',
        'distribution_date',
        'currency',
        'gross_rental_revenue',
        'operating_expenses',
        'management_fees',
        'net_operating_income',
        'statutory_tax_rate',
        'total_tax_withheld',
        'net_distributable_dividends',
        'status',
        'approved_by_id',
        'approved_at',
        'ledger_journal_entry_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'period_start_date'           => 'date',
            'period_end_date'             => 'date',
            'distribution_date'           => 'date',
            'gross_rental_revenue'        => 'decimal:2',
            'operating_expenses'          => 'decimal:2',
            'management_fees'             => 'decimal:2',
            'net_operating_income'        => 'decimal:2',
            'statutory_tax_rate'          => 'decimal:4',
            'total_tax_withheld'          => 'decimal:2',
            'net_distributable_dividends' => 'decimal:2',
            'status'                      => RentalDistributionStatus::class,
            'approved_at'                 => 'datetime',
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

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'property_id');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(PropertyRentalSettlement::class, 'rental_distribution_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function ledgerJournalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerJournalEntry::class, 'ledger_journal_entry_id');
    }
}
