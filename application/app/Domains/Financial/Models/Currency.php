<?php

namespace App\Domains\Financial\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Currency extends Model
{
    use HasFactory;

    protected $table = 'currencies';
    protected $primaryKey = 'code';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'code',
        'name',
        'symbol',
        'decimal_places',
        'is_enabled',
        'is_default_reporting',
    ];

    protected function casts(): array
    {
        return [
            'decimal_places'       => 'integer',
            'is_enabled'           => 'boolean',
            'is_default_reporting' => 'boolean',
        ];
    }

    public function exchangeRatesFrom(): HasMany
    {
        return $this->hasMany(CurrencyExchangeRate::class, 'source_currency', 'code');
    }

    public function exchangeRatesTo(): HasMany
    {
        return $this->hasMany(CurrencyExchangeRate::class, 'destination_currency', 'code');
    }

    public function withdrawalConfigurations(): HasMany
    {
        return $this->hasMany(WithdrawalConfiguration::class, 'currency', 'code');
    }
}
