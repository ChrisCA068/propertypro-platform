<?php

use App\Domains\Investment\Actions\CreateInvestmentOrderAction;
use App\Domains\Investment\Actions\ProcessCapitalGainsExitAction;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Exceptions\InsufficientPropertyUnitsException;
use App\Domains\Investment\Models\Investment;
use App\Domains\Investment\Models\PropertyExit;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Enums\PropertyType;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
});

test('creating fractional investment order pessimistically decrements units and marks fully funded when zero remain', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $investor = User::factory()->create();

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Austin Innovation Tower',
        'slug'                  => 'austin-innovation-tower',
        'property_type'          => PropertyType::COMMERCIAL,
        'investment_model'       => InvestmentModel::FRACTIONAL,
        'status'                 => PropertyStatus::ACTIVE,
        'legal_clearance_status' => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
        'currency'               => 'USD',
        'price_total'           => 10000.00,
        'price_per_unit'        => 1000.00,
        'total_units'           => 10,
        'available_units'       => 10,
        'min_investment_amount' => 1000.00,
        'location_address'      => '500 Tech Blvd',
        'location_city'         => 'Austin',
        'location_state'        => 'TX',
        'location_country'      => 'USA',
        'description'           => 'Fractional offices.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    $action = app(CreateInvestmentOrderAction::class);

    // Order 4 units
    $order1 = $action->execute($investor, $property, 4);
    expect($order1->status)->toBe(InvestmentStatus::PENDING_PAYMENT)
        ->and($order1->total_amount)->toBe('4000.00')
        ->and($property->fresh()->available_units)->toBe(6)
        ->and($property->fresh()->status)->toBe(PropertyStatus::ACTIVE);

    // Order remaining 6 units -> available_units reaches 0 -> fully_funded
    $order2 = $action->execute($investor, $property, 6);
    expect($property->fresh()->available_units)->toBe(0)
        ->and($property->fresh()->status)->toBe(PropertyStatus::FULLY_FUNDED);

    // Attempting to order 1 more unit on fully funded property throws PropertyNotInvestableException
    expect(fn () => $action->execute($investor, $property, 1))
        ->toThrow(\App\Domains\Investment\Exceptions\PropertyNotInvestableException::class);
});

test('process capital gains exit distributes net proceeds according to ownership percentage and credits multi-currency wallets', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $investorA = User::factory()->create(['name' => 'Investor Alice']);
    $investorB = User::factory()->create(['name' => 'Investor Bob']);

    $property = Property::create([
        'uuid'                  => (string) Str::uuid(),
        'title'                 => 'Sunset Harbor Villas',
        'slug'                  => 'sunset-harbor-villas',
        'property_type'         => PropertyType::RESIDENTIAL,
        'investment_model'      => InvestmentModel::FRACTIONAL,
        'status'                => PropertyStatus::ACTIVE,
        'currency'              => 'USD',
        'price_total'           => 100000.00,
        'price_per_unit'        => 1000.00,
        'total_units'           => 100,
        'available_units'       => 0,
        'min_investment_amount' => 1000.00,
        'location_address'      => '77 Palm Way',
        'location_city'         => 'San Diego',
        'location_state'        => 'CA',
        'location_country'      => 'USA',
        'description'           => 'Coastal development.',
        'created_by_id'         => $admin->id,
        'published_at'          => now(),
    ]);

    // Investor A: 60 units ($60,000 = 60%)
    $invA = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investorA->id,
        'property_id'      => $property->id,
        'currency'         => 'USD',
        'units_count'      => 60,
        'unit_price'       => 1000.00,
        'total_amount'     => 60000.00,
        'status'           => InvestmentStatus::ALLOTTED,
    ]);

    // Investor B: 40 units ($40,000 = 40%)
    $invB = Investment::create([
        'uuid'             => (string) Str::uuid(),
        'investment_model' => InvestmentModel::FRACTIONAL,
        'user_id'          => $investorB->id,
        'property_id'      => $property->id,
        'currency'         => 'USD',
        'units_count'      => 40,
        'unit_price'       => 1000.00,
        'total_amount'     => 40000.00,
        'status'           => InvestmentStatus::ALLOTTED,
    ]);

    // Property exits at $150,000 gross valuation with $10,000 deductions
    // Net proceeds = $140,000
    // Investor A (60%) receives $84,000
    // Investor B (40%) receives $56,000
    $exitAction = app(ProcessCapitalGainsExitAction::class);
    $exit = $exitAction->execute($property, [
        'exit_date'                 => '2026-11-25',
        'gross_exit_valuation'      => 150000.00,
        'total_deductions_expenses' => 10000.00,
        'notes'                     => 'Sold to institutional real estate buyer.',
    ], $admin);

    expect($exit)->toBeInstanceOf(PropertyExit::class)
        ->and((float) $exit->gross_capital_gain)->toBe(50000.00)
        ->and((float) $exit->net_distributable_proceeds)->toBe(140000.00)
        ->and($property->fresh()->status)->toBe(PropertyStatus::EXITED);

    // Verify settlements
    $settlementA = $exit->settlements()->where('user_id', $investorA->id)->first();
    expect($settlementA)->not->toBeNull()
        ->and((float) $settlementA->net_proceeds_payable)->toBe(84000.00);

    $settlementB = $exit->settlements()->where('user_id', $investorB->id)->first();
    expect($settlementB)->not->toBeNull()
        ->and((float) $settlementB->net_proceeds_payable)->toBe(56000.00);

    // Verify investments transitioned to exited
    expect($invA->fresh()->status)->toBe(InvestmentStatus::EXITED)
        ->and($invB->fresh()->status)->toBe(InvestmentStatus::EXITED);

    // Verify double-entry ledger balance credited to user wallets
    $ledgerService = app(\App\Domains\Financial\Services\LedgerService::class);
    $walletA = $ledgerService->getOrCreateUserWallet($investorA, 'USD');
    $walletB = $ledgerService->getOrCreateUserWallet($investorB, 'USD');

    expect($walletA->getBalance())->toBe(84000.00)
        ->and($walletB->getBalance())->toBe(56000.00);
});
