<?php

use App\Http\Controllers\Admin\AdminConfigurationController;
use App\Http\Controllers\Admin\AdminEnquiryController;
use App\Http\Controllers\Admin\AdminEstateController;
use App\Http\Controllers\Admin\AdminGeographyController;
use App\Http\Controllers\Admin\AdminAgentTerritoryController;
use App\Http\Controllers\Admin\AdminPartnerController;
use App\Http\Controllers\Admin\AdminPartnerFeedController;
use App\Http\Controllers\Admin\AdminInspectionController;
use App\Http\Controllers\Admin\AdminInstalmentController;
use App\Http\Controllers\Admin\AdminKycController;
use App\Http\Controllers\Admin\AdminLegalClearanceController;
use App\Http\Controllers\Admin\AdminPaymentController;
use App\Http\Controllers\Admin\AdminPropertyController;
use App\Http\Controllers\Admin\AdminPropertyMediaController;
use App\Http\Controllers\Admin\AdminPropertyPlotController;
use App\Http\Controllers\Admin\AdminRentalDistributionController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminWithdrawalController;
use App\Http\Controllers\Admin\AgentApprovalController;
use App\Http\Controllers\Agent\AgentEarningsController;
use App\Http\Controllers\Agent\AgentOnboardingController;
use App\Http\Controllers\Auth\RoleSwitchController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Geography\GeographyLookupController;
use App\Http\Controllers\Investor\InstalmentController;
use App\Http\Controllers\Investor\InvestmentController;
use App\Http\Controllers\Investor\InvestorDividendController;
use App\Http\Controllers\Investor\InvestorPortfolioController;
use App\Http\Controllers\Investor\InvestorStatementController;
use App\Http\Controllers\Kyc\KycDocumentController;
use App\Http\Controllers\Kyc\UserKycController;
use App\Http\Controllers\LegalOwnershipController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Partner\PartnerPortalController;
use App\Http\Controllers\Payment\OfflinePaymentController;
use App\Http\Controllers\Payment\PaystackPaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Property\PropertyDiscoveryController;
use App\Http\Controllers\Property\PropertyInspectionController;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Services\PropertyDiscoveryService;
use App\Domains\RentalYield\Models\PropertyRentalDistribution;
use App\Http\Controllers\Withdrawal\WithdrawalController;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Public Welcome Page
Route::get('/', function (PropertyDiscoveryService $discoveryService) {
    $featuredProperties = Property::with(['media' => fn ($q) => $q->where('is_featured', true)])
        ->where('status', PropertyStatus::ACTIVE)
        ->where('legal_clearance_status', LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE)
        ->orderByDesc('is_featured')
        ->latest('published_at')
        ->take(3)
        ->get();

    return Inertia::render('Welcome', [
        'canLogin'           => Route::has('login'),
        'canRegister'        => Route::has('register'),
        'featuredProperties' => $featuredProperties,
        'recentProperties'   => $discoveryService->recentlyAdded(6),
        'featuredEstates'    => $discoveryService->featuredEstates(4),
        'platformStats'      => [
            'totalProperties'         => Property::where('status', PropertyStatus::ACTIVE)->count(),
            'totalInvestors'          => User::role('investor')->count(),
            'totalDividendsDisbursed' => (float) PropertyRentalDistribution::where('status', 'distributed')->sum('net_distributable_dividends'),
            'totalAum'                => (float) Property::where('status', PropertyStatus::ACTIVE)->sum('price_total'),
        ],
    ]);
})->name('welcome');

// Public Property Discovery, Comparison & Detail Routes (static /compare must precede {property:slug})
Route::prefix('geography')->middleware('throttle:120,1')->name('geography.')->group(function () {
    Route::get('/countries', [GeographyLookupController::class, 'countries'])->name('countries');
    Route::get('/states', [GeographyLookupController::class, 'states'])->name('states');
    Route::get('/lgas', [GeographyLookupController::class, 'lgas'])->name('lgas');
    Route::get('/localities', [GeographyLookupController::class, 'localities'])->name('localities');
    Route::get('/districts', [GeographyLookupController::class, 'districts'])->name('districts');
});

Route::get('/properties', [PropertyDiscoveryController::class, 'index'])->name('properties.index');
Route::get('/properties/compare', [PropertyDiscoveryController::class, 'compare'])->name('properties.compare');
Route::get('/properties/{property:slug}', [PropertyDiscoveryController::class, 'show'])->name('properties.show');
Route::post('/properties/{property:slug}/enquire', [PropertyDiscoveryController::class, 'enquire'])->middleware('throttle:30,1')->name('properties.enquire');
Route::post('/properties/{property:slug}/inspections', [PropertyInspectionController::class, 'store'])->middleware(['auth', 'account.active', 'verified'])->name('properties.inspections.store');
Route::post('/properties/{property:slug}/plots/{plot:uuid}/reserve', [PropertyDiscoveryController::class, 'reservePlot'])
    ->middleware(['auth', 'account.active', 'verified', 'throttle:30,1'])
    ->name('properties.plots.reserve');

// Paystack Server-to-Server Webhook (CSRF Exempt)
Route::post('/api/webhooks/paystack', [PaystackPaymentController::class, 'webhook'])->middleware('throttle:120,1')->name('webhooks.paystack');

// Authenticated User Dashboard
Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'account.active', 'verified'])
    ->name('dashboard');

// User Profile, Role Switcher & Self-Service KYC Portal
Route::middleware(['auth', 'account.active'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::post('/role/switch', [RoleSwitchController::class, 'switch'])->name('role.switch');

    Route::get('/kyc', [UserKycController::class, 'index'])->name('kyc.index');
    Route::post('/kyc/upload', [UserKycController::class, 'upload'])->name('kyc.upload');
    Route::post('/kyc/submit', [UserKycController::class, 'submit'])->name('kyc.submit');

    Route::get('/favourites', [PropertyDiscoveryController::class, 'favourites'])->name('favourites.index');
    Route::post('/properties/{property:slug}/favourite', [PropertyDiscoveryController::class, 'toggleFavourite'])->name('properties.favourite.toggle');
    Route::patch('/properties/{property:slug}/favourite/alert', [PropertyDiscoveryController::class, 'updateFavouriteAlert'])->name('properties.favourite.alert');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read_all');
});

// Investor Site Inspections (Requires Active & Verified Account)
Route::middleware(['auth', 'account.active', 'verified'])->prefix('investor')->group(function () {
    Route::get('/inspections', [PropertyInspectionController::class, 'index'])->name('investor.inspections.index');
    Route::patch('/inspections/{inspection:uuid}/cancel', [PropertyInspectionController::class, 'cancel'])->name('investor.inspections.cancel');
});

// Investor Portfolio & Financial Investments (Guarded by Financial Access Gate)
Route::middleware(['auth', 'account.active', 'verified', 'financial.access'])->prefix('investor')->group(function () {
    // Instalment management routes
    Route::get('/instalments', [InstalmentController::class, 'index'])->name('investor.instalments');
    Route::get('/instalments/{instalment}', [InstalmentController::class, 'show'])->name('investor.instalments.show');
    Route::post('/instalments/{instalment}/pay', [InstalmentController::class, 'pay'])->name('investor.instalments.pay');
    Route::post('/instalments/{instalment}/paystack', [InstalmentController::class, 'initializePaystack'])->name('investor.instalments.paystack.init');
    Route::get('/instalments/{instalment}/paystack/callback', [InstalmentController::class, 'paystackCallback'])->name('investor.instalments.paystack.callback');
    Route::post('/instalments/{instalment}/offline', [InstalmentController::class, 'storeOffline'])->name('investor.instalments.offline.store');
    // Existing investor routes follow
    Route::get('/portfolio', [InvestorPortfolioController::class, 'index'])->name('investor.portfolio');
    Route::get('/ownership-register', [LegalOwnershipController::class, 'index'])->name('investor.ownership.index');
    Route::get('/ownership-documents/{document:uuid}/download', [LegalOwnershipController::class, 'downloadDocument'])->name('investor.ownership.document.download');
    Route::post('/properties/{property:slug}/invest', [InvestmentController::class, 'store'])->name('investor.invest');
    Route::get('/checkout/{investment:uuid}', [InvestmentController::class, 'checkout'])->name('investor.checkout');
    Route::post('/checkout/{investment:uuid}/paystack', [PaystackPaymentController::class, 'initialize'])->name('payment.paystack.init');
    Route::get('/checkout/{investment:uuid}/paystack/callback', [PaystackPaymentController::class, 'callback'])->name('payment.paystack.callback');
    Route::post('/checkout/{investment:uuid}/offline', [OfflinePaymentController::class, 'store'])->name('payment.offline.store');
    Route::get('/dividends', [InvestorDividendController::class, 'index'])->name('investor.dividends.index');
    Route::get('/dividends/{settlement:uuid}/voucher', [InvestorDividendController::class, 'voucher'])->name('investor.dividends.voucher');
    Route::get('/statements', [InvestorStatementController::class, 'index'])->name('investor.statements.index');
    Route::get('/statements/export', [InvestorStatementController::class, 'exportCsv'])->name('investor.statements.export');
    Route::get('/statements/print', [InvestorStatementController::class, 'printView'])->name('investor.statements.print');
    Route::get('/vault', [\App\Http\Controllers\Investor\InvestorVaultController::class, 'index'])->name('investor.vault.index');
    Route::get('/exits', [\App\Http\Controllers\Investor\InvestorExitController::class, 'index'])->name('investor.exits.index');
    Route::post('/exits/{investment:uuid}/request', [\App\Http\Controllers\Investor\InvestorExitController::class, 'requestExit'])->name('investor.exits.request');
    Route::get('/alerts', [\App\Http\Controllers\Investor\InvestorAlertController::class, 'index'])->name('investor.alerts.index');
    Route::post('/alerts/read-all', [\App\Http\Controllers\Investor\InvestorAlertController::class, 'markAllRead'])->name('investor.alerts.read_all');
});

// Multi-Currency Withdrawals
Route::middleware(['auth', 'account.active', 'verified', 'financial.access'])->prefix('withdrawals')->group(function () {
    Route::get('/', [WithdrawalController::class, 'index'])->name('withdrawals.index');
    Route::post('/', [WithdrawalController::class, 'store'])->name('withdrawals.store');
});

// Partner Self-Service Portal (Scoped by verified Partner & active PartnerUser membership)
Route::middleware(['auth', 'account.active', 'verified'])->prefix('partner')->name('partner.')->group(function () {
    Route::get('/', [PartnerPortalController::class, 'index'])->name('portal.index');
    Route::post('/{partner}/feeds', [PartnerPortalController::class, 'storeFeed'])->name('feeds.store');
    Route::patch('/{partner}/feeds/{feed}/status', [PartnerPortalController::class, 'updateFeedStatus'])->name('feeds.status');
    Route::get('/{partner}/feeds/{feed}/imports', [PartnerPortalController::class, 'imports'])->name('feeds.imports');
    Route::get('/{partner}/feeds/{feed}/imports/export', [PartnerPortalController::class, 'exportImports'])->name('feeds.imports.export');
    Route::post('/{partner}/feeds/{feed}/ingest', [PartnerPortalController::class, 'ingest'])->name('feeds.ingest');
    Route::post('/{partner}/feeds/{feed}/upload-csv', [PartnerPortalController::class, 'uploadCsv'])->name('feeds.upload_csv');
});

// Agent Onboarding & Earnings Routes
Route::middleware(['auth', 'account.active', 'role:agent'])->prefix('agent')->group(function () {
    Route::get('/onboarding', [AgentOnboardingController::class, 'show'])->name('agent.onboarding');
    Route::post('/onboarding/resubmit', [AgentOnboardingController::class, 'resubmit'])->name('agent.onboarding.resubmit');

    Route::middleware('agent.approved')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('agent.dashboard');

        Route::get('/earnings', [AgentEarningsController::class, 'index'])->name('agent.earnings');
        Route::get('/earnings/export', [AgentEarningsController::class, 'exportCsv'])->name('agent.earnings.export');
    });
});

// Administrator Portals
Route::middleware(['auth', 'account.active'])->prefix('admin')->group(function () {
    // Agent Approval
    Route::middleware('permission:review_agents')->group(function () {
        Route::get('/agents', [AgentApprovalController::class, 'index'])->name('admin.agents.index');
        Route::patch('/agents/{agentProfile}', [AgentApprovalController::class, 'update'])->name('admin.agents.update');
    });

    // Agent Territory Assignments
    Route::middleware('permission:assign_agent_territories')->group(function () {
        Route::post('/agents/{agentProfile}/territories', [AdminAgentTerritoryController::class, 'store'])->name('admin.agents.territories.store');
        Route::patch('/agents/{agentProfile}/territories/{territory}/primary', [AdminAgentTerritoryController::class, 'setPrimary'])->name('admin.agents.territories.primary');
        Route::patch('/agents/{agentProfile}/territories/{territory}/suspend', [AdminAgentTerritoryController::class, 'suspend'])->name('admin.agents.territories.suspend');
        Route::patch('/agents/{agentProfile}/territories/{territory}/activate', [AdminAgentTerritoryController::class, 'activate'])->name('admin.agents.territories.activate');
    });

    // Institutional Partners Management
    Route::middleware('permission:manage_partners')->prefix('partners')->name('admin.partners.')->group(function () {
        Route::get('/', [AdminPartnerController::class, 'index'])->name('index');
        Route::post('/', [AdminPartnerController::class, 'store'])->name('store');
        Route::put('/{partner}', [AdminPartnerController::class, 'update'])->name('update');
        Route::patch('/{partner}/verify', [AdminPartnerController::class, 'verify'])->name('verify');
        Route::post('/{partner}/members', [AdminPartnerController::class, 'addMember'])->name('members.store');
        Route::patch('/{partner}/members/{membership}', [AdminPartnerController::class, 'updateMember'])->name('members.update');
        Route::delete('/{partner}/members/{membership}', [AdminPartnerController::class, 'removeMember'])->name('members.destroy');

        Route::post('/{partner}/feeds', [AdminPartnerFeedController::class, 'store'])->name('feeds.store');
        Route::get('/{partner}/feeds/{feed}/imports', [AdminPartnerFeedController::class, 'imports'])->name('feeds.imports');
        Route::get('/{partner}/feeds/{feed}/imports/export', [AdminPartnerFeedController::class, 'exportImports'])->name('feeds.imports.export');
        Route::patch('/{partner}/feeds/{feed}/status', [AdminPartnerFeedController::class, 'updateStatus'])->name('feeds.status');
        Route::post('/{partner}/feeds/{feed}/ingest', [AdminPartnerFeedController::class, 'ingest'])->name('feeds.ingest');
        Route::post('/{partner}/feeds/{feed}/upload-csv', [AdminPartnerFeedController::class, 'uploadCsv'])->name('feeds.upload_csv');
        Route::patch('/{partner}/feeds/{feed}/api-config', [AdminPartnerFeedController::class, 'configureApiPull'])->name('feeds.api_config');
        Route::post('/{partner}/feeds/{feed}/sync', [AdminPartnerFeedController::class, 'syncApiPull'])->name('feeds.sync');
    });

    // KYC & Onboarding Compliance Desk
Route::middleware('role_or_permission:super_admin|admin|review_kyc')->group(function () {
    Route::get('/kyc', [AdminKycController::class, 'index'])->name('admin.kyc.index');
    Route::patch('/kyc/{kycProfile}', [AdminKycController::class, 'update'])->name('admin.kyc.update');
});

    Route::middleware('role:super_admin')->group(function () {
        Route::post('/kyc/requirements', [AdminKycController::class, 'updateRequirements'])->name('admin.kyc.requirements');
    });

    // Offline Payment Approvals
    Route::middleware('role:super_admin|admin')->group(function () {
        Route::get('/payments', [AdminPaymentController::class, 'index'])->name('admin.payments.index');
        Route::get('/payments/{payment}/receipt', [AdminPaymentController::class, 'receipt'])->name('admin.payments.receipt');
        Route::patch('/payments/{payment}', [AdminPaymentController::class, 'update'])->name('admin.payments.update');
        Route::patch('/instalments/bulk-update', [AdminInstalmentController::class, 'bulkUpdate'])->name('admin.instalments.bulk_update');

        Route::get('/withdrawals', [AdminWithdrawalController::class, 'index'])->name('admin.withdrawals.index');
        Route::patch('/withdrawals/{withdrawalRequest}', [AdminWithdrawalController::class, 'update'])->name('admin.withdrawals.update');

        // Executive Financial Reporting & Platform Analytics
        Route::get('/reports', [AdminReportController::class, 'index'])->name('admin.reports.index');
        Route::get('/reports/export', [AdminReportController::class, 'exportCsv'])->name('admin.reports.export');
        Route::get('/reports/print', [AdminReportController::class, 'printView'])->name('admin.reports.print');
        Route::get('/exits', [\App\Http\Controllers\Admin\AdminExitController::class, 'index'])->name('admin.exits.index');
        Route::post('/exits/{investment:uuid}/approve', [\App\Http\Controllers\Admin\AdminExitController::class, 'approve'])->name('admin.exits.approve');
        Route::get('/audit-logs', [\App\Http\Controllers\Admin\AdminAuditController::class, 'index'])->name('admin.audit.index');
        Route::get('/reconciliation', [\App\Http\Controllers\Admin\AdminReconciliationController::class, 'index'])->name('admin.reconciliation.index');
        Route::get('/settings', [\App\Http\Controllers\Admin\AdminSettingsController::class, 'index'])->name('admin.settings.index');
        Route::post('/settings/general', [\App\Http\Controllers\Admin\AdminSettingsController::class, 'updateGeneral'])->name('admin.settings.general');
        Route::post('/settings/legal', [\App\Http\Controllers\Admin\AdminSettingsController::class, 'updateLegal'])->name('admin.settings.legal');
        Route::post('/settings/category/{category}', [\App\Http\Controllers\Admin\AdminSettingsController::class, 'updateCategory'])->name('admin.settings.category');
        Route::post('/settings/logo', [\App\Http\Controllers\Admin\AdminSettingsController::class, 'updateLogo'])->name('admin.settings.logo');
        Route::post('/settings/header-menu', [\App\Http\Controllers\Admin\AdminSettingsController::class, 'updateHeaderMenu'])->name('admin.settings.header_menu');

        Route::middleware('role:super_admin')->group(function () {
            Route::post('/settings/payment', [\App\Http\Controllers\Admin\AdminSettingsController::class, 'updatePayment'])->name('admin.settings.payment');
            Route::post('/settings/smtp', [\App\Http\Controllers\Admin\AdminSettingsController::class, 'updateSmtp'])->name('admin.settings.smtp');
            Route::post('/settings/smtp/test', [\App\Http\Controllers\Admin\AdminSettingsController::class, 'sendTestEmail'])->name('admin.settings.smtp.test');
            Route::post('/settings/system-check', [\App\Http\Controllers\Admin\AdminSettingsController::class, 'runSystemCheck'])->name('admin.settings.system_check');
        });

        Route::middleware('role:super_admin')->group(function () {
            Route::get('/configurations', [AdminConfigurationController::class, 'index'])->name('admin.configurations.index');
            Route::post('/configurations/commission', [AdminConfigurationController::class, 'updateCommission'])->name('admin.configurations.commission');
            Route::post('/configurations/withdrawal', [AdminConfigurationController::class, 'updateWithdrawal'])->name('admin.configurations.withdrawal');
        });

        // Legal Clearance & Ownership Oversight
        Route::get('/legal-clearance', [AdminLegalClearanceController::class, 'index'])->name('admin.legal.clearance.index');
        Route::post('/legal-clearance/{property:uuid}/signoff', [AdminLegalClearanceController::class, 'signoff'])->name('admin.legal.clearance.signoff');
        Route::post('/legal-clearance/{property:uuid}/hold', [AdminLegalClearanceController::class, 'hold'])->name('admin.legal.clearance.hold');

        // Inspection Management Console
        Route::get('/inspections', [AdminInspectionController::class, 'index'])->name('admin.inspections.index');
        Route::patch('/inspections/{inspection:uuid}', [AdminInspectionController::class, 'update'])->name('admin.inspections.update');

        // Property Enquiries & Regional Assignment Oversight
        Route::get('/enquiries', [AdminEnquiryController::class, 'index'])->name('admin.enquiries.index');
        Route::get('/enquiries/export', [AdminEnquiryController::class, 'export'])->name('admin.enquiries.export');
        Route::patch('/enquiries/{enquiry:uuid}/assign', [AdminEnquiryController::class, 'assign'])->name('admin.enquiries.assign');

        // Periodic Rental Yield & Dividend Distribution Engine
        Route::get('/properties/{property:uuid}/rental-distributions', [AdminRentalDistributionController::class, 'index'])->name('admin.properties.rental-distributions.index');
        Route::post('/properties/{property:uuid}/rental-distributions', [AdminRentalDistributionController::class, 'store'])->name('admin.properties.rental-distributions.store');
        Route::post('/rental-distributions/{distribution:uuid}/execute', [AdminRentalDistributionController::class, 'execute'])->name('admin.rental-distributions.execute');
    });

    // Geography Hierarchy Management (Requires manage_geography permission)
    Route::middleware('permission:manage_geography')->prefix('geography')->name('admin.geography.')->group(function () {
        Route::get('/', [AdminGeographyController::class, 'index'])->name('index');
        Route::post('/countries', [AdminGeographyController::class, 'storeCountry'])->name('countries.store');
        Route::put('/countries/{country}', [AdminGeographyController::class, 'updateCountry'])->name('countries.update');
        Route::delete('/countries/{country}', [AdminGeographyController::class, 'destroyCountry'])->name('countries.destroy');

        Route::post('/states', [AdminGeographyController::class, 'storeState'])->name('states.store');
        Route::put('/states/{state}', [AdminGeographyController::class, 'updateState'])->name('states.update');
        Route::delete('/states/{state}', [AdminGeographyController::class, 'destroyState'])->name('states.destroy');

        Route::post('/lgas', [AdminGeographyController::class, 'storeLga'])->name('lgas.store');
        Route::put('/lgas/{lga}', [AdminGeographyController::class, 'updateLga'])->name('lgas.update');
        Route::delete('/lgas/{lga}', [AdminGeographyController::class, 'destroyLga'])->name('lgas.destroy');

        Route::post('/localities', [AdminGeographyController::class, 'storeLocality'])->name('localities.store');
        Route::put('/localities/{locality}', [AdminGeographyController::class, 'updateLocality'])->name('localities.update');
        Route::delete('/localities/{locality}', [AdminGeographyController::class, 'destroyLocality'])->name('localities.destroy');

        Route::post('/districts', [AdminGeographyController::class, 'storeDistrict'])->name('districts.store');
        Route::put('/districts/{district}', [AdminGeographyController::class, 'updateDistrict'])->name('districts.update');
        Route::delete('/districts/{district}', [AdminGeographyController::class, 'destroyDistrict'])->name('districts.destroy');
    });

    // Estate, Property & Plot Inventory Management (Requires manage_properties permission)
    Route::middleware('permission:manage_properties')->group(function () {
        Route::get('/estates', [AdminEstateController::class, 'index'])->name('admin.estates.index');
        Route::post('/estates', [AdminEstateController::class, 'store'])->name('admin.estates.store');
        Route::put('/estates/{estate:uuid}', [AdminEstateController::class, 'update'])->name('admin.estates.update');
        Route::post('/estates/{estate:uuid}/phases', [AdminEstateController::class, 'storePhase'])->name('admin.estates.phases.store');

        Route::get('/properties', [AdminPropertyController::class, 'index'])->name('admin.properties.index');
        Route::get('/properties/create', [AdminPropertyController::class, 'create'])->name('admin.properties.create');
        Route::post('/properties', [AdminPropertyController::class, 'store'])->name('admin.properties.store');
        Route::get('/properties/{property:uuid}/edit', [AdminPropertyController::class, 'edit'])->name('admin.properties.edit');
        Route::put('/properties/{property:uuid}', [AdminPropertyController::class, 'update'])->name('admin.properties.update');
        Route::delete('/properties/{property:uuid}', [AdminPropertyController::class, 'destroy'])->name('admin.properties.destroy');
        Route::post('/properties/{property:uuid}/media', [AdminPropertyMediaController::class, 'store'])->name('admin.properties.media.store');
        Route::delete('/properties/media/{media:uuid}', [AdminPropertyMediaController::class, 'destroy'])->name('admin.properties.media.destroy');
        Route::patch('/properties/media/{media:uuid}/featured', [AdminPropertyMediaController::class, 'setFeatured'])->name('admin.properties.media.featured');

        // Plot Inventory Management Console
        Route::get('/properties/{property:uuid}/plots', [AdminPropertyPlotController::class, 'index'])->name('admin.properties.plots.index');
        Route::post('/properties/{property:uuid}/plots', [AdminPropertyPlotController::class, 'store'])->name('admin.properties.plots.store');
        Route::post('/properties/{property:uuid}/plots/batch', [AdminPropertyPlotController::class, 'storeBatch'])->name('admin.properties.plots.batch');
        Route::patch('/properties/{property:uuid}/plots/{plot:uuid}', [AdminPropertyPlotController::class, 'update'])->name('admin.properties.plots.update');
        Route::post('/properties/{property:uuid}/plots/{plot:uuid}/payment-progress', [AdminPropertyPlotController::class, 'recordPaymentProgress'])->name('admin.properties.plots.payment');
        Route::post('/properties/{property:uuid}/plots/{plot:uuid}/release', [AdminPropertyPlotController::class, 'release'])->name('admin.properties.plots.release');
        Route::patch('/properties/{property:uuid}/plots/{plot:uuid}/availability', [AdminPropertyPlotController::class, 'updateAvailability'])->name('admin.properties.plots.availability');

        // Final Allocation & Sale Approval restricted strictly to super_admin|admin with manage_properties
        Route::middleware('role:super_admin|admin')->group(function () {
            Route::post('/properties/{property:uuid}/plots/{plot:uuid}/allocate', [AdminPropertyPlotController::class, 'approveAllocation'])->name('admin.properties.plots.allocate');
            Route::post('/properties/{property:uuid}/plots/{plot:uuid}/sell', [AdminPropertyPlotController::class, 'markSold'])->name('admin.properties.plots.sell');
        });
    });
});

// Secure KYC Document Streaming (Dual Layer: Signed URL + Authorization Policy)
Route::middleware(['auth', 'account.active', 'signed'])->group(function () {
    Route::get('/kyc/documents/{kycDocument}', [KycDocumentController::class, 'show'])->name('kyc.documents.show');
});

require __DIR__.'/auth.php';
