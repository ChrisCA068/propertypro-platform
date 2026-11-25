<?php

namespace App\Domains\Financial\Models;

use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\LedgerAccountStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class LedgerAccount extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ledger_accounts';

    protected $fillable = [
        'uuid',
        'account_number',
        'name',
        'type',
        'currency',
        'user_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'type'   => AccountType::class,
            'status' => LedgerAccountStatus::class,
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function postings(): HasMany
    {
        return $this->hasMany(LedgerPosting::class, 'ledger_account_id');
    }

    /**
     * Compute current balance based on standard double-entry accounting normal balance.
     */
    public function getBalance(): float
    {
        $debits = (float) $this->postings()->where('direction', 'debit')->sum('amount');
        $credits = (float) $this->postings()->where('direction', 'credit')->sum('amount');

        if ($this->type->isDebitNormal()) {
            return round($debits - $credits, 2);
        }

        return round($credits - $debits, 2);
    }
}
