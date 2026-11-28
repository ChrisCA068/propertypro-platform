<?php

namespace App\Domains\Financial\Services;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Financial\Exceptions\CommissionPoolExceededException;
use App\Domains\Financial\Exceptions\CurrencyMismatchException;
use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Financial\Models\WithdrawalConfiguration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConfigurationService
{
    /**
     * Publishes a new versioned commission configuration atomically.
     *
     * @param array{
     *     name: string,
     *     generation_1_percent: float,
     *     generation_2_percent: float,
     *     generation_3_percent: float,
     *     max_total_pool_percent?: float,
     *     holding_period_days: int,
     *     change_reason: string,
     * } $data
     * @param User $admin
     * @return CommissionConfiguration
     * @throws CommissionPoolExceededException
     */
    public function updateCommissionConfiguration(array $data, User $admin): CommissionConfiguration
    {
        $maxPool = (float) ($data['max_total_pool_percent'] ?? 0.1500);
        $totalAllocated = (float) ($data['generation_1_percent'] + $data['generation_2_percent'] + $data['generation_3_percent']);

        if (round($totalAllocated, 4) > round($maxPool, 4)) {
            throw new CommissionPoolExceededException(
                "Total allocated commission (" . round($totalAllocated * 100, 2) . "%) exceeds the safety pool maximum (" . round($maxPool * 100, 2) . "%)."
            );
        }

        return DB::transaction(function () use ($data, $admin, $maxPool) {
            $currentActive = CommissionConfiguration::where('is_active', true)->lockForUpdate()->first();
            $nextVersion = $currentActive ? $currentActive->version + 1 : 1;

            if ($currentActive) {
                $currentActive->update([
                    'is_active'    => false,
                    'effective_to' => now(),
                ]);
            }

            $newConfig = CommissionConfiguration::create([
                'uuid'                   => (string) Str::uuid(),
                'version'                => $nextVersion,
                'name'                   => $data['name'],
                'generation_1_percent'   => $data['generation_1_percent'],
                'generation_2_percent'   => $data['generation_2_percent'],
                'generation_3_percent'   => $data['generation_3_percent'],
                'max_total_pool_percent' => $maxPool,
                'holding_period_days'    => $data['holding_period_days'],
                'effective_from'         => now(),
                'effective_to'           => null,
                'is_active'              => true,
                'change_reason'          => $data['change_reason'],
                'created_by_id'          => $admin->id,
            ]);

            AuditLog::create([
                'actor_id'      => $admin->id,
                'action'        => 'commission_configuration_updated',
                'entity_type'   => CommissionConfiguration::class,
                'entity_id'     => $newConfig->id,
                'old_values'    => $currentActive ? $currentActive->only([
                    'version', 'generation_1_percent', 'generation_2_percent', 'generation_3_percent', 'holding_period_days'
                ]) : null,
                'new_values'    => $newConfig->only([
                    'version', 'generation_1_percent', 'generation_2_percent', 'generation_3_percent', 'holding_period_days'
                ]),
                'ip_address'    => request()->ip(),
                'user_agent'    => request()->userAgent(),
                'created_at'    => now(),
            ]);

            return $newConfig;
        });
    }

    /**
     * Publishes a new versioned withdrawal configuration for a specific currency.
     *
     * @param string $currency
     * @param array{
     *     min_withdrawal_amount: float,
     *     monthly_withdrawal_limit: float,
     *     flat_fee?: float,
     *     percentage_fee_rate?: float,
     *     change_reason: string,
     * } $data
     * @param User $admin
     * @return WithdrawalConfiguration
     */
    public function updateWithdrawalConfiguration(string $currency, array $data, User $admin): WithdrawalConfiguration
    {
        $currencyCode = strtoupper($currency);
        if ($currencyCode !== 'NGN') {
            throw new CurrencyMismatchException("Only NGN withdrawal configurations are permitted.");
        }

        return DB::transaction(function () use ($currencyCode, $data, $admin) {
            $currentActive = WithdrawalConfiguration::where('currency', $currencyCode)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            $nextVersion = $currentActive ? $currentActive->version + 1 : 1;

            if ($currentActive) {
                $currentActive->update([
                    'is_active'    => false,
                    'effective_to' => now(),
                ]);
            }

            $newConfig = WithdrawalConfiguration::create([
                'uuid'                     => (string) Str::uuid(),
                'currency'                 => $currencyCode,
                'version'                  => $nextVersion,
                'min_withdrawal_amount'    => $data['min_withdrawal_amount'],
                'monthly_withdrawal_limit' => $data['monthly_withdrawal_limit'],
                'flat_fee'                 => $data['flat_fee'] ?? 0.00,
                'percentage_fee_rate'      => $data['percentage_fee_rate'] ?? 0.0000,
                'effective_from'           => now(),
                'effective_to'             => null,
                'is_active'                => true,
                'change_reason'            => $data['change_reason'],
                'created_by_id'            => $admin->id,
            ]);

            AuditLog::create([
                'actor_id'      => $admin->id,
                'action'        => 'withdrawal_configuration_updated',
                'entity_type'   => WithdrawalConfiguration::class,
                'entity_id'     => $newConfig->id,
                'old_values'    => $currentActive ? $currentActive->only([
                    'currency', 'version', 'min_withdrawal_amount', 'monthly_withdrawal_limit', 'flat_fee', 'percentage_fee_rate'
                ]) : null,
                'new_values'    => $newConfig->only([
                    'currency', 'version', 'min_withdrawal_amount', 'monthly_withdrawal_limit', 'flat_fee', 'percentage_fee_rate'
                ]),
                'ip_address'    => request()->ip(),
                'user_agent'    => request()->userAgent(),
                'created_at'    => now(),
            ]);

            return $newConfig;
        });
    }
}
