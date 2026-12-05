<?php

use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Financial\Enums\AccountType;
use App\Domains\Financial\Enums\PostingDirection;
use App\Domains\Financial\Services\LedgerService;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CurrencySeeder::class);
});

test('investor transaction explorer paginates and filters own ledger postings with strict tenant isolation', function () {
    $investorA = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investorA->assignRole('investor');
    KycProfile::create([
        'user_id'    => $investorA->id,
        'kyc_status' => KycStatus::APPROVED,
        'first_name' => 'Alpha',
        'last_name'  => 'Investor',
        'bvn'        => '12345678901',
    ]);

    $investorB = User::factory()->create([
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $investorB->assignRole('investor');
    KycProfile::create([
        'user_id'    => $investorB->id,
        'kyc_status' => KycStatus::APPROVED,
        'first_name' => 'Beta',
        'last_name'  => 'Investor',
        'bvn'        => '12345678902',
    ]);

    $ledger = app(LedgerService::class);
    $platformCash = $ledger->getOrCreateSystemAccount('SYS-CASH-NGN', 'Platform Cash Reserve NGN', AccountType::ASSET, 'NGN');
    $walletA = $ledger->getOrCreateUserWallet($investorA, 'NGN');
    $walletB = $ledger->getOrCreateUserWallet($investorB, 'NGN');

    $ledger->post(
        'NGN',
        'Alpha Wallet Credit',
        [
            ['account' => $platformCash, 'direction' => PostingDirection::DEBIT, 'amount' => 300000.00],
            ['account' => $walletA, 'direction' => PostingDirection::CREDIT, 'amount' => 300000.00],
        ],
        User::class,
        $investorA->id,
        $investorA
    );

    $ledger->post(
        'NGN',
        'Alpha Wallet Debit',
        [
            ['account' => $walletA, 'direction' => PostingDirection::DEBIT, 'amount' => 50000.00],
            ['account' => $platformCash, 'direction' => PostingDirection::CREDIT, 'amount' => 50000.00],
        ],
        User::class,
        $investorA->id,
        $investorA
    );

    $ledger->post(
        'NGN',
        'Beta Private Credit',
        [
            ['account' => $platformCash, 'direction' => PostingDirection::DEBIT, 'amount' => 800000.00],
            ['account' => $walletB, 'direction' => PostingDirection::CREDIT, 'amount' => 800000.00],
        ],
        User::class,
        $investorB->id,
        $investorB
    );

    $this->actingAs($investorA)
        ->get(route('investor.portfolio'))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Investor/Portfolio')
            ->has('transactions.data', 2)
        );

    $this->actingAs($investorA)
        ->get(route('investor.portfolio', ['tx_direction' => 'debit', 'tx_search' => 'Debit']))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->has('transactions.data', 1)
            ->where('transactions.data.0.description', 'Alpha Wallet Debit')
            ->where('transactions.data.0.direction', 'debit')
        );
});
