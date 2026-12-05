<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Device;
use App\Models\User;
use App\Notifications\DeviceOfflineNotification;
use App\Services\AlertMailer;
use App\Services\DeviceSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Device Offline Alert (2026-12-04).
 *
 * Runs every 5 minutes (routes/console.php). A device counts as
 * OFFLINE when its last_seen_at is older than its threshold
 * (per-device override, else the global default of 15 minutes from
 * Device Settings).
 *
 * HONEST RULE: offline is decided from last_seen_at ONLY — the last
 * real punch / heartbeat / ADMS contact. This server cannot ping the
 * campus LAN, so NO ping / TCP probe is ever attempted and no live
 * reachability is claimed. A device that has NEVER been seen
 * (last_seen_at NULL) is NOT flagged offline — it shows "Never
 * seen" until its first contact.
 *
 * NO SPAM: one alert per offline episode. The episode is tracked on
 * the device (offline_since + offline_alert_sent_at — command-only
 * columns, never form-writable). A second run while the device is
 * still offline sends nothing. When the device is seen again, the
 * episode is cleared and ONE recovery alert goes out.
 *
 * Every alert goes two ways: in-app (database notification to Admin
 * + IT, HR only when Device Settings says so) AND email via
 * AlertMailer — which enforces the per-type email toggle and, while
 * SMTP is OFF (MAIL_MAILER=log), logs the email as pending instead
 * of faking a send. An email failure never kills this command.
 *
 *   php artisan devices:check-offline
 */
class CheckDeviceOffline extends Command
{
    protected $signature = 'devices:check-offline';

    protected $description = 'Flag devices not seen for their offline threshold (last_seen_at only — never a live ping) and alert Admin + IT once per offline episode; log recovery when a device is seen again.';

    public function handle(): int
    {
        $now = now();
        $checked = 0;
        $newOffline = 0;
        $recovered = 0;
        $alertsSent = 0;
        $emailOutcomes = [];

        // Deactivated devices are not monitored: silently close any
        // open episode (no recovery alert — it did not come back, it
        // was switched off).
        $cleared = 0;
        foreach (Device::where('is_active', false)->whereNotNull('offline_since')->get() as $device) {
            $device->offline_since = null;
            $device->offline_alert_sent_at = null;
            $device->save();
            $cleared++;
        }
        if ($cleared > 0) {
            Log::info("devices:check-offline — closed {$cleared} offline episode(s) for deactivated device(s).");
        }

        foreach (Device::where('is_active', true)->orderBy('name')->get() as $device) {
            try {
                $checked++;

                // Never seen = not offline. A brand-new device shows
                // "Never seen" on the Devices page until its first
                // contact; flagging it offline would be a guess.
                if ($device->last_seen_at === null) {
                    continue;
                }

                $threshold = $device->offlineThresholdMinutes();
                $wentOfflineAt = $device->last_seen_at->copy()->addMinutes($threshold);

                if ($now->lt($wentOfflineAt)) {
                    // Seen within the threshold: online. If an episode
                    // was open, the device has recovered — clear it and
                    // send ONE recovery alert.
                    if ($device->offline_since !== null) {
                        $device->offline_since = null;
                        $device->offline_alert_sent_at = null;
                        $device->save();
                        $recovered++;
                        // Master Report 8 P2: a recovery ('back online')
                        // alert is an alert like any other — it goes out
                        // only when this device's alerts are enabled
                        // (global switch + per-device switch). Without
                        // this check a device whose alerts were switched
                        // off mid-episode still emailed on recovery.
                        if ($device->offlineAlertsEnabled()) {
                            $this->sendAlert($device, 'online', $emailOutcomes);
                        }
                    }

                    continue;
                }

                // Offline: open the episode the first time it is seen.
                if ($device->offline_since === null) {
                    $device->offline_since = $wentOfflineAt;
                    $device->save();
                    $newOffline++;
                    AuditLog::record('device.went_offline', $device, null, [
                        'device_name' => $device->name,
                        'last_seen_at' => $device->last_seen_at->toDateTimeString(),
                        'threshold_minutes' => $threshold,
                        'offline_since' => $wentOfflineAt->toDateTimeString(),
                    ]);
                }

                // One alert per episode: nothing while an alert for
                // this episode already went out.
                if ($device->offline_alert_sent_at !== null) {
                    continue;
                }

                if (! $device->offlineAlertsEnabled()) {
                    // Alerts off for this device (global or per-device)
                    // — leave offline_alert_sent_at null so the alert
                    // goes out on the next run if alerts are turned
                    // back on mid-episode.
                    continue;
                }

                // Master Report 10 P1-3: offline_alert_sent_at is
                // set when the alert was actually delivered IN-APP —
                // the in-app notification IS the delivery while SMTP
                // is OFF. The old rule also demanded the email outcome
                // be 'sent'/'disabled', so with SMTP off (the normal
                // state today) the timestamp was NEVER set and every
                // 5-minute run re-notified Admin + IT for the same
                // episode (bell spam). The email outcome is still
                // recorded honestly ('smtp_off' — never faked) in the
                // notification data and the audit log; it just no
                // longer gates the in-app delivery timestamp.
                $delivered = $this->sendAlert($device, 'offline', $emailOutcomes);
                if ($delivered) {
                    $device->offline_alert_sent_at = $now;
                    $device->save();
                    $alertsSent++;
                } else {
                    Log::warning('devices:check-offline — alert for device '.$device->name.' was not delivered; it will be retried on a later run.');
                }
            } catch (\Throwable $e) {
                // One bad device must never kill the whole check.
                Log::error('devices:check-offline failed for a device', [
                    'device_id' => $device->id,
                    'device_name' => $device->name,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $emailSummary = collect($emailOutcomes)->countBy()->map(fn ($c, $s) => "{$s}: {$c}")->implode(', ');
        $this->info("Checked {$checked} active device(s): {$newOffline} newly offline, {$alertsSent} offline alert(s) sent, {$recovered} recovered." . ($emailSummary !== '' ? " Email outcomes — {$emailSummary}." : ' No emails attempted.'));

        return self::SUCCESS;
    }

    /**
     * Send one alert both ways: email first (AlertMailer never
     * throws and never fakes a send), then the in-app notification
     * carrying the email outcome, so the recipient sees exactly
     * what happened to the email. Returns true when the alert was
     * actually DELIVERED IN-APP: the notification reached at least
     * one recipient. The email outcome does NOT gate this — while
     * SMTP is OFF the email is honestly 'smtp_off' (logged +
     * audit-logged, never faked), and gating on it meant the
     * timestamp was never set and every 5-minute run re-notified
     * the same episode (Master Report 10 P1-3). An email 'failed'
     * is likewise logged/audited but does not re-spam the bell:
     * the in-app notification already reached the recipients, and
     * the failure is visible in the logs and the notification
     * data. False only when NOBODY got the in-app notification
     * (no recipients), so the caller leaves
     * offline_alert_sent_at NULL and retries on a later run.
     */
    protected function sendAlert(Device $device, string $status, array &$emailOutcomes): bool
    {
        $recipients = $this->alertRecipients();
        $lastSeen = $device->last_seen_at
            ? $device->last_seen_at->format('d M Y, h:i A').' ('.$device->last_seen_at->diffForHumans().')'
            : 'never';

        if ($status === 'online') {
            $subject = "Device back online: {$device->name}";
            $lines = [
                "Device {$device->name} ({$device->brand} {$device->model}) is back online.",
                "Last seen: {$lastSeen}.",
                'This status comes from the last contact with the device — the server cannot ping the campus LAN.',
            ];
        } else {
            $subject = "Device offline: {$device->name}";
            $lines = [
                "Device {$device->name} ({$device->brand} {$device->model}) has not been seen for over {$device->offlineThresholdMinutes()} minutes.",
                "Last seen: {$lastSeen}.",
                'Check the device, its LAN cable and the campus network. This status comes from the last contact with the device — the server cannot ping the campus LAN.',
            ];
        }

        // Master Report 8 P2: the per-user email_notifications
        // opt-in (users.email_notifications) decides who gets the
        // EMAIL. An opted-out recipient still gets the in-app
        // notification below — only the email is withheld.
        // AlertMailer::send() re-checks the same opt-in per
        // recipient, so a direct call cannot bypass it either.
        $emailRecipients = $recipients
            ->filter(fn ($u) => (bool) ($u->email_notifications ?? false))
            ->values()
            ->all();

        $emailStatus = AlertMailer::send(
            'device_offline',
            $emailRecipients,
            $subject,
            $lines,
            route('devices.index'),
            'Open Devices'
        );
        $emailOutcomes[] = $emailStatus;

        $inAppDelivered = $recipients->isNotEmpty();
        if ($inAppDelivered) {
            Notification::send($recipients, new DeviceOfflineNotification($device->fresh(), $status, $emailStatus));
        }

        return $inAppDelivered;
    }

    /** Alert recipients: Admin (admin + super_admin) + IT logins with an email (active accounts only). HR only when Device Settings says so. */
    protected function alertRecipients(): \Illuminate\Support\Collection
    {
        $includeHr = DeviceSettings::includeHr();

        // NOTE: this list is the IN-APP recipients — the per-user
        // email_notifications opt-in does NOT filter it (an opted-out
        // user still gets the in-app notification). The opt-in is
        // applied to the EMAIL recipients only, in sendAlert() below
        // and again inside AlertMailer::send().
        // Master Report 8 P1-27: role + active are filtered IN THE
        // QUERY, not in PHP — a login counts when EITHER its own
        // role or its linked employee record's role is Admin
        // (admin/super_admin) / IT (HR too when Device Settings
        // says so), and it is active when it has no linked employee
        // record or that record is active
        // (User::isActiveAccount() rule, expressed as a query so
        // the list is never built in memory first).
        // FIX (2026-12-05, DeviceOfflineAlertTest failures 3+4):
        // 'super_admin' MUST be listed alongside 'admin' — the app
        // treats both as Admin (User::isAdmin() / effectiveRole():
        // admin rank 2, super_admin rank 3), and the real admin
        // login (incl. the seeded haroon@uni.local) is
        // 'super_admin'. With only ['admin', 'it'] here, a
        // super_admin login — and its linked employee record, whose
        // role defaults to 'employee' — matched NEITHER side of the
        // query, so the admin got NO in-app notification while the
        // command still reported the alert delivered (the IT login
        // alone made the recipients list non-empty, which is what
        // sets offline_alert_sent_at). The same list feeds the
        // employee-role side via orWhereHas, so a super_admin
        // employee record is covered too.
        $roles = ['admin', 'super_admin', 'it'];
        if ($includeHr) {
            $roles[] = 'hr';
        }

        return User::query()
            ->whereNotNull('email')
            ->where('email', '<>', '')
            ->where(function ($q) use ($roles) {
                $q->whereIn('role', $roles)
                    ->orWhereHas('employee', fn ($e) => $e->whereIn('role', $roles));
            })
            ->where(function ($q) {
                $q->whereDoesntHave('employee')
                    ->orWhereHas('employee', fn ($e) => $e->where('is_active', true));
            })
            ->with('employee')
            ->get();
    }
}
