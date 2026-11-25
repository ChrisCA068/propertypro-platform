<?php

namespace App\Domains\Withdrawal\Models;

use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Models\LedgerJournalEntry;
use App\Domains\Financial\Models\WithdrawalConfiguration;
use App\Domains\Withdrawal\Enums\PayoutMethod;
use App\Domains\Withdrawal\Enums\WithdrawalStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class WithdrawalRequest extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'withdrawal_requests';

    protected $fillable = [
        'uuid',
        'withdrawal_configuration_id',
        'user_id',
        'currency',
        'requested_amount',
        'flat_fee',
        'percentage_fee_rate',
        'fee_amount',
        'net_payout_amount',
        'payout_method',
        'payout_details_encrypted',
        'status',
        'reviewer_id',
        'reviewed_at',
        'rejection_reason',
        'payout_reference',
        'ledger_lock_entry_id',
        'ledger_settlement_entry_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     * Prevents sensitive payout details / bank credentials from leaking into Inertia DOM.
     *
     * @var list<string>
     */
    protected $hidden = [
        'payout_details_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'requested_amount'         => 'decimal:2',
            'flat_fee'                 => 'decimal:2',
            'percentage_fee_rate'      => 'decimal:4',
            'fee_amount'               => 'decimal:2',
            'net_payout_amount'        => 'decimal:2',
            'payout_method'            => PayoutMethod::class,
            'payout_details_encrypted' => 'encrypted',
            'status'                   => WithdrawalStatus::class,
            'reviewed_at'              => 'datetime',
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
        return $this->belongsTo(WithdrawalConfiguration::class, 'withdrawal_configuration_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currencyRelation(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'code');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function lockJournalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerJournalEntry::class, 'ledger_lock_entry_id');
    }

    public function settlementJournalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerJournalEntry::class, 'ledger_settlement_entry_id');
    }
}
