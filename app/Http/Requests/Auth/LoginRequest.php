<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Login request (FormRequest): login form ki validation aur authentication ka aik hi
 * rasta. AuthenticatedSessionController is ko bulata hai — rules() email/password
 * check karta hai, authenticate() rate limit aur Auth::attempt() se login karta hai
 * (deactivated account ko login nahi karne deta).
 */
class LoginRequest extends FormRequest
{
    /**
     * Yeh request karne ki ijazat hai ya nahi, yeh batata hai — login ke liye hamesha true.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Login form ke validation rules: email zaroori (string, sahi email format) aur password zaroori (string); password sahi hai ya nahi, iska faisla authenticate() karta hai.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Email aur password se login ki koshish karta hai: pehle throttling check, phir Auth::attempt(); kamyabi par counter saaf, nakami par counter barhta hai aur audit log banta hai.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            // Failed logins are audited + notified to Admin/IT by
            // LoginSecurityListener (Illuminate\Auth\Events\Failed,
            // fired inside Auth::attempt above) — the audit moved
            // there in 2026-12-05 so the entry is written exactly
            // once, in one place. Email only, never the password.

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        // Deactivated account (is_active = false) bilkul login nahi kar sakta — "delete karne
        // ke bajaye deactivate karo" wali policy tabhi kaam karti hai jab login hi band ho.
        // Password sahi tha, is liye session foran logout karke saaf message diya jata hai
        // (aam auth.failed nahi), taake HR samajh sake ke masla ghalat password nahi,
        // deactivation hai.
        // Audit log mein 'auth.login_blocked_deactivated' darj hota hai.
        $user = Auth::user();
        if ($user && ! $user->isActiveAccount()) {
            Auth::logout();
            AuditLog::record('auth.login_blocked_deactivated', $user, null, ['email' => $user->email]);

            throw ValidationException::withMessages([
                'email' => 'Your account is deactivated — please contact HR/Admin to reactivate it.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Check karta hai ke login ki koshishain had se zyada to nahi ho gayin; had paar ho to Lockout event aur dobara koshish ka waqt bataya jata hai (brute-force se bachao).
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Throttling key: email + IP (chhote haroof, transliterate) — sirf IP hota to NAT ke peeche university ke sab users ek hi IP se ek saath lock ho jate; had 5 koshishain.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
