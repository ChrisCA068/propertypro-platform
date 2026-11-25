<?php

namespace App\Domains\Financial\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class LedgerJournalEntry extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ledger_journal_entries';

    protected $fillable = [
        'uuid',
        'entry_number',
        'currency',
        'reference_type',
        'reference_id',
        'description',
        'posted_at',
        'created_by_id',
    ];

    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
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

    public function currencyRelation(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'code');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function postings(): HasMany
    {
        return $this->hasMany(LedgerPosting::class, 'journal_entry_id');
    }
}
