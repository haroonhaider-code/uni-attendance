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

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'max:72'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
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
            // fired inside Auth::attempt above) - the audit moved
            // there in 2026-12-05 so the entry is written exactly
            // once, in one place. Email only, never the password.

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        // Round 5 P1 #12: a deactivated employee (is_active = false)
        // cannot log in at all - "deactivate instead of delete" only
        // works as access control if login itself is blocked. The
        // password was correct, so log the session straight back out
        // and refuse with a clear message (not the generic auth.failed,
        // so HR knows it is a deactivation, not a wrong password).
        $user = Auth::user();
        if ($user && ! $user->isActiveAccount()) {
            // Audit fix (2026-12-05): pehle audit, phir logout.
            // AuditLog::record() user_id session se leta hai, aur audit
            // viewer $log->user->name dikhata hai - logout ke BAAD
            // record karne par user_id null rehta aur entry '-' dikhti,
            // jab ke yeh entry deactivated user ki hai. (Logout audit
            // bhi isi liye logout se pehle record hota hai.)
            AuditLog::record('auth.login_blocked_deactivated', $user, null, ['email' => $user->email]);
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => 'Your account is deactivated - please contact HR/Admin to reactivate it.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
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
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
