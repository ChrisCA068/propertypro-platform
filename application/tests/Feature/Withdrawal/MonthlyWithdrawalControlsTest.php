<?php

use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Models\WithdrawalConfiguration;
use App\Domains\Financial\Services\ConfigurationService;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\Withdrawal\Actions\RequestWithdrawalAction;
use App\Domains\Withdrawal\Actions\ReviewWithdrawalAction;
use App\Domains\Withdrawal\Enums\PayoutMethod;
use App\Domains\Withdrawal\Enums\WithdrawalStatus;
use App\Domains\Withdrawal\Exceptions\InsufficientAvailableBalanceException;
use App\Domains\Withdrawal\Exceptions\MinimumWithdrawalThresholdException;
use App\Domains\Withdrawal\Exceptions\MonthlyWithdrawalLimitExceededException;
use App\Domains\Withdrawal\Models\WithdrawalRequest;
use App\Models\User;
use Database\Seeders\CurrencySeeder;

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
});

test('withdrawal request validates minimum threshold, ngn-only currency, and available balance', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $user = User::factory()->create();

    // Config: Min 10,000 NGN, Monthly Limit 1,000,000 NGN, Flat fee 500 NGN, Percentage 1%
    app(ConfigurationService::class)->updateWithdrawalConfiguration('NGN', [
        'min_withdrawal_amount'    => 10000.00,
        'monthly_withdrawal_limit' => 1000000.00,
        'flat_fee'                 => 500.00,
        'percentage_fee_rate'      => 0.0100,
        'change_reason'            => 'Test NGN policy',
    ], $admin);

    $action = app(RequestWithdrawalAction::class);

    // 1. Requesting non-NGN withdrawal is rejected
    expect(fn () => $action->execute(
        $user,
        'USD',
        500.00,
        PayoutMethod::BANK_WIRE,
        ['bank_name' => 'Bank A', 'account' => '1234']
    ))->toThrow(\App\Domains\Financial\Exceptions\CurrencyMismatchException::class);

    // 2. Requesting below 10,000 NGN minimum threshold
    expect(fn () => $action->execute(
        $user,
        'NGN',
        5000.00,
        PayoutMethod::BANK_WIRE,
        ['bank_name' => 'Bank A', 'account' => '1234']
    ))->toThrow(MinimumWithdrawalThresholdException::class);

    // 3. Requesting 50,000 NGN when wallet balance is 0 NGN
    expect(fn () => $action->execute(
        $user,
        'NGN',
        50000.00,
        PayoutMethod::BANK_WIRE,
        ['bank_name' => 'Bank A', 'account' => '1234']
    ))->toThrow(InsufficientAvailableBalanceException::class);
});

test('withdrawal request validates monthly limit and immediately reserves funds in double-entry ledger', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $user = User::factory()->create();

    // Monthly limit 500,000 NGN, Min 10,000 NGN, Flat 1,000 NGN, 1%
    app(ConfigurationService::class)->updateWithdrawalConfiguration('NGN', [
        'min_withdrawal_amount'    => 10000.00,
        'monthly_withdrawal_limit' => 500000.00,
        'flat_fee'                 => 1000.00,
        'percentage_fee_rate'      => 0.0100,
        'change_reason'            => 'Policy',
    ], $admin);

    $ledgerService = app(LedgerService::class);
    $cash = $ledgerService->getOrCreateSystemAccount('SYS-CASH-NGN', 'Cash', AccountType::ASSET, 'NGN');
    $wallet = $ledgerService->getOrCreateUserWallet($user, 'NGN');

    // Fund user wallet with 600,000 NGN
    $ledgerService->post('NGN', 'Fund', [
        ['account' => $cash, 'direction' => PostingDirection::DEBIT, 'amount' => 600000.00],
        ['account' => $wallet, 'direction' => PostingDirection::CREDIT, 'amount' => 600000.00],
    ]);

    $action = app(RequestWithdrawalAction::class);

    // 1. Request 550,000 NGN (exceeds 500,000 NGN monthly limit)
    expect(fn () => $action->execute(
        $user,
        'NGN',
        550000.00,
        PayoutMethod::BANK_WIRE,
        ['bank_name' => 'Bank A', 'account' => '1234']
    ))->toThrow(MonthlyWithdrawalLimitExceededException::class);

    // 2. Request 200,000 NGN valid withdrawal
    // Fee: 1,000 flat + 1% (2,000) = 3,000 fee, Net: 197,000
    $request = $action->execute(
        $user,
        'NGN',
        200000.00,
        PayoutMethod::BANK_WIRE,
        ['bank_name' => 'Bank A', 'account' => '1234']
    );

    expect($request->status)->toBe(WithdrawalStatus::PENDING_REVIEW)
        ->and((float) $request->requested_amount)->toBe(200000.00)
        ->and((float) $request->fee_amount)->toBe(3000.00)
        ->and((float) $request->net_payout_amount)->toBe(197000.00);

    // Verify wallet balance immediately decreased from 600,000 to 400,000 (locked in escrow!)
    expect($wallet->getBalance())->toBe(400000.00);
});

test('admin approval settles withdrawal and admin rejection refunds wallet balance in double-entry ledger', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $user = User::factory()->create();

    app(ConfigurationService::class)->updateWithdrawalConfiguration('NGN', [
        'min_withdrawal_amount'    => 10000.00,
        'monthly_withdrawal_limit' => 1000000.00,
        'flat_fee'                 => 500.00,
        'percentage_fee_rate'      => 0.0100,
        'change_reason'            => 'Policy',
    ], $admin);

    $ledgerService = app(LedgerService::class);
    $cash = $ledgerService->getOrCreateSystemAccount('SYS-CASH-NGN', 'Cash', AccountType::ASSET, 'NGN');
    $wallet = $ledgerService->getOrCreateUserWallet($user, 'NGN');

    // Fund user wallet with 200,000 NGN
    $ledgerService->post('NGN', 'Fund', [
        ['account' => $cash, 'direction' => PostingDirection::DEBIT, 'amount' => 200000.00],
        ['account' => $wallet, 'direction' => PostingDirection::CREDIT, 'amount' => 200000.00],
    ]);

    $requestAction = app(RequestWithdrawalAction::class);
    $reviewAction = app(ReviewWithdrawalAction::class);

    // Case 1: Rejection Refunds Wallet
    $req1 = $requestAction->execute($user, 'NGN', 50000.00, PayoutMethod::BANK_WIRE, ['bank' => 'X']);
    expect($wallet->getBalance())->toBe(150000.00); // 50,000 locked

    $reviewAction->execute($req1, false, $admin, 'Incorrect bank account number.');

    expect($req1->fresh()->status)->toBe(WithdrawalStatus::REJECTED)
        ->and($wallet->getBalance())->toBe(200000.00); // Fully refunded back to 200,000!

    // Case 2: Approval Settles Payout & Fee
    $req2 = $requestAction->execute($user, 'NGN', 100000.00, PayoutMethod::BANK_WIRE, ['bank' => 'Y']);
    expect($wallet->getBalance())->toBe(100000.00); // 100,000 locked

    $reviewAction->execute($req2, true, $admin, null, 'WIRE-TX-998877');

    expect($req2->fresh()->status)->toBe(WithdrawalStatus::COMPLETED)
        ->and($req2->fresh()->payout_reference)->toBe('WIRE-TX-998877')
        ->and($wallet->getBalance())->toBe(100000.00); // Settled permanently
});

test('ngn withdrawal enforces minimum threshold of 10,000 ngn', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $user = User::factory()->create();

    app(ConfigurationService::class)->updateWithdrawalConfiguration('NGN', [
        'min_withdrawal_amount'    => 10000.00,
        'monthly_withdrawal_limit' => 5000000.00,
        'flat_fee'                 => 100.00,
        'percentage_fee_rate'      => 0.0100,
        'change_reason'            => 'NGN Policy',
    ], $admin);

    $action = app(RequestWithdrawalAction::class);

    // Requesting 9,999 NGN must throw MinimumWithdrawalThresholdException
    expect(fn () => $action->execute(
        $user,
        'NGN',
        9999.00,
        PayoutMethod::BANK_WIRE,
        ['bank_name' => 'First Bank', 'account' => '0123456789']
    ))->toThrow(MinimumWithdrawalThresholdException::class);
});
