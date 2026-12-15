<?php

namespace App\Services;

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;
use PragmaRX\Google2FAQRCode\QRCode\Bacon;

/**
 * Two-factor authentication (Haroon, 2026-12-06 - A1, TOTP).
 *
 * Google Authenticator / Authy jaisi app ke saath kaam karta hai:
 * - enrolment: naya secret banao, QR dikhao, code se confirm karo;
 * - challenge: har login ke baad 6-digit code (ya recovery code);
 * - recovery codes: 8 one-time codes, SHA-256 hash ke tor par
 *   store (plaintext kabhi DB mein nahi), istemal par delete.
 *
 * Secret User model par 'encrypted' cast se mehfooz hai - yeh
 * service kabhi plaintext secret log nahi karta, sirf QR + manual
 * entry key enrolment page par dikhata hai (ek dafa).
 *
 * Yeh mandatory enforcement NAHI karta - sirf secret/code ka
 * hisaab rakhta hai; kaun challenge se guzre, yeh middleware
 * (EnsureTwoFactorAuthenticated) tay karta hai.
 */
class TwoFactorService
{
    /**
     * R10: kitne second tak wohi TOTP code dobara reject ho.
     * Window ±1 step hai (3 x 30 second = 90 second), is liye
     * 120 second kaafi hai, ghadi ke farq sameet.
     */
    protected const REPLAY_WINDOW_SECONDS = 120;

    protected Google2FA $google2fa;

    public function __construct()
    {
        $this->google2fa = new Google2FA();
    }

    /** Naya TOTP secret (32 chars, base32). */
    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey();
    }

    /** Authenticator app ke liye otpauth:// URL. */
    public function otpauthUrl(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl('FAST NUCES CFD', $user->email, $secret);
    }

    /** QR code - offline SVG data URI (koi external service nahi). */
    public function qrCodeSvg(User $user, string $secret): string
    {
        return (new Bacon())->getQRCodeInline($this->otpauthUrl($user, $secret), 220);
    }

    /**
     * Code verify karo - ±1 time-step window (30 second ke step,
     * ghadi thodi aage-peeche ho to bhi chale).
     *
     * R10 (red team, 2026-12-09): ek code sirf EK dafa chalta hai.
     * Jo code abhi istemal hua (120 second ke andar wohi code),
     * woh dobara reject hota hai - window zinda ho to bhi. Sahi
     * code par use record kar lo (code + waqt), taake agla
     * istemal pakda jaye. Yeh sirf TOTP code ke liye hai -
     * recovery codes ka apna one-time hisaab hai (verifyRecoveryCode).
     */
    public function verifyCode(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        $secret = $user->two_factor_secret;

        if (! $secret || $code === '') {
            return false;
        }

        // Pehle se istemal hua code: 120 second ke andar wohi code
        // dobara aaye to reject karo - verifyKey se poochne ki bhi
        // zaroorat nahi. 120 second window (90) se bara hai, taake
        // ghadi ka farq bhi cover ho; us ke baad wohi digits
        // dobara aayein to naya timestep samjha jata hai.
        if ($user->two_factor_last_used_code !== null
            && $user->two_factor_last_used_code === $code
            && $user->two_factor_last_used_at !== null
            && $user->two_factor_last_used_at->diffInSeconds(now()) < self::REPLAY_WINDOW_SECONDS) {
            return false;
        }

        // Team 2 (2026-12-15): sirf aakhri code yaad rakhna kaafi
        // NAHI tha. Attacker current code ke baad previous-step
        // code, phir current dobara chala sakta tha, kyun ke har
        // dafa code pichle se alag hota tha. Ab aakhri qabool hue
        // code ka time-step yaad rehta hai aur us se purana ya
        // barabar step kabhi qabool NAHI hota, chahe window zinda
        // ho. verifyKeyNewer wohi step wapas deta hai jo match
        // hua, taake wohi store ho.
        $timestep = $this->google2fa->verifyKeyNewer(
            $secret,
            $code,
            (int) ($user->two_factor_last_used_timestep ?? 0),
            1
        );
        if ($timestep === false) {
            return false;
        }

        // Sahi code: use record karo, phir dobara na chale.
        // Explicit assignment (fillable NAHI hai, baaki 2FA fields
        // ki tarah).
        $user->two_factor_last_used_code = $code;
        $user->two_factor_last_used_at = now();
        $user->two_factor_last_used_timestep = (int) $timestep;
        $user->save();

        return true;
    }

    /** 8 naye recovery codes (plain) - ek dafa dikhao, hash store karo. */
    public function generateRecoveryCodes(): array
    {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)).'-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        }

        return $codes;
    }

    /** Recovery code ka hash (SHA-256) - plaintext kabhi store nahi hota. */
    public static function hashRecoveryCode(string $code): string
    {
        return hash('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? ''));
    }

    /**
     * Recovery code verify + ONE-TIME use: milte hi hash list se
     * delete kar do, warna dobara istemal ho jayega.
     */
    public function verifyRecoveryCode(User $user, string $code): bool
    {
        $hashes = $user->two_factor_recovery_codes ?? [];
        $hash = self::hashRecoveryCode($code);
        $index = array_search($hash, $hashes, true);
        if ($index === false) {
            return false;
        }

        unset($hashes[$index]);
        $user->two_factor_recovery_codes = array_values($hashes);
        $user->save();

        return true;
    }

    /** Enrolment confirm: code sahi ho to confirmed_at + recovery codes. */
    public function confirm(User $user, string $code): ?array
    {
        $secret = $user->two_factor_secret;
        if (! $secret || ! $this->verifyCode($user, $code)) {
            return null;
        }

        $codes = $this->generateRecoveryCodes();
        $user->two_factor_recovery_codes = array_map(fn ($c) => self::hashRecoveryCode($c), $codes);
        $user->two_factor_confirmed_at = now();
        $user->save();

        return $codes;
    }

    /** 2FA poori tarah band karo - secret + codes + confirmed sab saaf. */
    public function disable(User $user): void
    {
        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->two_factor_confirmed_at = null;
        // R10: 2FA band hone par aakhri code ka record bhi bekar hai.
        $user->two_factor_last_used_code = null;
        $user->two_factor_last_used_at = null;
        $user->two_factor_last_used_timestep = null;
        $user->save();
    }
}
