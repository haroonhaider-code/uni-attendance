<?php

namespace App\Notifications;

use App\Models\Device;
use App\Services\AlertMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Device offline / back-online notification (2026-12-04).
 *
 * In-app ONLY (database channel) — the email twin goes through
 * AlertMailer (see CheckDeviceOffline), which enforces the
 * per-alert-type email toggle and the honest SMTP-OFF rule. This
 * notification carries the email outcome in its data ('email_status'
 * + a suffix in 'message') so the recipient can see exactly what
 * happened to the email — never a silent "sent".
 *
 * Sent from devices:check-offline (every 5 minutes): once per
 * offline episode ('offline'), and once when the device is seen
 * again ('online'). Recipients: Admin + IT (HR only when Device
 * Settings says so).
 */
class DeviceOfflineNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Device $device,
        public string $status, // offline | online
        public string $emailStatus = 'smtp_off', // AlertMailer status: sent | disabled | smtp_off | no_recipients | failed
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $device = $this->device;
        $lastSeen = $device->last_seen_at
            ? $device->last_seen_at->format('d M Y, h:i A').' ('.$device->last_seen_at->diffForHumans().')'
            : 'never';
        $threshold = $device->offlineThresholdMinutes();
        $emailText = AlertMailer::statusText($this->emailStatus);

        $message = $this->status === 'online'
            ? "Device {$device->name} is back ONLINE — last seen {$lastSeen}. (Email: {$emailText}.)"
            : "Device {$device->name} is OFFLINE — last seen {$lastSeen}, threshold {$threshold} min. No contact since then; check the device, cable and LAN. (Email: {$emailText}.)";

        return [
            'device_id' => $device->id,
            'device_name' => $device->name,
            'status' => $this->status,
            'last_seen_at' => $device->last_seen_at?->toDateTimeString(),
            'threshold_minutes' => $threshold,
            'email_status' => $this->emailStatus,
            'message' => $message,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
