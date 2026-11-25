<?php

use App\Http\Controllers\Admin\AgentApprovalController;
use App\Http\Controllers\Agent\AgentOnboardingController;
use App\Http\Controllers\Kyc\KycDocumentController;
use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Public Welcome Page
Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin'       => Route::has('login'),
        'canRegister'    => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion'     => PHP_VERSION,
    ]);
});

// Authenticated User Dashboard
Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'account.active', 'verified'])->name('dashboard');

// User Profile Management
Route::middleware(['auth', 'account.active'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Agent Onboarding & Portal Routes
Route::middleware(['auth', 'account.active', 'role:agent'])->prefix('agent')->group(function () {
    Route::get('/onboarding', [AgentOnboardingController::class, 'show'])->name('agent.onboarding');
    Route::post('/onboarding/resubmit', [AgentOnboardingController::class, 'resubmit'])->name('agent.onboarding.resubmit');

    Route::middleware('agent.approved')->group(function () {
        Route::get('/dashboard', function () {
            return Inertia::render('Dashboard', ['portal' => 'agent']);
        })->name('agent.dashboard');
    });
});

// Administrator Review Portals
Route::middleware(['auth', 'account.active', 'permission:review_agents'])->prefix('admin')->group(function () {
    Route::get('/agents', [AgentApprovalController::class, 'index'])->name('admin.agents.index');
    Route::patch('/agents/{agentProfile}', [AgentApprovalController::class, 'update'])->name('admin.agents.update');
});

// Secure KYC Document Streaming (Dual Layer: Signed URL + Authorization Policy)
Route::middleware(['auth', 'account.active', 'signed'])->group(function () {
    Route::get('/kyc/documents/{kycDocument}', [KycDocumentController::class, 'show'])->name('kyc.documents.show');
});

require __DIR__.'/auth.php';
