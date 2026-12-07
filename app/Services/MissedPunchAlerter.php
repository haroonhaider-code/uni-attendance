<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Employee;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Missed-punch alerts ka sender (Haroon, 2026-12-06).
 *
 * Dono alerts (missed check-in aur missed check-out) EK employee
 * ko jate hain - is liye bhejne ka tareeqa ek jagah hai, taake
 * do jagah likha hua rule kabhi drift na kare (wahi usool jo
 * WorkSchedule ka hai: ek rule, ek jagah).
 *
 * Tareeqa (CheckDeviceOffline::sendAlert() jaisa, lekin ek
 * employee ke liye):
 * - EMAIL pehle (AlertMailer - per-type toggle + SMTP-OFF rule
 *   wahan hai, kabhi fake send nahi), phir in-app notification
 *   us email ke jawab ke saath - recipient ko dikhta hai email ka
 *   kya bana ('smtp_off' waghera), kabhi chhupa "sent" nahi.
 * - EMAIL ke recipient: linked login ho to WOHI (us ki
 *   email_notifications opt-in ke saath - opt-out wala kabhi
 *   string fallback se bypass nahi hota); linked login NA ho to
 *   employee record ki email (plain string - AlertMailer use
 *   seedha bhejta hai, kyun ke caller ne use khud chuna hai).
 * - IN-APP: linked login ko hi jata hai (opt-in se azad - bell
 *   hamesha bajti hai, email sirf opt-in par).
 * - NULL wapas = kisi ko kuch nahi gaya (na linked login, na
 *   email address) - caller phir dedup claim wapas le (release)
 *   taake agli run phir try kar sake; alert kabhi hawa mein
 *   "bhej diya" nahi mana jata.
 * - Email fail ho to bhi command nahi girti: AlertMailer kabhi
 *   throw nahi karta, aur yahan bhi har ghalti pakri jati hai.
 */
class MissedPunchAlerter
{
    /**
     * @param callable $makeNotification fn (string $emailStatus): Notification
     * @return string|null AlertMailer ka email status, ya null jab koi recipient hi na ho.
     */
    public static function send(
        Employee $employee,
        string $alertType,
        string $auditAction,
        string $subject,
        array $lines,
        callable $makeNotification,
        array $auditDetails = [],
        ?string $actionUrl = null,
        ?string $actionLabel = null,
    ): ?string {
        $user = $employee->user;

        $emailRecipients = [];
        if ($user !== null) {
            // Linked login hai: email sirf us ki opt-in par.
            // (AlertMailer andar bhi yahi check karta hai - dohra
            // check jaan-boojh kar hai, taake seedha call bhi
            // opt-in bypass na kar sake.)
            if ((bool) ($user->email_notifications ?? false) && is_string($user->email) && filter_var($user->email, FILTER_VALIDATE_EMAIL) !== false) {
                $emailRecipients[] = $user;
            }
        } elseif (is_string($employee->email) && filter_var($employee->email, FILTER_VALIDATE_EMAIL) !== false) {
            // Koi login linked nahi: employee record ki email.
            $emailRecipients[] = $employee->email;
        }

        if ($user === null && $emailRecipients === []) {
            // Na login, na email - kisi ko kuch nahi ja sakta.
            return null;
        }

        $emailStatus = AlertMailer::send(
            $alertType,
            $emailRecipients,
            $subject,
            $lines,
            $actionUrl,
            $actionLabel
        );

        if ($user !== null) {
            try {
                $user->notify($makeNotification($emailStatus));
            } catch (\Throwable $e) {
                Log::error('MissedPunchAlerter - in-app notification failed', [
                    'employee_id' => $employee->employee_id,
                    'alert_type' => $alertType,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        AuditLog::record($auditAction, $employee, null, array_merge($auditDetails, [
            'email_status' => $emailStatus,
            'notified_user_id' => $user?->id,
        ]));

        return $emailStatus;
    }
}
