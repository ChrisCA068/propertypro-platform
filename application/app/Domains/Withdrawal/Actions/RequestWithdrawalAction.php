<?php

namespace App\Domains\Withdrawal\Actions;

use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Exceptions\CurrencyMismatchException;
use App\Domains\Financial\Models\LedgerAccount;
use App\Domains\Financial\Models\WithdrawalConfiguration;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Withdrawal\Enums\PayoutMethod;
use App\Domains\Withdrawal\Enums\WithdrawalStatus;
use App\Domains\Withdrawal\Exceptions\InsufficientAvailableBalanceException;
use App\Domains\Withdrawal\Exceptions\MinimumWithdrawalThresholdException;
use App\Domains\Withdrawal\Exceptions\MonthlyWithdrawalLimitExceededException;
use App\Domains\Withdrawal\Models\WithdrawalRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RequestWithdrawalAction
{
    public function __construct(
        protected LedgerService $ledgerService
    ) {}

    /**
     * Validates withdrawal request against active configuration limits,
     * immediately locks user funds in the double-entry ledger, and creates the pending request.
     *
     * @param User $user
     * @param string $currency
     * @param float $amount
     * @param PayoutMethod $payoutMethod
     * @param array<string, mixed> $payoutDetails
     * @return WithdrawalRequest
     * @throws MinimumWithdrawalThresholdException
     * @throws MonthlyWithdrawalLimitExceededException
     * @throws InsufficientAvailableBalanceException
     */
    public function execute(
        User $user,
        string $currency,
        float $amount,
        PayoutMethod $payoutMethod,
        array $payoutDetails
    ): WithdrawalRequest {
        $currencyCode = strtoupper($currency);
        if ($currencyCode !== 'NGN') {
            throw new CurrencyMismatchException("Withdrawals are supported exclusively in NGN.");
        }

        $amount = round($amount, 2);

        $config = WithdrawalConfiguration::getActiveForCurrency($currencyCode);
        if (! $config) {
            throw new MinimumWithdrawalThresholdException("Withdrawals are currently not configured for currency [{$currencyCode}].");
        }

        // 1. Minimum withdrawal threshold check
        if ($amount < (float) $config->min_withdrawal_amount) {
            throw new MinimumWithdrawalThresholdException(
                "Requested amount ({$amount} {$currencyCode}) is below the minimum threshold of {$config->min_withdrawal_amount} {$currencyCode}."
            );
        }

        return DB::transaction(function () use ($user, $currencyCode, $amount, $payoutMethod, $payoutDetails, $config) {
            // Serialize concurrent withdrawal attempts per user and wallet row
            $lockedUser = User::lockForUpdate()->findOrFail($user->id);

            // 2. Atomic monthly withdrawal volume check inside locked transaction
            $monthlySum = (float) WithdrawalRequest::where('user_id', $lockedUser->id)
                ->where('currency', $currencyCode)
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->whereNotIn('status', [WithdrawalStatus::REJECTED, WithdrawalStatus::CANCELLED])
                ->sum('requested_amount');

            if (($monthlySum + $amount) > (float) $config->monthly_withdrawal_limit) {
                $availableMonthly = max(0, (float) $config->monthly_withdrawal_limit - $monthlySum);
                throw new MonthlyWithdrawalLimitExceededException(
                    "Requested amount ({$amount}) exceeds remaining monthly withdrawal limit of " . number_format($availableMonthly, 2) . " {$currencyCode}."
                );
            }

            // 3. Available balance check with pessimistic wallet row lock
            $userWallet = $this->ledgerService->getOrCreateUserWallet($lockedUser, $currencyCode);
            $userWallet = LedgerAccount::lockForUpdate()->findOrFail($userWallet->id);
            $availableBalance = $userWallet->getBalance();

            if ($availableBalance < $amount) {
                throw new InsufficientAvailableBalanceException(
                    "Insufficient available balance. Available: " . number_format($availableBalance, 2) . " {$currencyCode}, Requested: {$amount} {$currencyCode}."
                );
            }

            // 4. Calculate fee
            $feeAmount = $config->calculateFee($amount);
            $netPayout = round($amount - $feeAmount, 2);

            // 5. Immediate Double-Entry Balance Reservation:
            // Debit User Wallet (Liability decreases: user funds are reserved)
            // Credit Platform Pending Escrow Account (Liability increases: held in trust pending approval)
            $pendingEscrow = $this->ledgerService->getOrCreateSystemAccount(
                "SYS-WITHDRAWAL-ESCROW-{$currencyCode}",
                "Platform Pending Withdrawal Escrow ({$currencyCode})",
                AccountType::LIABILITY,
                $currencyCode
            );

            $lockEntry = $this->ledgerService->post(
                $currencyCode,
                "Withdrawal balance reservation for {$user->name} ({$amount} {$currencyCode})",
                [
                    ['account' => $userWallet, 'direction' => PostingDirection::DEBIT, 'amount' => $amount],
                    ['account' => $pendingEscrow, 'direction' => PostingDirection::CREDIT, 'amount' => $amount],
                ],
                'WITHDRAWAL_LOCK',
                null,
                $user
            );

            // 6. Create Withdrawal Request
            return WithdrawalRequest::create([
                'uuid'                        => (string) Str::uuid(),
                'withdrawal_configuration_id' => $config->id,
                'user_id'                     => $user->id,
                'currency'                    => $currencyCode,
                'requested_amount'            => $amount,
                'flat_fee'                    => $config->flat_fee,
                'percentage_fee_rate'         => $config->percentage_fee_rate,
                'fee_amount'                  => $feeAmount,
                'net_payout_amount'           => $netPayout,
                'payout_method'               => $payoutMethod,
                'payout_details_encrypted'    => json_encode($payoutDetails),
                'status'                      => WithdrawalStatus::PENDING_REVIEW,
                'ledger_lock_entry_id'        => $lockEntry->id,
            ]);
        });
    }
}
