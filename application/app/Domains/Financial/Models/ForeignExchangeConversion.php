<?php

namespace App\Domains\Financial\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ForeignExchangeConversion extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'foreign_exchange_conversions';

    protected $fillable = [
        'uuid',
        'user_id',
        'source_currency',
        'destination_currency',
        'source_amount',
        'destination_amount',
        'exchange_rate',
        'fee_amount',
        'source_journal_entry_id',
        'destination_journal_entry_id',
        'converted_at',
    ];

    protected function casts(): array
    {
        return [
            'source_amount'      => 'decimal:2',
            'destination_amount' => 'decimal:2',
            'exchange_rate'      => 'decimal:8',
            'fee_amount'         => 'decimal:2',
            'converted_at'       => 'datetime',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sourceCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'source_currency', 'code');
    }

    public function destinationCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'destination_currency', 'code');
    }

    public function sourceJournalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerJournalEntry::class, 'source_journal_entry_id');
    }

    public function destinationJournalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerJournalEntry::class, 'destination_journal_entry_id');
    }
}
