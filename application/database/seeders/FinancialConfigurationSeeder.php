<?php

namespace Database\Seeders;

use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Financial\Models\WithdrawalConfiguration;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class FinancialConfigurationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $admin = User::role('super_admin')->first() ?? User::first();

        if (! $admin) {
            return;
        }

        // 1. Initial Default Commission Configuration
        if (CommissionConfiguration::count() === 0) {
            CommissionConfiguration::create([
                'uuid'                   => (string) Str::uuid(),
                'version'                => 1,
                'name'                   => 'Default 3-Tier Affiliate Commission Plan',
                'generation_1_percent'   => 0.0500, // 5.00%
                'generation_2_percent'   => 0.0300, // 3.00%
                'generation_3_percent'   => 0.0100, // 1.00%
                'max_total_pool_percent' => 0.1500, // 15.00%
                'holding_period_days'    => 30,     // 30 days
                'effective_from'         => now()->subDay(),
                'effective_to'           => null,
                'is_active'              => true,
                'change_reason'          => 'Initial system bootstrap configuration.',
                'created_by_id'          => $admin->id,
            ]);
        }

        // 2. Initial Withdrawal Configurations for USD and NGN
        if (WithdrawalConfiguration::count() === 0) {
            // USD
            WithdrawalConfiguration::create([
                'uuid'                     => (string) Str::uuid(),
                'currency'                 => 'USD',
                'version'                  => 1,
                'min_withdrawal_amount'    => 50.00,
                'monthly_withdrawal_limit' => 50000.00,
                'flat_fee'                 => 10.00,
                'percentage_fee_rate'      => 0.0100, // 1.00%
                'effective_from'           => now()->subDay(),
                'effective_to'             => null,
                'is_active'                => true,
                'change_reason'            => 'Initial USD withdrawal policy bootstrap.',
                'created_by_id'            => $admin->id,
            ]);

            // NGN
            WithdrawalConfiguration::create([
                'uuid'                     => (string) Str::uuid(),
                'currency'                 => 'NGN',
                'version'                  => 1,
                'min_withdrawal_amount'    => 10000.00, // NGN 10,000 confirmed
                'monthly_withdrawal_limit' => 50000000.00,
                'flat_fee'                 => 500.00,
                'percentage_fee_rate'      => 0.0100, // 1.00%
                'effective_from'           => now()->subDay(),
                'effective_to'             => null,
                'is_active'                => true,
                'change_reason'            => 'Initial NGN withdrawal policy bootstrap.',
                'created_by_id'            => $admin->id,
            ]);
        }
    }
}
