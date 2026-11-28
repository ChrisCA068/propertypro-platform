<?php

namespace App\Domains\Financial\Services;

use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\LedgerAccountStatus;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Exceptions\CurrencyMismatchException;
use App\Domains\Financial\Exceptions\InactiveLedgerAccountException;
use App\Domains\Financial\Exceptions\UnbalancedJournalEntryException;
use App\Domains\Financial\Models\ForeignExchangeConversion;
use App\Domains\Financial\Models\LedgerAccount;
use App\Domains\Financial\Models\LedgerJournalEntry;
use App\Domains\Financial\Models\LedgerPosting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LedgerService
{
    /**
     * Assert that the supplied currency code matches the sole supported platform currency (NGN).
     *
     * @throws CurrencyMismatchException
     */
    protected function assertNgnOnly(string $currency): string
    {
        $currencyCode = strtoupper($currency);
        if ($currencyCode !== 'NGN') {
            throw new CurrencyMismatchException(
                "Currency [{$currencyCode}] is not supported. PropertyPro operates exclusively in NGN."
            );
        }

        return $currencyCode;
    }

    /**
     * Create a new ledger account.
     */
    public function createAccount(
        string $accountNumber,
        string $name,
        AccountType $type,
        string $currency,
        ?User $user = null
    ): LedgerAccount {
        $currencyCode = $this->assertNgnOnly($currency);

        return LedgerAccount::create([
            'uuid'           => (string) Str::uuid(),
            'account_number' => $accountNumber,
            'name'           => $name,
            'type'           => $type,
            'currency'       => $currencyCode,
            'user_id'        => $user?->id,
            'status'         => LedgerAccountStatus::ACTIVE,
        ]);
    }

    /**
     * Get or create a user wallet account for a specific currency (Liability type: platform owes user).
     */
    public function getOrCreateUserWallet(User $user, string $currency): LedgerAccount
    {
        $currencyCode = $this->assertNgnOnly($currency);
        $accountNumber = "WALLET-U{$user->id}-{$currencyCode}";

        return LedgerAccount::firstOrCreate(
            ['account_number' => $accountNumber],
            [
                'uuid'     => (string) Str::uuid(),
                'name'     => "User Wallet: {$user->name} ({$currencyCode})",
                'type'     => AccountType::LIABILITY,
                'currency' => $currencyCode,
                'user_id'  => $user->id,
                'status'   => LedgerAccountStatus::ACTIVE,
            ]
        );
    }

    /**
     * Get or create a platform system account.
     */
    public function getOrCreateSystemAccount(
        string $accountNumber,
        string $name,
        AccountType $type,
        string $currency
    ): LedgerAccount {
        $currencyCode = $this->assertNgnOnly($currency);

        return LedgerAccount::firstOrCreate(
            ['account_number' => $accountNumber],
            [
                'uuid'     => (string) Str::uuid(),
                'name'     => $name,
                'type'     => $type,
                'currency' => $currencyCode,
                'user_id'  => null,
                'status'   => LedgerAccountStatus::ACTIVE,
            ]
        );
    }

    /**
     * Post a balanced journal entry in a single currency.
     *
     * @param string $currency
     * @param string $description
     * @param array<array{
     *     account: LedgerAccount|int,
     *     direction: PostingDirection|string,
     *     amount: float|int|string
     * }> $postings
     * @param string|null $referenceType
     * @param int|null $referenceId
     * @param User|null $createdBy
     * @return LedgerJournalEntry
     * @throws CurrencyMismatchException
     * @throws InactiveLedgerAccountException
     * @throws UnbalancedJournalEntryException
     */
    public function post(
        string $currency,
        string $description,
        array $postings,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?User $createdBy = null
    ): LedgerJournalEntry {
        $currencyCode = $this->assertNgnOnly($currency);

        if (count($postings) < 2) {
            throw new UnbalancedJournalEntryException("A journal entry requires at least 2 postings (debit and credit).");
        }

        return DB::transaction(function () use ($currencyCode, $description, $postings, $referenceType, $referenceId, $createdBy) {
            $totalDebit = 0.00;
            $totalCredit = 0.00;
            $resolvedPostings = [];

            foreach ($postings as $item) {
                $accountId = $item['account'] instanceof LedgerAccount
                    ? $item['account']->id
                    : $item['account'];
                $account = LedgerAccount::lockForUpdate()->findOrFail($accountId);

                if (strtoupper($account->currency) !== $currencyCode) {
                    throw new CurrencyMismatchException(
                        "Account {$account->account_number} currency ({$account->currency}) does not match journal currency ({$currencyCode})."
                    );
                }

                if ($account->status !== LedgerAccountStatus::ACTIVE) {
                    throw new InactiveLedgerAccountException(
                        "Cannot post to inactive or frozen account {$account->account_number}."
                    );
                }

                $direction = $item['direction'] instanceof PostingDirection
                    ? $item['direction']
                    : PostingDirection::from(strtolower((string)$item['direction']));

                $amount = round((float) $item['amount'], 2);

                if ($amount <= 0.00) {
                    throw new UnbalancedJournalEntryException("Posting amount must be greater than zero.");
                }

                if ($direction === PostingDirection::DEBIT) {
                    $totalDebit += $amount;
                } else {
                    $totalCredit += $amount;
                }

                $resolvedPostings[] = [
                    'account_id' => $account->id,
                    'direction'  => $direction,
                    'amount'     => $amount,
                ];
            }

            // Verify strict zero-sum double-entry invariant
            if (round($totalDebit, 2) !== round($totalCredit, 2)) {
                throw new UnbalancedJournalEntryException(
                    "Unbalanced journal entry: Total debits (" . number_format($totalDebit, 2) . ") must equal total credits (" . number_format($totalCredit, 2) . ")."
                );
            }

            // Create Journal Header
            $entry = LedgerJournalEntry::create([
                'uuid'           => (string) Str::uuid(),
                'entry_number'   => 'JE-' . date('Ymd') . '-' . strtoupper(Str::random(8)),
                'currency'       => $currencyCode,
                'reference_type' => $referenceType,
                'reference_id'   => $referenceId,
                'description'    => $description,
                'posted_at'      => now(),
                'created_by_id'  => $createdBy?->id,
            ]);

            // Create Postings
            foreach ($resolvedPostings as $p) {
                LedgerPosting::create([
                    'journal_entry_id'  => $entry->id,
                    'ledger_account_id' => $p['account_id'],
                    'direction'         => $p['direction'],
                    'amount'            => $p['amount'],
                    'currency'          => $currencyCode,
                ]);
            }

            return $entry;
        });
    }

    /**
     * Get the real-time calculated balance of an account.
     */
    public function getAccountBalance(LedgerAccount $account): float
    {
        return $account->getBalance();
    }

    /**
     * Execute an explicit Foreign Exchange (FX) conversion transaction across two currencies.
     */
    public function executeFxConversion(
        User $user,
        string $sourceCurrency,
        string $destinationCurrency,
        float $sourceAmount,
        float $destinationAmount,
        float $exchangeRate,
        float $feeAmount = 0.00,
        ?User $actor = null
    ): ForeignExchangeConversion {
        $src = $this->assertNgnOnly($sourceCurrency);
        $dst = $this->assertNgnOnly($destinationCurrency);

        throw new CurrencyMismatchException(
            "Foreign exchange conversion ({$src} -> {$dst}) is disabled; PropertyPro operates exclusively in NGN."
        );

        return DB::transaction(function () use ($user, $src, $dst, $sourceAmount, $destinationAmount, $exchangeRate, $feeAmount, $actor) {
            $userSrcWallet = $this->getOrCreateUserWallet($user, $src);
            $userDstWallet = $this->getOrCreateUserWallet($user, $dst);

            $platformSrcHolding = $this->getOrCreateSystemAccount(
                "SYS-FX-CLEARING-{$src}",
                "Platform FX Clearing ({$src})",
                AccountType::ASSET,
                $src
            );

            $platformDstHolding = $this->getOrCreateSystemAccount(
                "SYS-FX-CLEARING-{$dst}",
                "Platform FX Clearing ({$dst})",
                AccountType::ASSET,
                $dst
            );

            // Leg 1: Source Currency deduction
            $srcEntry = $this->post(
                $src,
                "FX Conversion debit: {$sourceAmount} {$src} to {$destinationAmount} {$dst}",
                [
                    ['account' => $userSrcWallet, 'direction' => PostingDirection::DEBIT, 'amount' => $sourceAmount],
                    ['account' => $platformSrcHolding, 'direction' => PostingDirection::CREDIT, 'amount' => $sourceAmount],
                ],
                'FX_CONVERSION',
                null,
                $actor
            );

            // Leg 2: Destination Currency credit
            $dstEntry = $this->post(
                $dst,
                "FX Conversion credit: {$destinationAmount} {$dst} from {$sourceAmount} {$src}",
                [
                    ['account' => $platformDstHolding, 'direction' => PostingDirection::DEBIT, 'amount' => $destinationAmount],
                    ['account' => $userDstWallet, 'direction' => PostingDirection::CREDIT, 'amount' => $destinationAmount],
                ],
                'FX_CONVERSION',
                null,
                $actor
            );

            return ForeignExchangeConversion::create([
                'uuid'                         => (string) Str::uuid(),
                'user_id'                      => $user->id,
                'source_currency'              => $src,
                'destination_currency'         => $dst,
                'source_amount'                => $sourceAmount,
                'destination_amount'           => $destinationAmount,
                'exchange_rate'                => $exchangeRate,
                'fee_amount'                   => $feeAmount,
                'source_journal_entry_id'      => $srcEntry->id,
                'destination_journal_entry_id' => $dstEntry->id,
                'converted_at'                 => now(),
            ]);
        });
    }
}
