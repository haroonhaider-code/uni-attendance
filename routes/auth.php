<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // Public registration is CLOSED - there is no register route and
    // no RegisteredUserController (deleted, L-8 fix, review
    // 2026-12-07: the controller referenced a view that does not
    // exist). Admin accounts are created by a super_admin only.

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    // L-9 fix (review 2026-12-07): route-level throttle, in
    // addition to the LoginRequest-level throttling (5 attempts
    // per email + IP). Security audit Q4 (2026-12-09): named
    // limiter, email + IP key. IP-only hota to campus NAT ke
    // peeche ek shakhs ki ghalat login poora campus lock karti.
    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    // Round 6 (Technical P2 quick win): forgot/reset-password had no
    // throttle at all - 5 attempts per minute per IP, same shape as
    // the login rate limit, so the reset flow cannot be hammered.
    // Security audit Q4 (2026-12-09): named limiter, email + IP
    // key, IP-only nahi, warna campus NAT par ek shakhs poora
    // campus lock kar deta.
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:forgot-password')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:reset-password')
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

    // Security audit Q4 (2026-12-09): confirm-password aur password
    // update par pehle koi throttle nahi tha, chori hua session
    // password ki unlimited guessing kar sakta tha. 10/minute.
    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:10,1');

    Route::put('password', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
