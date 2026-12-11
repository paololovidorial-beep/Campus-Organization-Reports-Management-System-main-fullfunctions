<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\IdentityVerificationController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // Organization accounts are created by admins only.

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::get('login/captcha/refresh', [AuthenticatedSessionController::class, 'refreshCaptcha'])
        ->middleware('throttle:20,1')
        ->name('login.captcha.refresh');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.store');
});

Route::get('verify-email/{id}/{hash}', [IdentityVerificationController::class, 'verify'])
    ->whereNumber('id')
    ->name('verification.verify');

Route::post('verify-email/{id}/resend', [IdentityVerificationController::class, 'resend'])
    ->whereNumber('id')
    ->middleware(['signed', 'throttle:12,1'])
    ->name('verification.resend');

Route::middleware(['auth', 'account.active'])->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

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

Route::get('/account/invitation/{token}', [\App\Http\Controllers\AccountInvitationController::class, 'create'])
    ->middleware(['signed', 'throttle:20,1'])
    ->name('account.invitation.activate');

Route::post('/account/invitation/{token}', [\App\Http\Controllers\AccountInvitationController::class, 'store'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('account.invitation.store');
