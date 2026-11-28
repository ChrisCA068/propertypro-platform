<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Financial\Models\CommissionConfiguration;
use App\Domains\Financial\Models\Currency;
use App\Domains\Financial\Models\WithdrawalConfiguration;
use App\Domains\Financial\Services\ConfigurationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminConfigurationController extends Controller
{
    public function __construct(
        protected ConfigurationService $configService
    ) {}

    /**
     * Display versioned financial configurations dashboard.
     */
    public function index(Request $request): Response
    {
        $commissionConfigs = CommissionConfiguration::with('creator')->latest('version')->get();
        $withdrawalConfigs = WithdrawalConfiguration::with(['creator', 'currencyRelation'])->latest('version')->get();
        $currencies = Currency::where('is_enabled', true)->where('code', 'NGN')->get();

        return Inertia::render('Admin/Configurations/Index', [
            'commissionConfigs' => $commissionConfigs,
            'withdrawalConfigs' => $withdrawalConfigs,
            'currencies'        => $currencies,
        ]);
    }

    /**
     * Publish a new version of the commission configuration.
     */
    public function updateCommission(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'                   => ['required', 'string', 'max:100'],
            'generation_1_percent'   => ['required', 'numeric', 'min:0', 'max:1'],
            'generation_2_percent'   => ['required', 'numeric', 'min:0', 'max:1'],
            'generation_3_percent'   => ['required', 'numeric', 'min:0', 'max:1'],
            'max_total_pool_percent' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'holding_period_days'    => ['required', 'integer', 'min:0', 'max:365'],
            'change_reason'          => ['required', 'string', 'max:255'],
        ]);

        $this->configService->updateCommissionConfiguration($validated, $request->user());

        return back()->with('success', 'New versioned commission configuration published successfully.');
    }

    /**
     * Publish a new version of the withdrawal configuration for a currency.
     */
    public function updateWithdrawal(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'currency'                 => ['required', 'string', 'in:NGN', 'exists:currencies,code'],
            'min_withdrawal_amount'    => ['required', 'numeric', 'min:0'],
            'monthly_withdrawal_limit' => ['required', 'numeric', 'min:0'],
            'flat_fee'                 => ['nullable', 'numeric', 'min:0'],
            'percentage_fee_rate'      => ['nullable', 'numeric', 'min:0', 'max:1'],
            'change_reason'            => ['required', 'string', 'max:255'],
        ]);

        $this->configService->updateWithdrawalConfiguration(
            $validated['currency'],
            $validated,
            $request->user()
        );

        return back()->with('success', "New withdrawal configuration for {$validated['currency']} published successfully.");
    }
}
