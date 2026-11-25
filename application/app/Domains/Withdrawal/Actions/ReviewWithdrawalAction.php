<?php

namespace App\Domains\Withdrawal\Actions;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Withdrawal\Enums\WithdrawalStatus;
use App\Domains\Withdrawal\Models\WithdrawalRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReviewWithdrawalAction
{
    public function __construct(
        protected LedgerService $ledgerService
    ) {}

    /**
     * Reviews, approves, or rejects a withdrawal request, executing double-entry settlement or refund.
     *
     * @param WithdrawalRequest $request
     * @param bool $approved
     * @param User $admin
     * @param string|null $rejectionReason
     * @param string|null $payoutReference
     * @return WithdrawalRequest
     */
    public function execute(
        WithdrawalRequest $request,
        bool $approved,
        User $admin,
        ?string $rejectionReason = null,
        ?string $payoutReference = null
    ): WithdrawalRequest {
        return DB::transaction(function () use ($request, $approved, $admin, $rejectionReason, $payoutReference) {
            $lockedRequest = WithdrawalRequest::lockForUpdate()->findOrFail($request->id);

            if ($lockedRequest->status !== WithdrawalStatus::PENDING_REVIEW) {
                return $lockedRequest; // Idempotency
            }

            $currency = $lockedRequest->currency;
            $requestedAmount = (float) $lockedRequest->requested_amount;
            $feeAmount = (float) $lockedRequest->fee_amount;
            $netPayout = (float) $lockedRequest->net_payout_amount;

            $pendingEscrow = $this->ledgerService->getOrCreateSystemAccount(
                "SYS-WITHDRAWAL-ESCROW-{$currency}",
                "Platform Pending Withdrawal Escrow ({$currency})",
                AccountType::LIABILITY,
                $currency
            );

            if ($approved) {
                // 1. Double-Entry Settlement:
                // Debit: Platform Pending Escrow Liability (cleared)
                // Credit: Platform Fee Revenue (if fee > 0)
                // Credit: Platform Cash/Bank Asset (net cash disbursed)
                $platformRevenue = $this->ledgerService->getOrCreateSystemAccount(
                    "SYS-WITHDRAWAL-REVENUE-{$currency}",
                    "Platform Withdrawal Fee Revenue ({$currency})",
                    AccountType::REVENUE,
                    $currency
                );

                $platformCash = $this->ledgerService->getOrCreateSystemAccount(
                    "SYS-CASH-{$currency}",
                    "Platform Operating Cash ({$currency})",
                    AccountType::ASSET,
                    $currency
                );

                $postings = [
                    ['account' => $pendingEscrow, 'direction' => PostingDirection::DEBIT, 'amount' => $requestedAmount],
                ];

                if ($feeAmount > 0.00) {
                    $postings[] = ['account' => $platformRevenue, 'direction' => PostingDirection::CREDIT, 'amount' => $feeAmount];
                }

                $postings[] = ['account' => $platformCash, 'direction' => PostingDirection::CREDIT, 'amount' => $netPayout];

                $settlementEntry = $this->ledgerService->post(
                    $currency,
                    "Withdrawal disbursement settlement for Req #{$lockedRequest->id}",
                    $postings,
                    WithdrawalRequest::class,
                    $lockedRequest->id,
                    $admin
                );

                $lockedRequest->update([
                    'status'                     => WithdrawalStatus::COMPLETED,
                    'reviewer_id'                => $admin->id,
                    'reviewed_at'                => now(),
                    'payout_reference'           => $payoutReference,
                    'ledger_settlement_entry_id' => $settlementEntry->id,
                ]);
            } else {
                // 2. Double-Entry Refund:
                // Debit: Platform Pending Escrow Liability (cleared)
                // Credit: User Available Wallet (refunded in full!)
                $userWallet = $this->ledgerService->getOrCreateUserWallet($lockedRequest->user, $currency);

                $refundEntry = $this->ledgerService->post(
                    $currency,
                    "Withdrawal rejection refund for Req #{$lockedRequest->id}",
                    [
                        ['account' => $pendingEscrow, 'direction' => PostingDirection::DEBIT, 'amount' => $requestedAmount],
                        ['account' => $userWallet, 'direction' => PostingDirection::CREDIT, 'amount' => $requestedAmount],
                    ],
                    WithdrawalRequest::class,
                    $lockedRequest->id,
                    $admin
                );

                $lockedRequest->update([
                    'status'                     => WithdrawalStatus::REJECTED,
                    'reviewer_id'                => $admin->id,
                    'reviewed_at'                => now(),
                    'rejection_reason'           => $rejectionReason,
                    'ledger_settlement_entry_id' => $refundEntry->id,
                ]);
            }

            AuditLog::create([
                'actor_id'    => $admin->id,
                'action'      => $approved ? 'withdrawal_approved' : 'withdrawal_rejected',
                'entity_type' => WithdrawalRequest::class,
                'entity_id'   => $lockedRequest->id,
                'old_values'  => ['status' => 'pending_review'],
                'new_values'  => ['status' => $lockedRequest->status->value, 'reason' => $rejectionReason],
                'ip_address'  => request()->ip(),
                'user_agent'  => request()->userAgent(),
                'created_at'  => now(),
            ]);

            return $lockedRequest;
        });
    }
}
