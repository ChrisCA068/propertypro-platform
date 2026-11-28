<?php

use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\LedgerAccountStatus;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Exceptions\CurrencyMismatchException;
use App\Domains\Financial\Exceptions\InactiveLedgerAccountException;
use App\Domains\Financial\Exceptions\UnbalancedJournalEntryException;
use App\Domains\Financial\Models\LedgerAccount;
use App\Domains\Financial\Models\LedgerJournalEntry;
use App\Domains\Financial\Services\LedgerService;
use App\Models\User;
use Database\Seeders\CurrencySeeder;

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
});

test('balanced journal entry successfully posts and updates account balances', function () {
    $ledgerService = app(LedgerService::class);
    $user = User::factory()->create();

    $cashAsset = $ledgerService->getOrCreateSystemAccount('SYS-CASH-NGN', 'Platform Cash NGN', AccountType::ASSET, 'NGN');
    $userWallet = $ledgerService->getOrCreateUserWallet($user, 'NGN');

    // Deposit 100,000 NGN into user wallet:
    // Debit Platform Cash (Asset +100000)
    // Credit User Wallet (Liability +100000)
    $entry = $ledgerService->post(
        'NGN',
        'User wallet initial deposit',
        [
            ['account' => $cashAsset, 'direction' => PostingDirection::DEBIT, 'amount' => 100000.00],
            ['account' => $userWallet, 'direction' => PostingDirection::CREDIT, 'amount' => 100000.00],
        ]
    );

    expect($entry)->toBeInstanceOf(LedgerJournalEntry::class)
        ->and($entry->postings)->toHaveCount(2)
        ->and($cashAsset->getBalance())->toBe(100000.00)
        ->and($userWallet->getBalance())->toBe(100000.00);
});

test('unbalanced journal entry throws exception and does not mutate database', function () {
    $ledgerService = app(LedgerService::class);
    $user = User::factory()->create();

    $cashAsset = $ledgerService->getOrCreateSystemAccount('SYS-CASH-NGN', 'Platform Cash NGN', AccountType::ASSET, 'NGN');
    $userWallet = $ledgerService->getOrCreateUserWallet($user, 'NGN');

    // Unbalanced: Debit 100000, Credit 90000
    expect(fn () => $ledgerService->post(
        'NGN',
        'Unbalanced transaction test',
        [
            ['account' => $cashAsset, 'direction' => PostingDirection::DEBIT, 'amount' => 100000.00],
            ['account' => $userWallet, 'direction' => PostingDirection::CREDIT, 'amount' => 90000.00],
        ]
    ))->toThrow(UnbalancedJournalEntryException::class);

    expect($cashAsset->getBalance())->toBe(0.00)
        ->and($userWallet->getBalance())->toBe(0.00)
        ->and(LedgerJournalEntry::count())->toBe(0);
});

test('non-ngn accounts, postings, and fx conversions are rejected', function () {
    $ledgerService = app(LedgerService::class);
    $user = User::factory()->create();

    expect(fn () => $ledgerService->getOrCreateSystemAccount('SYS-CASH-USD', 'Platform Cash USD', AccountType::ASSET, 'USD'))
        ->toThrow(CurrencyMismatchException::class);

    expect(fn () => $ledgerService->getOrCreateUserWallet($user, 'GBP'))
        ->toThrow(CurrencyMismatchException::class);

    $ngnCash = $ledgerService->getOrCreateSystemAccount('SYS-CASH-NGN', 'Platform Cash NGN', AccountType::ASSET, 'NGN');
    $ngnWallet = $ledgerService->getOrCreateUserWallet($user, 'NGN');

    expect(fn () => $ledgerService->post(
        'USD',
        'Disallowed non-NGN posting test',
        [
            ['account' => $ngnCash, 'direction' => PostingDirection::DEBIT, 'amount' => 50000.00],
            ['account' => $ngnWallet, 'direction' => PostingDirection::CREDIT, 'amount' => 50000.00],
        ]
    ))->toThrow(CurrencyMismatchException::class);

    expect(fn () => $ledgerService->executeFxConversion($user, 'USD', 'NGN', 200.00, 300000.00, 1500.0))
        ->toThrow(CurrencyMismatchException::class);
});

test('posting to frozen or inactive account throws exception', function () {
    $ledgerService = app(LedgerService::class);
    $user = User::factory()->create();

    $cashAsset = $ledgerService->getOrCreateSystemAccount('SYS-CASH-NGN', 'Platform Cash NGN', AccountType::ASSET, 'NGN');
    $frozenWallet = $ledgerService->getOrCreateUserWallet($user, 'NGN');
    $frozenWallet->update(['status' => LedgerAccountStatus::FROZEN]);

    expect(fn () => $ledgerService->post(
        'NGN',
        'Posting to frozen account test',
        [
            ['account' => $cashAsset, 'direction' => PostingDirection::DEBIT, 'amount' => 10000.00],
            ['account' => $frozenWallet, 'direction' => PostingDirection::CREDIT, 'amount' => 10000.00],
        ]
    ))->toThrow(InactiveLedgerAccountException::class);
});
