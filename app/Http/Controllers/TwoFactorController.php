<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\TwoFactorService;
use Illuminate\Http\Request;

/**
 * Two-factor authentication (Haroon, 2026-12-06 — A1, TOTP).
 *
 * Enrolment (Profile se): QR scan karo ya secret manually daalo,
 * phir 6-digit code se confirm karo — confirm hote hi 8 recovery
 * codes milte hain (EK dafa dikhte hain, dobara nahi).
 *
 * Challenge (login ke baad): code ya recovery code do — sahi ho to
 * session flag lagta hai aur dashboard khulta hai.
 *
 * Disable: current password + confirmed session chahiye — stolen
 * session se 2FA band nahi ho sakta.
 */
class TwoFactorController extends Controller
{
    public function __construct(protected TwoFactorService $twoFactor)
    {
    }

    /** Enrolment page — QR + manual secret + confirm form. */
    public function showSetup()
    {
        $user = auth()->user();

        if (! $user->two_factor_secret) {
            $user->two_factor_secret = $this->twoFactor->generateSecret();
            $user->save();
        }

        return view('profile.two-factor', [
            'user' => $user,
            'qrCode' => $user->two_factor_confirmed_at ? null : $this->twoFactor->qrCodeSvg($user, $user->two_factor_secret),
            'secret' => $user->two_factor_secret,
            'recoveryCodesLeft' => $user->two_factor_confirmed_at ? count($user->two_factor_recovery_codes ?? []) : 0,
        ]);
    }

    /** Enrolment confirm — code sahi ho to confirmed + recovery codes. */
    public function confirm(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:10']);
        $user = auth()->user();

        $codes = $this->twoFactor->confirm($user, $data['code']);
        if ($codes === null) {
            return back()->withErrors(['code' => 'Wrong code — check your authenticator app and try again.']);
        }

        AuditLog::record('two_factor.enabled', $user);

        return redirect()->route('profile.two-factor.recovery-codes')
            ->with('recovery_codes', $codes)
            ->with('success', 'Two-factor authentication enabled. Save these recovery codes — they are shown only once.');
    }

    /** Recovery codes — sirf generation ke foran baad (session flash). */
    public function showRecoveryCodes()
    {
        $codes = session('recovery_codes');
        if (! is_array($codes) || $codes === []) {
            return redirect()->route('profile.two-factor.show')
                ->withErrors(['recovery_codes' => 'Recovery codes are shown only once, right after they are generated. Use “Regenerate” for new ones.']);
        }

        return view('profile.two-factor-recovery-codes', ['codes' => $codes]);
    }

    /** Naye recovery codes banao (purane sab khatam). */
    public function regenerateCodes()
    {
        $user = auth()->user();
        if (! $user->two_factor_confirmed_at) {
            return redirect()->route('profile.two-factor.show')
                ->withErrors(['recovery_codes' => 'Enable two-factor authentication first.']);
        }

        $codes = $this->twoFactor->generateRecoveryCodes();
        $user->two_factor_recovery_codes = array_map(fn ($c) => TwoFactorService::hashRecoveryCode($c), $codes);
        $user->save();

        AuditLog::record('two_factor.recovery_codes_regenerated', $user);

        return redirect()->route('profile.two-factor.recovery-codes')
            ->with('recovery_codes', $codes)
            ->with('success', 'New recovery codes generated — the old ones no longer work. Save these now.');
    }

    /** 2FA band karo — current password lazmi hai. */
    public function disable(Request $request)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $user = auth()->user();

        $this->twoFactor->disable($user);
        $request->session()->forget('two_factor_authenticated');
        AuditLog::record('two_factor.disabled', $user);

        return redirect()->route('profile.two-factor.show')
            ->with('success', 'Two-factor authentication disabled.');
    }

    /** Challenge page (login ke baad). */
    public function showChallenge()
    {
        return view('auth.two-factor-challenge');
    }

    /** Challenge verify — TOTP code ya recovery code. */
    public function challenge(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:20']);
        $user = auth()->user();

        if ($user->two_factor_confirmed_at && $user->two_factor_secret
            && $this->twoFactor->verifyCode($user->two_factor_secret, $data['code'])) {
            $request->session()->put('two_factor_authenticated', true);

            return redirect()->intended(route('dashboard'));
        }

        if ($user->two_factor_confirmed_at && $this->twoFactor->verifyRecoveryCode($user, $data['code'])) {
            $request->session()->put('two_factor_authenticated', true);
            AuditLog::record('two_factor.recovery_code_used', $user);

            return redirect()->intended(route('dashboard'));
        }

        return back()->withErrors(['code' => 'Wrong code — try again, or use a recovery code.']);
    }
}
