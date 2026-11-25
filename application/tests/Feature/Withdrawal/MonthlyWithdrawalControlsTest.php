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

test('withdrawal request validates minimum threshold and available balance', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $user = User::factory()->create();

    // Config: Min $100, Monthly Limit $10,000, Flat fee $5, Percentage 1%
    app(ConfigurationService::class)->updateWithdrawalConfiguration('USD', [
        'min_withdrawal_amount'    => 100.00,
        'monthly_withdrawal_limit' => 10000.00,
        'flat_fee'                 => 5.00,
        'percentage_fee_rate'      => 0.0100,
        'change_reason'            => 'Test policy',
    ], $admin);

    $action = app(RequestWithdrawalAction::class);

    // 1. Requesting below $100 minimum threshold
    expect(fn () => $action->execute(
        $user,
        'USD',
        50.00,
        PayoutMethod::BANK_WIRE,
        ['bank_name' => 'Bank A', 'account' => '1234']
    ))->toThrow(MinimumWithdrawalThresholdException::class);

    // 2. Requesting $500 when wallet balance is $0
    expect(fn () => $action->execute(
        $user,
        'USD',
        500.00,
        PayoutMethod::BANK_WIRE,
        ['bank_name' => 'Bank A', 'account' => '1234']
    ))->toThrow(InsufficientAvailableBalanceException::class);
});

test('withdrawal request validates monthly limit and immediately reserves funds in double-entry ledger', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $user = User::factory()->create();

    // Monthly limit $5,000, Min $100, Flat $10, 1%
    app(ConfigurationService::class)->updateWithdrawalConfiguration('USD', [
        'min_withdrawal_amount'    => 100.00,
        'monthly_withdrawal_limit' => 5000.00,
        'flat_fee'                 => 10.00,
        'percentage_fee_rate'      => 0.0100,
        'change_reason'            => 'Policy',
    ], $admin);

    $ledgerService = app(LedgerService::class);
    $cash = $ledgerService->getOrCreateSystemAccount('SYS-CASH-USD', 'Cash', AccountType::ASSET, 'USD');
    $wallet = $ledgerService->getOrCreateUserWallet($user, 'USD');

    // Fund user wallet with $6,000 USD
    $ledgerService->post('USD', 'Fund', [
        ['account' => $cash, 'direction' => PostingDirection::DEBIT, 'amount' => 6000.00],
        ['account' => $wallet, 'direction' => PostingDirection::CREDIT, 'amount' => 6000.00],
    ]);

    $action = app(RequestWithdrawalAction::class);

    // 1. Request $5,500 (exceeds $5,000 monthly limit)
    expect(fn () => $action->execute(
        $user,
        'USD',
        5500.00,
        PayoutMethod::BANK_WIRE,
        ['bank_name' => 'Bank A', 'account' => '1234']
    ))->toThrow(MonthlyWithdrawalLimitExceededException::class);

    // 2. Request $2,000 valid withdrawal
    // Fee: $10 flat + 1% ($20) = $30 fee, Net: $1,970
    $request = $action->execute(
        $user,
        'USD',
        2000.00,
        PayoutMethod::BANK_WIRE,
        ['bank_name' => 'Bank A', 'account' => '1234']
    );

    expect($request->status)->toBe(WithdrawalStatus::PENDING_REVIEW)
        ->and((float) $request->requested_amount)->toBe(2000.00)
        ->and((float) $request->fee_amount)->toBe(30.00)
        ->and((float) $request->net_payout_amount)->toBe(1970.00);

    // Verify wallet balance immediately decreased from $6,000 to $4,000 (locked in escrow!)
    expect($wallet->getBalance())->toBe(4000.00);
});

test('admin approval settles withdrawal and admin rejection refunds wallet balance in double-entry ledger', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $user = User::factory()->create();

    app(ConfigurationService::class)->updateWithdrawalConfiguration('USD', [
        'min_withdrawal_amount'    => 100.00,
        'monthly_withdrawal_limit' => 10000.00,
        'flat_fee'                 => 10.00,
        'percentage_fee_rate'      => 0.0100,
        'change_reason'            => 'Policy',
    ], $admin);

    $ledgerService = app(LedgerService::class);
    $cash = $ledgerService->getOrCreateSystemAccount('SYS-CASH-USD', 'Cash', AccountType::ASSET, 'USD');
    $wallet = $ledgerService->getOrCreateUserWallet($user, 'USD');

    // Fund user wallet with $2,000 USD
    $ledgerService->post('USD', 'Fund', [
        ['account' => $cash, 'direction' => PostingDirection::DEBIT, 'amount' => 2000.00],
        ['account' => $wallet, 'direction' => PostingDirection::CREDIT, 'amount' => 2000.00],
    ]);

    $requestAction = app(RequestWithdrawalAction::class);
    $reviewAction = app(ReviewWithdrawalAction::class);

    // Case 1: Rejection Refunds Wallet
    $req1 = $requestAction->execute($user, 'USD', 500.00, PayoutMethod::BANK_WIRE, ['bank' => 'X']);
    expect($wallet->getBalance())->toBe(1500.00); // $500 locked

    $reviewAction->execute($req1, false, $admin, 'Incorrect bank account number.');

    expect($req1->fresh()->status)->toBe(WithdrawalStatus::REJECTED)
        ->and($wallet->getBalance())->toBe(2000.00); // Fully refunded back to $2,000!

    // Case 2: Approval Settles Payout & Fee
    $req2 = $requestAction->execute($user, 'USD', 1000.00, PayoutMethod::BANK_WIRE, ['bank' => 'Y']);
    expect($wallet->getBalance())->toBe(1000.00); // $1000 locked

    $reviewAction->execute($req2, true, $admin, null, 'WIRE-TX-998877');

    expect($req2->fresh()->status)->toBe(WithdrawalStatus::COMPLETED)
        ->and($req2->fresh()->payout_reference)->toBe('WIRE-TX-998877')
        ->and($wallet->getBalance())->toBe(1000.00); // Settled permanently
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
