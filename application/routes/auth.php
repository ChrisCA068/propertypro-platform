<?php

use App\Http\Controllers\Auth\AgentRegistrationController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\MultiStageRegistrationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // Unified Multi-Stage Registration & Onboarding Wizard
    Route::get('register', [MultiStageRegistrationController::class, 'show'])
        ->name('register');
    Route::get('register/agent', [MultiStageRegistrationController::class, 'show'])
        ->name('register.agent');
    Route::get('register/resume/{token}', [MultiStageRegistrationController::class, 'resume'])
        ->name('register.resume');

    Route::middleware('throttle:60,1')->group(function () {
        Route::post('register/verify-referral', [MultiStageRegistrationController::class, 'verifyReferral'])
            ->name('register.verify-referral');
        Route::post('register/verify-bank', [MultiStageRegistrationController::class, 'verifyBank'])
            ->name('register.verify-bank');
        Route::post('register/stage/1', [MultiStageRegistrationController::class, 'saveStage1'])
            ->name('register.stage.1');
        Route::post('register/stage/2', [MultiStageRegistrationController::class, 'saveStage2'])
            ->name('register.stage.2');
        Route::post('register/stage/3', [MultiStageRegistrationController::class, 'saveStage3'])
            ->name('register.stage.3');
        Route::post('register/stage/4', [MultiStageRegistrationController::class, 'saveStage4'])
            ->name('register.stage.4');
        Route::post('register/kyc-upload', [MultiStageRegistrationController::class, 'uploadKycDocument'])
            ->name('register.kyc.upload');
        Route::delete('register/kyc-upload/{documentType}', [MultiStageRegistrationController::class, 'removeKycDocument'])
            ->name('register.kyc.remove');
        Route::post('register/stage/5', [MultiStageRegistrationController::class, 'saveStage5'])
            ->name('register.stage.5');
        Route::post('register/stage/6', [MultiStageRegistrationController::class, 'saveStage6'])
            ->name('register.stage.6');
        Route::post('register/submit', [MultiStageRegistrationController::class, 'submit'])
            ->name('register.submit');
    });

    // Legacy / API direct single-step registration endpoints preserved for backward compatibility
    Route::post('register', [RegisteredUserController::class, 'store']);
    Route::post('register/agent', [AgentRegistrationController::class, 'store']);

    // Authentication
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');
    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
