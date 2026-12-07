<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Purge abandoned 2FA enrolments (L-10, 2026-12-07).
 *
 * WHAT THIS IS FOR: the 2FA setup page saves an (encrypted)
 * secret the moment the user opens it, even when enrolment is
 * never confirmed. An abandoned enrolment leaves that secret in
 * the users table forever. This command clears secrets that were
 * never confirmed and are older than 7 days, so stale secrets do
 * not pile up. The user can enrol again any time - setup just
 * generates a fresh secret.
 *
 * WHAT THIS IS NOT FOR: this is NOT a lockout risk and NOT a
 * confirmed-2FA change - confirmed enrolments (two_factor_
 * confirmed_at set) are never touched, and neither are recovery
 * codes of confirmed users. It does NOT delete the user, and
 * does NOT touch anyone who confirmed within the last 7 days.
 *
 * AGE PROXY (Roman Urdu): secret kab bana, is ki koi alag
 * tareekh users table mein nahi hai - is liye updated_at
 * dekhte hain. Secret setup page par save hota hai, to
 * updated_at usi waqt ki hoti hai; baad mein profile update
 * ho to ghadi dobara shuru ho jati hai (secret purana hone
 * par bhi). Yeh proxy hai, perfect tareekh nahi - 7 din ki
 * limit is liye hai ke ghalti se bhi kisi taaza enrolment ko
 * haath na lage.
 *
 *   php artisan two-factor:purge-unconfirmed
 */
class PurgeUnconfirmedTwoFactorSecrets extends Command
{
    protected $signature = 'two-factor:purge-unconfirmed';

    protected $description = 'Clear unconfirmed two-factor secrets older than 7 days (abandoned enrolments only - confirmed 2FA is never touched).';

    public function handle(): int
    {
        $cutoff = now()->subDays(7);

        $users = User::query()
            ->whereNotNull('two_factor_secret')
            ->whereNull('two_factor_confirmed_at')
            ->where('updated_at', '<', $cutoff)
            ->get();

        $count = 0;
        foreach ($users as $user) {
            // Explicit assignment - two_factor_secret fillable
            // nahi hai, aur confirmed_at yahan pehle se null hai.
            $user->two_factor_secret = null;
            $user->two_factor_recovery_codes = null;
            $user->save();
            $count++;
        }

        Log::info('Purged unconfirmed two-factor secrets', ['count' => $count, 'older_than' => $cutoff->toDateString()]);
        $this->info("Purged {$count} unconfirmed two-factor secret(s) older than 7 days.");

        return self::SUCCESS;
    }
}
