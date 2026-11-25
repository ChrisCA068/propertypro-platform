<?php

namespace App\Domains\Commission\Models;

use App\Domains\Commission\Enums\CommissionStatus;
use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Models\LedgerJournalEntry;
use App\Domains\Investment\Models\Investment;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Commission extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'commissions';

    protected $fillable = [
        'uuid',
        'commission_configuration_id',
        'investment_id',
        'beneficiary_id',
        'investor_id',
        'generation_depth',
        'currency',
        'commission_rate_percent',
        'base_amount',
        'commission_amount',
        'holding_period_days',
        'hold_until',
        'status',
        'ledger_journal_entry_id',
        'matured_at',
    ];

    protected function casts(): array
    {
        return [
            'generation_depth'        => 'integer',
            'commission_rate_percent' => 'decimal:4',
            'base_amount'             => 'decimal:2',
            'commission_amount'       => 'decimal:2',
            'holding_period_days'     => 'integer',
            'hold_until'              => 'datetime',
            'status'                  => CommissionStatus::class,
            'matured_at'              => 'datetime',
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

    public function configuration(): BelongsTo
    {
        return $this->belongsTo(CommissionConfiguration::class, 'commission_configuration_id');
    }

    public function investment(): BelongsTo
    {
        return $this->belongsTo(Investment::class);
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'beneficiary_id');
    }

    public function investor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'investor_id');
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
