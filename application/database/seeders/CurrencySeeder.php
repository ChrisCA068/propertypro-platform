<?php

namespace Database\Seeders;

use App\Domains\Financial\Models\Currency;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $currencies = [
            [
                'code'                 => 'USD',
                'name'                 => 'United States Dollar',
                'symbol'               => '$',
                'decimal_places'       => 2,
                'is_enabled'           => true,
                'is_default_reporting' => false,
            ],
            [
                'code'                 => 'NGN',
                'name'                 => 'Nigerian Naira',
                'symbol'               => '₦',
                'decimal_places'       => 2,
                'is_enabled'           => true,
                'is_default_reporting' => true,
            ],
            [
                'code'                 => 'GBP',
                'name'                 => 'British Pound Sterling',
                'symbol'               => '£',
                'decimal_places'       => 2,
                'is_enabled'           => true,
                'is_default_reporting' => false,
            ],
            [
                'code'                 => 'EUR',
                'name'                 => 'Euro',
                'symbol'               => '€',
                'decimal_places'       => 2,
                'is_enabled'           => true,
                'is_default_reporting' => false,
            ],
        ];

        foreach ($currencies as $curr) {
            Currency::firstOrCreate(['code' => $curr['code']], $curr);
        }
    }
}
