<?php

namespace App\Domains\Commission\Services;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Commission\Enums\CommissionStatus;
use App\Domains\Commission\Models\Commission;
use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Investment\Models\Investment;
use App\Domains\Referral\Models\ReferralRelationship;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CommissionCalculationService
{
    /**
     * Traverses the 3-generation referral genealogy and calculates commissions
     * strictly for approved agents according to the active versioned configuration.
     *
     * @param Investment $investment
     * @return Collection<int, Commission>
     */
    public function calculateForInvestment(Investment $investment): Collection
    {
        $config = CommissionConfiguration::getActive();

        if (! $config) {
            return collect(); // No active commission configuration published
        }

        return DB::transaction(function () use ($investment, $config) {
            $createdCommissions = collect();

            // Query closure table for Generation 1, 2, and 3 ancestors
            $ancestorRelationships = ReferralRelationship::where('descendant_id', $investment->user_id)
                ->whereIn('depth', [1, 2, 3])
                ->orderBy('depth', 'asc')
                ->get();

            foreach ($ancestorRelationships as $relationship) {
                $ancestor = User::with('agentProfile')->find($relationship->ancestor_id);

                if (! $ancestor) {
                    continue;
                }

                // Check 1: Beneficiary account must be active
                if ($ancestor->account_status !== AccountStatus::ACTIVE) {
                    continue;
                }

                // Check 2: Decision #2 - Only approved agents are eligible to earn commissions
                // Investors referring others do NOT earn commissions
                if (! $ancestor->hasRole('agent')) {
                    continue;
                }

                if ($ancestor->agentProfile?->agent_status !== AgentStatus::APPROVED) {
                    continue;
                }

                // Check 3: Determine generation split rate from active configuration
                $rate = match ($relationship->depth) {
                    1 => (float) $config->generation_1_percent,
                    2 => (float) $config->generation_2_percent,
                    3 => (float) $config->generation_3_percent,
                    default => 0.00,
                };

                if ($rate <= 0.00) {
                    continue;
                }

                $commissionAmount = round((float) $investment->total_amount * $rate, 2);
                $holdDays = (int) $config->holding_period_days;
                $holdUntil = now()->addDays($holdDays);

                $commission = Commission::create([
                    'uuid'                        => (string) Str::uuid(),
                    'commission_configuration_id' => $config->id,
                    'investment_id'               => $investment->id,
                    'beneficiary_id'              => $ancestor->id,
                    'investor_id'                 => $investment->user_id,
                    'generation_depth'            => $relationship->depth,
                    'currency'                    => $investment->currency,
                    'commission_rate_percent'     => $rate,
                    'base_amount'                 => $investment->total_amount,
                    'commission_amount'           => $commissionAmount,
                    'holding_period_days'         => $holdDays,
                    'hold_until'                  => $holdUntil,
                    'status'                      => CommissionStatus::PENDING_HOLD,
                ]);

                $createdCommissions->push($commission);
            }

            return $createdCommissions;
        });
    }
}
