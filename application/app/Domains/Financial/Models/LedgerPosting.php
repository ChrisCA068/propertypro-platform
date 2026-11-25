<?php

namespace App\Domains\Financial\Models;

use App\Domains\Financial\Enums\PostingDirection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerPosting extends Model
{
    use HasFactory;

    protected $table = 'ledger_postings';

    protected $fillable = [
        'journal_entry_id',
        'ledger_account_id',
        'direction',
        'amount',
        'currency',
    ];

    protected function casts(): array
    {
        return [
            'direction' => PostingDirection::class,
            'amount'    => 'decimal:2',
        ];
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerJournalEntry::class, 'journal_entry_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    public function currencyRelation(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'code');
    }
}
