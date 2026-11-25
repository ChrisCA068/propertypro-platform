<?php

namespace App\Domains\Investment\Models;

use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Models\LedgerJournalEntry;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class InvestmentExitSettlement extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'investment_exit_settlements';

    protected $fillable = [
        'uuid',
        'property_exit_id',
        'ownership_record_id',
        'investment_id',
        'user_id',
        'currency',
        'certificate_number',
        'acquisition_amount',
        'return_of_capital',
        'ownership_percentage',
        'gross_proceeds',
        'allocated_gross_valuation',
        'allocated_gain_or_loss',
        'investor_net_gain_or_loss',
        'allocated_expenses',
        'allocated_taxes',
        'fees_deductions',
        'net_proceeds_payable',
        'ledger_journal_entry_id',
        'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'acquisition_amount'        => 'decimal:2',
            'return_of_capital'         => 'decimal:2',
            'ownership_percentage'      => 'decimal:6',
            'gross_proceeds'            => 'decimal:2',
            'allocated_gross_valuation' => 'decimal:2',
            'allocated_gain_or_loss'    => 'decimal:2',
            'investor_net_gain_or_loss' => 'decimal:2',
            'allocated_expenses'        => 'decimal:2',
            'allocated_taxes'           => 'decimal:2',
            'fees_deductions'           => 'decimal:2',
            'net_proceeds_payable'      => 'decimal:2',
            'settled_at'                => 'datetime',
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
        return $this->belongsTo(PropertyExit::class);
    }

    public function ownershipRecord(): BelongsTo
    {
        return $this->belongsTo(PropertyOwnershipRecord::class, 'ownership_record_id');
    }

    public function investment(): BelongsTo
    {
        return $this->belongsTo(Investment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currencyRelation(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'code');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerJournalEntry::class, 'ledger_journal_entry_id');
    }
}
