<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\StepUpConfirmationController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\TwoFactorRecoveryCodeController;
use App\Http\Controllers\Auth\TwoFactorSetupController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('recaptcha');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware(['recaptcha.forgot', 'throttle:5,1,forgot-password'])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware(['recaptcha.reset', 'throttle:5,1,reset-password'])
        ->name('password.store');
});

Route::middleware(['auth', 'two_factor.verified'])->group(function () {
    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::get('two-factor/challenge', [TwoFactorChallengeController::class, 'create'])
        ->name('two-factor.challenge');

    Route::post('two-factor/challenge', [TwoFactorChallengeController::class, 'store'])
        ->name('two-factor.verify');

    Route::get('two-factor/setup', [TwoFactorSetupController::class, 'show'])
        ->name('two-factor.setup');

    Route::post('two-factor/setup', [TwoFactorSetupController::class, 'store'])
        ->name('two-factor.enable');

    Route::post('two-factor/confirm', [TwoFactorSetupController::class, 'confirm'])
        ->name('two-factor.confirm');

    Route::post('two-factor/skip-grace', [TwoFactorSetupController::class, 'skipGrace'])
        ->name('two-factor.skip-grace');
});

Route::middleware(['auth', 'two_factor.verified'])->group(function () {
    Route::get('two-factor/step-up', [StepUpConfirmationController::class, 'show'])
        ->name('step-up.show');

    Route::post('two-factor/step-up', [StepUpConfirmationController::class, 'store'])
        ->name('step-up.confirm');

    Route::delete('two-factor', [TwoFactorSetupController::class, 'destroy'])
        ->middleware('step.up:totp')
        ->name('two-factor.disable');

    Route::post('two-factor/recovery-codes', [TwoFactorRecoveryCodeController::class, 'store'])
        ->middleware('step.up:totp')
        ->name('two-factor.recovery-codes.regenerate');
});
