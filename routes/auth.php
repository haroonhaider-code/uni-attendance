<?php

// Yeh file login/logout aur password se mutaliq routes rakhti hai.
// Do groups hain: guest (bina login) aur auth (login ke baad).
// Security: login aur password-reset par throttle hai taake koi baar-baar try karke account na tode.
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

// Guest group: sirf bina login wale khol sakte hain — login user yahan aaye to wapas bhej diya jata hai.
Route::middleware('guest')->group(function () {
    // Public registration band hai - admin pehle se bana hua hai (haroon@uni.local).
    // Route::get('register', [RegisteredUserController::class, 'create'])
    //     ->name('register');
    // Route::post('register', [RegisteredUserController::class, 'store']);
    // Login form dikhao.
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');
    // Login submit. TODO: confirm karna hai — login POST par throttle kahan lagta hai (route par nazar nahi aata — controller mein ho sakta hai).
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
    // Forgot-password form dikhao.
    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    // Forgot/reset-password par pehle koi throttle nahi tha — ab 5 try per minute per IP,
    // login rate limit jaisi hi shape, taake reset flow ko baar-baar try karke
    // koi account na tode ya inbox spam na kare.
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    // Reset-password form (link wale token ke saath).
    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');
    // Naya password set karo — throttle:5,1, taake token guess na ho sake.
    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.store');
});

Route::middleware('auth')->group(function () {
    // Email verify notice: login user ko yaad dilao ke email verify kare.
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');
    // Email verify link: signed URL (asli link ki tasdeeq) + throttle:6,1 (1 minute mein 6 try) — taake link guess na ho sake.
    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    // Verify email dobara bhejo — throttle:6,1, taake inbox spam na ho.
    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
    // Password dobara confirm karne ka form — sensitive kaam (jaise backup restore) se pehle taaza password lazmi hai.
    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');
    // Confirm password submit: password theek ho to thodi der ke liye confirm mana jata hai.
    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);
    // Apna password badlo (login user hi apna badal sakta hai).
    Route::put('password', [PasswordController::class, 'update'])->name('password.update');
    // Logout: POST isliye — taake koi link ya image se user ko logout na kar sake.
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
