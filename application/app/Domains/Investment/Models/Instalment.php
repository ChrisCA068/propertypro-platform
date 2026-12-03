<?php

namespace App\Domains\Investment\Models;

use App\Domains\Financial\Models\Currency;
use App\Domains\Investment\Enums\InstalmentStatus;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Instalment extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'investment_instalments';

    protected $fillable = [
        'uuid',
        'investment_id',
        'instalment_number',
        'currency',
        'amount_due',
        'amount_paid',
        'status',
        'due_date',
        'paid_at',
        'notes',
    ];

    protected $appends = [
        'effective_status',
        'remaining_balance',
        'is_overdue',
    ];

    protected function casts(): array
    {
        return [
            'instalment_number' => 'integer',
            'amount_due'        => 'decimal:2',
            'amount_paid'       => 'decimal:2',
            'status'            => InstalmentStatus::class,
            'due_date'          => 'date',
            'paid_at'           => 'datetime',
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

    public function investment(): BelongsTo
    {
        return $this->belongsTo(Investment::class);
    }

    public function currencyRelation(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency', 'code');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'instalment_id')->latest('id');
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class, 'instalment_id')->latestOfMany('id');
    }

    public function remainingBalance(): float
    {
        return max(0.0, round((float) $this->amount_due - (float) $this->amount_paid, 2));
    }

    public function isOverdue(?Carbon $asOf = null): bool
    {
        $status = $this->status instanceof InstalmentStatus
            ? $this->status
            : InstalmentStatus::tryFrom((string) $this->status);

        if ($status === InstalmentStatus::PAID || $status === InstalmentStatus::CANCELLED) {
            return false;
        }

        if ($status === InstalmentStatus::OVERDUE) {
            return true;
        }

        if ($this->due_date === null) {
            return false;
        }

        $today = ($asOf ?? Carbon::today())->copy()->startOfDay();

        return $this->due_date->copy()->startOfDay()->lt($today);
    }

    public function effectiveStatus(?Carbon $asOf = null): string
    {
        $status = $this->status instanceof InstalmentStatus
            ? $this->status
            : InstalmentStatus::tryFrom((string) $this->status);

        if ($status === InstalmentStatus::PAID || $status === InstalmentStatus::CANCELLED) {
            return $status->value;
        }

        if ($this->isOverdue($asOf)) {
            return InstalmentStatus::OVERDUE->value;
        }

        if ((float) $this->amount_paid > 0 && $this->remainingBalance() > 0) {
            return InstalmentStatus::PARTIALLY_PAID->value;
        }

        return ($status ?? InstalmentStatus::PENDING)->value;
    }

    public function hasActiveVerificationPayment(): bool
    {
        if ($this->relationLoaded('payments')) {
            return $this->payments->contains(
                fn (Payment $payment) => $payment->status === PaymentStatus::PENDING_VERIFICATION
            );
        }

        return $this->payments()
            ->where('status', PaymentStatus::PENDING_VERIFICATION)
            ->exists();
    }

    public function isPayable(): bool
    {
        $status = $this->status instanceof InstalmentStatus
            ? $this->status
            : InstalmentStatus::tryFrom((string) $this->status);

        return $status !== null
            && $status->isPayable()
            && $this->remainingBalance() > 0;
    }

    public function getEffectiveStatusAttribute(): string
    {
        return $this->effectiveStatus();
    }

    public function getRemainingBalanceAttribute(): float
    {
        return $this->remainingBalance();
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->isOverdue();
    }

    public function scopeNotCancelled(Builder $query): Builder
    {
        return $query->where('status', '!=', InstalmentStatus::CANCELLED->value);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        $today = Carbon::today()->toDateString();

        return $query->whereNotIn('status', [InstalmentStatus::PAID->value, InstalmentStatus::CANCELLED->value])
            ->where(function (Builder $q) use ($today) {
                $q->where('status', InstalmentStatus::OVERDUE->value)
                    ->orWhereDate('due_date', '<', $today);
            });
    }

    public function scopePending(Builder $query): Builder
    {
        $today = Carbon::today()->toDateString();

        return $query->whereIn('status', [InstalmentStatus::PENDING->value, InstalmentStatus::PARTIALLY_PAID->value])
            ->whereDate('due_date', '>=', $today);
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        $today = Carbon::today()->toDateString();

        return $query->whereIn('status', [InstalmentStatus::PENDING->value, InstalmentStatus::PARTIALLY_PAID->value])
            ->whereDate('due_date', '>', $today);
    }
}
