<?php

use App\Domains\Financial\Exceptions\CommissionPoolExceededException;
use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Models\WithdrawalConfiguration;
use App\Domains\Financial\Services\ConfigurationService;
use App\Models\User;
use Database\Seeders\CurrencySeeder;

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
});

test('currency seeder creates supported currencies with usd as default reporting currency', function () {
    expect(Currency::count())->toBe(4);

    $usd = Currency::find('USD');
    expect($usd)->not->toBeNull()
        ->and($usd->is_default_reporting)->toBeTrue()
        ->and($usd->decimal_places)->toBe(2);

    $ngn = Currency::find('NGN');
    expect($ngn)->not->toBeNull()
        ->and($ngn->is_default_reporting)->toBeFalse()
        ->and($ngn->symbol)->toBe('₦');
});

test('super admin can publish versioned commission configuration', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $configService = app(ConfigurationService::class);

    // Initial version 1
    $v1 = $configService->updateCommissionConfiguration([
        'name'                   => 'Tier 1 Standard',
        'generation_1_percent'   => 0.0500,
        'generation_2_percent'   => 0.0300,
        'generation_3_percent'   => 0.0100,
        'max_total_pool_percent' => 0.1500,
        'holding_period_days'    => 30,
        'change_reason'          => 'Initial launch configuration',
    ], $admin);

    expect($v1->version)->toBe(1)
        ->and($v1->is_active)->toBeTrue()
        ->and(CommissionConfiguration::getActive()->id)->toBe($v1->id);

    // Update to version 2
    $v2 = $configService->updateCommissionConfiguration([
        'name'                   => 'Tier 1 Q2 Promo',
        'generation_1_percent'   => 0.0600,
        'generation_2_percent'   => 0.0350,
        'generation_3_percent'   => 0.0150,
        'max_total_pool_percent' => 0.1500,
        'holding_period_days'    => 14,
        'change_reason'          => 'Promotional affiliate boost',
    ], $admin);

    expect($v2->version)->toBe(2)
        ->and($v2->is_active)->toBeTrue()
        ->and($v1->fresh()->is_active)->toBeFalse()
        ->and($v1->fresh()->effective_to)->not->toBeNull()
        ->and(CommissionConfiguration::getActive()->id)->toBe($v2->id)
        ->and((float) $v2->generation_1_percent)->toBe(0.0600);

    // Audit logs recorded
    $this->assertDatabaseHas('audit_logs', [
        'actor_id'   => $admin->id,
        'action'     => 'commission_configuration_updated',
        'entity_id'  => $v2->id,
    ]);
});

test('commission configuration throws exception when total percent exceeds safety pool limit', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $configService = app(ConfigurationService::class);

    // Total: 0.10 + 0.05 + 0.02 = 0.17 > 0.15 max
    expect(fn () => $configService->updateCommissionConfiguration([
        'name'                   => 'Excessive Plan',
        'generation_1_percent'   => 0.1000,
        'generation_2_percent'   => 0.0500,
        'generation_3_percent'   => 0.0200,
        'max_total_pool_percent' => 0.1500,
        'holding_period_days'    => 30,
        'change_reason'          => 'Invalid allocation attempt',
    ], $admin))->toThrow(CommissionPoolExceededException::class);
});

test('withdrawal configuration versioning is currency isolated', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $configService = app(ConfigurationService::class);

    $usdV1 = $configService->updateWithdrawalConfiguration('USD', [
        'min_withdrawal_amount'    => 50.00,
        'monthly_withdrawal_limit' => 25000.00,
        'flat_fee'                 => 10.00,
        'percentage_fee_rate'      => 0.0100, // 1%
        'change_reason'            => 'Initial USD policy',
    ], $admin);

    $ngnV1 = $configService->updateWithdrawalConfiguration('NGN', [
        'min_withdrawal_amount'    => 10000.00,
        'monthly_withdrawal_limit' => 20000000.00,
        'flat_fee'                 => 500.00,
        'percentage_fee_rate'      => 0.0150, // 1.5%
        'change_reason'            => 'Initial NGN policy',
    ], $admin);

    expect(WithdrawalConfiguration::getActiveForCurrency('USD')->id)->toBe($usdV1->id)
        ->and(WithdrawalConfiguration::getActiveForCurrency('NGN')->id)->toBe($ngnV1->id);

    // Update USD to v2
    $usdV2 = $configService->updateWithdrawalConfiguration('USD', [
        'min_withdrawal_amount'    => 100.00,
        'monthly_withdrawal_limit' => 50000.00,
        'flat_fee'                 => 15.00,
        'percentage_fee_rate'      => 0.0080,
        'change_reason'            => 'Lower percentage fee for high volume',
    ], $admin);

    expect($usdV2->version)->toBe(2)
        ->and($usdV1->fresh()->is_active)->toBeFalse()
        ->and($ngnV1->fresh()->is_active)->toBeTrue() // NGN remains v1 unaffected!
        ->and(WithdrawalConfiguration::getActiveForCurrency('USD')->id)->toBe($usdV2->id);

    // Fee calculation test: $1000 withdrawal with $15 flat + 0.8% ($8) = $23.00
    expect($usdV2->calculateFee(1000.00))->toBe(23.00);
});
