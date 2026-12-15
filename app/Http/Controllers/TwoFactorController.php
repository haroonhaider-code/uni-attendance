<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\TwoFactorService;
use Illuminate\Http\Request;

/**
 * Two-factor authentication (Haroon, 2026-12-06 - A1, TOTP).
 *
 * Enrolment (Profile se): QR scan karo ya secret manually daalo,
 * phir 6-digit code se confirm karo - confirm hote hi 8 recovery
 * codes milte hain (EK dafa dikhte hain, dobara nahi).
 *
 * Challenge (login ke baad): code ya recovery code do - sahi ho to
 * session flag lagta hai aur dashboard khulta hai.
 *
 * Disable: current password + confirmed session chahiye - stolen
 * session se 2FA band nahi ho sakta.
 *
 * Yeh mandatory enforcement NAHI hai - kisi ko 2FA par majboor
 * nahi karta (Haroon ne abhi enroll nahi kiya; force karne se woh
 * khud lock ho jata). Yeh password login ki jagah NAHI hai -
 * password pehle, phir yeh doosri parat. Recovery codes sirf EK
 * dafa dikhte hain (session flash) - dobara dekhne ka rasta nahi.
 */
class TwoFactorController extends Controller
{
    public function __construct(protected TwoFactorService $twoFactor)
    {
    }

    /** Enrolment page - QR + manual secret + confirm form. */
    public function showSetup()
    {
        $user = auth()->user();

        // Pehli visit par secret banao - bina secret ke QR nahi
        // banta. Secret tab bhi save hota hai jab enrolment adhoori
        // ho (confirm na hua ho) - challenge sirf confirmed_at par
        // lagta hai, is liye adhoora secret lockout nahi karta.
        if (! $user->two_factor_secret) {
            $user->two_factor_secret = $this->twoFactor->generateSecret();
            $user->save();
        }

        return view('profile.two-factor', [
            'user' => $user,
            // Confirm hone ke baad QR dobara nahi dikhata - secret
            // phir kabhi screen par nahi aata (enrolment ek dafa ki hai).
            'qrCode' => $user->two_factor_confirmed_at ? null : $this->twoFactor->qrCodeSvg($user, $user->two_factor_secret),
            'secret' => $user->two_factor_secret,
            'recoveryCodesLeft' => $user->two_factor_confirmed_at ? count($user->two_factor_recovery_codes ?? []) : 0,
        ]);
    }

    /** Enrolment confirm - code sahi ho to confirmed + recovery codes. */
    public function confirm(Request $request)
    {
        // Team 2 (2026-12-15): enrolment confirm par current
        // password lazmi hai, disable ki tarah. Bina is ke chori
        // password wala attacker apna authenticator enroll karke
        // asal user ko lock kar sakta tha, aur password reset ke
        // baad bhi challenge usi ke code par rehta tha.
        $data = $request->validate([
            'code' => 'required|string|max:10',
            'current_password' => ['required', 'current_password'],
        ]);
        $user = auth()->user();

        $codes = $this->twoFactor->confirm($user, $data['code']);
        if ($codes === null) {
            return back()->withErrors(['code' => 'Wrong code - check your authenticator app and try again.']);
        }

        // R13 (red team, 2026-12-09): user ne abhi code de kar 2FA
        // prove kiya hai, is liye session ko challenge-passed mark
        // karo. Is ke baghair recovery-codes page par jate hi
        // middleware user ko challenge par bhej deta tha, aur
        // flash codes khatam ho jate the - user enrol to kar leta
        // tha, par recovery codes kabhi dekh hi nahi pata tha.
        // Yeh flag sirf is session ke liye hai; agli login par
        // challenge pehle jaisa hi lagta hai.
        $request->session()->put('two_factor_authenticated', true);

        AuditLog::record('two_factor.enabled', $user);

        return redirect()->route('profile.two-factor.recovery-codes')
            ->with('recovery_codes', $codes)
            ->with('success', 'Two-factor authentication enabled. Save these recovery codes - they are shown only once.');
    }

    /** Recovery codes - sirf generation ke foran baad (session flash). */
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
    public function regenerateCodes(Request $request)
    {
        // Team 2 (2026-12-15): regenerate par bhi current password
        // lazmi hai. Bina is ke chori session purane codes khatam
        // karke apne codes bana sakti thi, jo baad mein password
        // milne par 2FA bypass ban jate.
        $request->validate(['current_password' => ['required', 'current_password']]);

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
            ->with('success', 'New recovery codes generated - the old ones no longer work. Save these now.');
    }

    /** 2FA band karo - current password lazmi hai. */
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
        // Flow fix (2026-12-08): jis user ne 2FA confirm hi nahi
        // kiya, woh yeh code form kabhi pass nahi kar sakta - usay
        // yeh page dikhana bekaar hai. Seedha dashboard bhej do.
        // Yeh 2FA enforce NAHI karta, sirf bekaar form chhupata
        // hai - confirmed user ko challenge pehle jaisa hi lagta hai.
        $user = auth()->user();

        if (! $user || ! $user->two_factor_confirmed_at) {
            return redirect()->route('dashboard');
        }

        return view('auth.two-factor-challenge');
    }

    /** Challenge verify - TOTP code ya recovery code. */
    public function challenge(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:20']);
        $user = auth()->user();

        if ($user->two_factor_confirmed_at && $user->two_factor_secret
            && $this->twoFactor->verifyCode($user, $data['code'])) {
            $request->session()->put('two_factor_authenticated', true);

            return redirect()->intended(route('dashboard'));
        }

        if ($user->two_factor_confirmed_at && $this->twoFactor->verifyRecoveryCode($user, $data['code'])) {
            $request->session()->put('two_factor_authenticated', true);
            // Recovery code ka istemal audit hota hai (phone khoya
            // hua scenario) - TOTP code ka har istemal audit nahi
            // hota, woh routine login hai.
            AuditLog::record('two_factor.recovery_code_used', $user);

            return redirect()->intended(route('dashboard'));
        }

        return back()->withErrors(['code' => 'Wrong code - try again, or use a recovery code.']);
    }
}
