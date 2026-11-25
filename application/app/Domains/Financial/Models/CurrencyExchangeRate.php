<?php

namespace App\Domains\Financial\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CurrencyExchangeRate extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'currency_exchange_rates';

    protected $fillable = [
        'uuid',
        'source_currency',
        'destination_currency',
        'exchange_rate',
        'effective_at',
        'created_by_id',
    ];

    protected function casts(): array
    {
        return [
            'exchange_rate' => 'decimal:8',
            'effective_at'  => 'datetime',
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

    public function source(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'source_currency', 'code');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'destination_currency', 'code');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
