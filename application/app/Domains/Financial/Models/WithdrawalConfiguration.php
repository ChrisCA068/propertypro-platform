<?php

namespace App\Domains\Financial\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class WithdrawalConfiguration extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'withdrawal_configurations';

    protected $fillable = [
        'uuid',
        'currency',
        'version',
        'min_withdrawal_amount',
        'monthly_withdrawal_limit',
        'flat_fee',
        'percentage_fee_rate',
        'effective_from',
        'effective_to',
        'is_active',
        'change_reason',
        'created_by_id',
    ];

    protected function casts(): array
    {
        return [
            'version'                  => 'integer',
            'min_withdrawal_amount'    => 'decimal:2',
            'monthly_withdrawal_limit' => 'decimal:2',
            'flat_fee'                 => 'decimal:2',
            'percentage_fee_rate'      => 'decimal:4',
            'effective_from'           => 'datetime',
            'effective_to'             => 'datetime',
            'is_active'                => 'boolean',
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

    /**
     * Get the active withdrawal configuration for a specific currency.
     */
    public static function getActiveForCurrency(string $currency): ?self
    {
        return self::where('currency', strtoupper($currency))
            ->where('is_active', true)
            ->where('effective_from', '<=', now())
            ->where(function ($q) {
                $q->whereNull('effective_to')
                  ->orWhere('effective_to', '>', now());
            })
            ->latest('version')
            ->first();
    }

    /**
     * Calculate fee for a given requested amount.
     */
    public function calculateFee(float $amount): float
    {
        $percentageFee = round($amount * (float) $this->percentage_fee_rate, 2);
        return round((float) $this->flat_fee + $percentageFee, 2);
    }
}
