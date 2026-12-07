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
     */
    public function verifyCode(string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        return $this->google2fa->verifyKey($secret, $code, 1);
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
        if (! $secret || ! $this->verifyCode($secret, $code)) {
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
        $user->save();
    }
}
