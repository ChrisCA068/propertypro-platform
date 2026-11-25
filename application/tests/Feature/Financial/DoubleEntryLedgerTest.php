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

    $cashAsset = $ledgerService->getOrCreateSystemAccount('SYS-CASH-USD', 'Platform Cash USD', AccountType::ASSET, 'USD');
    $userWallet = $ledgerService->getOrCreateUserWallet($user, 'USD');

    // Deposit $1,000 USD into user wallet:
    // Debit Platform Cash (Asset +1000)
    // Credit User Wallet (Liability +1000)
    $entry = $ledgerService->post(
        'USD',
        'User wallet initial deposit',
        [
            ['account' => $cashAsset, 'direction' => PostingDirection::DEBIT, 'amount' => 1000.00],
            ['account' => $userWallet, 'direction' => PostingDirection::CREDIT, 'amount' => 1000.00],
        ]
    );

    expect($entry)->toBeInstanceOf(LedgerJournalEntry::class)
        ->and($entry->postings)->toHaveCount(2)
        ->and($cashAsset->getBalance())->toBe(1000.00)
        ->and($userWallet->getBalance())->toBe(1000.00);
});

test('unbalanced journal entry throws exception and does not mutate database', function () {
    $ledgerService = app(LedgerService::class);
    $user = User::factory()->create();

    $cashAsset = $ledgerService->getOrCreateSystemAccount('SYS-CASH-USD', 'Platform Cash USD', AccountType::ASSET, 'USD');
    $userWallet = $ledgerService->getOrCreateUserWallet($user, 'USD');

    // Unbalanced: Debit $1000, Credit $900
    expect(fn () => $ledgerService->post(
        'USD',
        'Unbalanced transaction test',
        [
            ['account' => $cashAsset, 'direction' => PostingDirection::DEBIT, 'amount' => 1000.00],
            ['account' => $userWallet, 'direction' => PostingDirection::CREDIT, 'amount' => 900.00],
        ]
    ))->toThrow(UnbalancedJournalEntryException::class);

    expect($cashAsset->getBalance())->toBe(0.00)
        ->and($userWallet->getBalance())->toBe(0.00)
        ->and(LedgerJournalEntry::count())->toBe(0);
});

test('posting to account with mismatched currency throws exception', function () {
    $ledgerService = app(LedgerService::class);
    $user = User::factory()->create();

    $usdCash = $ledgerService->getOrCreateSystemAccount('SYS-CASH-USD', 'Platform Cash USD', AccountType::ASSET, 'USD');
    $ngnWallet = $ledgerService->getOrCreateUserWallet($user, 'NGN');

    expect(fn () => $ledgerService->post(
        'USD',
        'Illegal cross-currency posting test',
        [
            ['account' => $usdCash, 'direction' => PostingDirection::DEBIT, 'amount' => 500.00],
            ['account' => $ngnWallet, 'direction' => PostingDirection::CREDIT, 'amount' => 500.00],
        ]
    ))->toThrow(CurrencyMismatchException::class);
});

test('posting to frozen or inactive account throws exception', function () {
    $ledgerService = app(LedgerService::class);
    $user = User::factory()->create();

    $cashAsset = $ledgerService->getOrCreateSystemAccount('SYS-CASH-USD', 'Platform Cash USD', AccountType::ASSET, 'USD');
    $frozenWallet = $ledgerService->getOrCreateUserWallet($user, 'USD');
    $frozenWallet->update(['status' => LedgerAccountStatus::FROZEN]);

    expect(fn () => $ledgerService->post(
        'USD',
        'Posting to frozen account test',
        [
            ['account' => $cashAsset, 'direction' => PostingDirection::DEBIT, 'amount' => 100.00],
            ['account' => $frozenWallet, 'direction' => PostingDirection::CREDIT, 'amount' => 100.00],
        ]
    ))->toThrow(InactiveLedgerAccountException::class);
});

test('multi-currency wallets maintain strict isolation and fx conversion executes balanced dual-leg transactions', function () {
    $ledgerService = app(LedgerService::class);
    $user = User::factory()->create();

    // User starts with $500 USD in their USD wallet
    $usdCash = $ledgerService->getOrCreateSystemAccount('SYS-CASH-USD', 'Platform Cash USD', AccountType::ASSET, 'USD');
    $usdWallet = $ledgerService->getOrCreateUserWallet($user, 'USD');
    $ngnWallet = $ledgerService->getOrCreateUserWallet($user, 'NGN');

    $ledgerService->post('USD', 'Fund USD Wallet', [
        ['account' => $usdCash, 'direction' => PostingDirection::DEBIT, 'amount' => 500.00],
        ['account' => $usdWallet, 'direction' => PostingDirection::CREDIT, 'amount' => 500.00],
    ]);

    expect($usdWallet->getBalance())->toBe(500.00)
        ->and($ngnWallet->getBalance())->toBe(0.00);

    // Convert $200 USD to NGN at rate 1500 = 300,000 NGN
    $fx = $ledgerService->executeFxConversion(
        $user,
        'USD',
        'NGN',
        200.00,
        300000.00,
        1500.00000000
    );

    expect($fx->source_amount)->toBe('200.00')
        ->and($fx->destination_amount)->toBe('300000.00')
        ->and($usdWallet->getBalance())->toBe(300.00) // $500 - $200 = $300
        ->and($ngnWallet->getBalance())->toBe(300000.00); // 300,000 NGN
});
