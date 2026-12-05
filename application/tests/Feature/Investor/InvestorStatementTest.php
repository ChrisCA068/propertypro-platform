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

function createStatementInvestor(string $name = 'Statement Investor'): User {
    $user = User::factory()->create([
        'name'              => $name,
        'account_status'    => AccountStatus::ACTIVE,
        'email_verified_at' => now(),
    ]);
    $user->assignRole('investor');

    KycProfile::create([
        'user_id'    => $user->id,
        'kyc_status' => KycStatus::APPROVED,
        'first_name' => 'Statement',
        'last_name'  => 'Tester',
        'bvn'        => '12345678901',
    ]);

    return $user;
}

test('investor can view own statement summary and date-filtered postings with strict isolation', function () {
    $investorA = createStatementInvestor('Investor Alpha');
    $investorB = createStatementInvestor('Investor Beta');

    $ledger = app(LedgerService::class);
    $platformCash = $ledger->getOrCreateSystemAccount('SYS-CASH-NGN', 'Platform Cash Reserve NGN', AccountType::ASSET, 'NGN');
    $walletA = $ledger->getOrCreateUserWallet($investorA, 'NGN');
    $walletB = $ledger->getOrCreateUserWallet($investorB, 'NGN');

    $entryOld = $ledger->post(
        'NGN',
        'Initial Wallet Deposit A',
        [
            ['account' => $platformCash, 'direction' => PostingDirection::DEBIT, 'amount' => 500000.00],
            ['account' => $walletA, 'direction' => PostingDirection::CREDIT, 'amount' => 500000.00],
        ],
        User::class,
        $investorA->id,
        $investorA
    );
    $entryOld->update(['posted_at' => now()->subDays(10)]);

    $entryRecent = $ledger->post(
        'NGN',
        'Rental Yield Credit A',
        [
            ['account' => $platformCash, 'direction' => PostingDirection::DEBIT, 'amount' => 150000.00],
            ['account' => $walletA, 'direction' => PostingDirection::CREDIT, 'amount' => 150000.00],
        ],
        User::class,
        $investorA->id,
        $investorA
    );
    $entryRecent->update(['posted_at' => now()->subDay()]);

    $ledger->post(
        'NGN',
        'Private Deposit B',
        [
            ['account' => $platformCash, 'direction' => PostingDirection::DEBIT, 'amount' => 999999.00],
            ['account' => $walletB, 'direction' => PostingDirection::CREDIT, 'amount' => 999999.00],
        ],
        User::class,
        $investorB->id,
        $investorB
    );

    // Full statement
    $this->actingAs($investorA)
        ->get(route('investor.statements.index'))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Investor/Statements')
            ->has('entries', 2)
            ->where('summary.opening_balance', 0)
            ->where('summary.total_credits', 650000)
            ->where('summary.closing_balance', 650000)
        );

    // Date-filtered window computes opening balance from prior postings
    $this->actingAs($investorA)
        ->get(route('investor.statements.index', [
            'from_date'     => now()->subDays(3)->toDateString(),
            'to_date'       => now()->toDateString(),
            'account_scope' => 'wallet',
        ]))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->component('Investor/Statements')
            ->has('entries', 1)
            ->where('summary.opening_balance', 500000)
            ->where('summary.total_credits', 150000)
            ->where('summary.closing_balance', 650000)
        );

    // Tenant B only sees their own 999,999 posting
    $this->actingAs($investorB)
        ->get(route('investor.statements.index'))
        ->assertStatus(200)
        ->assertInertia(fn ($page) => $page
            ->has('entries', 1)
            ->where('summary.closing_balance', 999999)
        );
});

test('investor statement csv export neutralizes formulas and print view renders clean statement html', function () {
    $investor = createStatementInvestor('Formula Tester');
    $ledger = app(LedgerService::class);
    $platformCash = $ledger->getOrCreateSystemAccount('SYS-CASH-NGN', 'Platform Cash Reserve NGN', AccountType::ASSET, 'NGN');
    $wallet = $ledger->getOrCreateUserWallet($investor, 'NGN');

    $ledger->post(
        'NGN',
        '=HYPERLINK("http://evil.example","Click")',
        [
            ['account' => $platformCash, 'direction' => PostingDirection::DEBIT, 'amount' => 25000.00],
            ['account' => $wallet, 'direction' => PostingDirection::CREDIT, 'amount' => 25000.00],
        ],
        User::class,
        $investor->id,
        $investor
    );

    $csvResponse = $this->actingAs($investor)->get(route('investor.statements.export'));
    $csvResponse->assertStatus(200);
    $csvResponse->assertHeader('X-Content-Type-Options', 'nosniff');

    $csvContent = $csvResponse->streamedContent();
    expect($csvContent)->toContain("'=HYPERLINK")
        ->and($csvContent)->toContain('25000.00');

    $printResponse = $this->actingAs($investor)->get(route('investor.statements.print'));
    $printResponse->assertStatus(200);
    $printResponse->assertSee('PropertyPro Institutional Statement')
        ->assertSee('25,000.00')
        ->assertSee('Print / Save as PDF');
});
