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
 * Har 5 minute mein chalti hai (routes/console.php). Koi device
 * OFFLINE tab mana jata hai jab us ki last_seen_at us ki threshold
 * se purani ho (pehle device ki apni setting, warna Device Settings
 * se global default 15 minute).
 *
 * HONEST RULE: offline sirf last_seen_at se tay hota hai — aakhri
 * asal punch / heartbeat / ADMS contact. Yeh server campus LAN ko
 * ping nahi kar sakta, is liye kabhi ping / TCP probe nahi hoti aur
 * live reachability ka dawa nahi kiya jata. Jo device KABHI dekhi
 * hi nahi gayi (last_seen_at NULL) us ko offline nahi kaha jata —
 * woh Devices page par "Never seen" dikhati hai, pehle contact tak.
 *
 * NO SPAM: ek offline episode par sirf ek alert. Episode device par
 * track hoti hai (offline_since + offline_alert_sent_at — sirf
 * command ke columns, form se kabhi nahi badalte). Jab tak device
 * offline hai, dobara run par kuch nahi jata. Jab device wapas
 * dikh jaye to episode clear ho jati hai aur EK recovery alert jata hai.
 *
 * Har alert do tareeqon se jata hai: in-app (database notification —
 * Admin + IT ko, HR ko sirf jab Device Settings kahe) AUR email
 * AlertMailer se — jo per-type email toggle lagata hai aur jab tak
 * SMTP OFF hai (MAIL_MAILER=log) to email ko pending log karta hai,
 * bhej diya aisa jhoot nahi bolta. Email fail ho jaye to bhi yeh command nahi marti.
 *
 *   php artisan devices:check-offline
 */
class CheckDeviceOffline extends Command
{
    protected $signature = 'devices:check-offline';

    protected $description = 'Flag devices not seen for their offline threshold (last_seen_at only — never a live ping) and alert Admin + IT once per offline episode; log recovery when a device is seen again.';

    /**
     * Offline check chalata hai: pehle deactivated devices ke khule episodes
     * band karta hai, phir har active device ki last_seen_at us ki threshold
     * se milata hai — nayi offline episode kholta hai, ek alert bhejta hai,
     * ya recovery par episode clear karta hai. Scheduler har 5 minute mein
     * chalata hai. Hamesha SUCCESS return karta hai — ek device kharab ho
     * to bhi baaki check hoti hain.
     */
    public function handle(): int
    {
        $now = now();
        $checked = 0;
        $newOffline = 0;
        $recovered = 0;
        $alertsSent = 0;
        $emailOutcomes = [];

        // Band (deactivated) devices par nazar nahi rakhi jati: koi khula
        // episode ho to chup chaap band kar do (koi recovery alert nahi —
        // woh wapas nahi aaya, us ko band kiya gaya tha).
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

                // Kabhi dekhi hi nahi gayi = offline nahi. Nayi device Devices
                // page par "Never seen" dikhati hai, pehle contact tak; us ko
                // offline kehna sirf andaza hota.
                if ($device->last_seen_at === null) {
                    continue;
                }

                $threshold = $device->offlineThresholdMinutes();
                $wentOfflineAt = $device->last_seen_at->copy()->addMinutes($threshold);

                if ($now->lt($wentOfflineAt)) {
                    // Threshold ke andar dekhi gayi: online. Agar koi episode
                    // khula tha to device wapas aa gayi hai — episode clear
                    // karo aur EK recovery alert bhejo.
                    if ($device->offline_since !== null) {
                        $device->offline_since = null;
                        $device->offline_alert_sent_at = null;
                        $device->save();
                        $recovered++;
                        // Master Report 8 P2: recovery ('back online')
                        // alert bhi ek alert hi hai — woh sirf tab jata hai
                        // jab is device ke alerts ON hon (global switch +
                        // device ki apni switch). Is check ke baghair jis
                        // device ke alerts episode ke beech mein band kar
                        // diye gaye hon, us ki recovery par phir bhi email chala jata.
                        if ($device->offlineAlertsEnabled()) {
                            $this->sendAlert($device, 'online', $emailOutcomes);
                        }
                    }

                    continue;
                }

                // Offline: episode pehli dafa kholo jab woh dikhe.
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

                // Ek episode par ek alert: jab is episode ka alert ja chuka ho
                // to kuch nahi bhejna.
                if ($device->offline_alert_sent_at !== null) {
                    continue;
                }

                if (! $device->offlineAlertsEnabled()) {
                    // Is device ke alerts band hain (global ya device ki apni
                    // switch) — offline_alert_sent_at null hi rehne do, taa ke
                    // agar alerts episode ke beech mein wapas ON kar diye jayen
                    // to agle run par alert chala jaye.
                    continue;
                }

                // Master Report 10 P1-3: offline_alert_sent_at tab set hoti
                // hai jab alert asal mein IN-APP deliver ho jaye — jab SMTP
                // OFF ho to in-app notification hi delivery hai. Purana rule
                // email ka natija bhi 'sent'/'disabled' mangta tha, is liye
                // SMTP off hone par (aaj ki aam halat) timestamp KABHI set
                // nahi hoti thi aur har 5-minute run par Admin + IT ko usi
                // episode ki dobara notification jati thi (bell spam). Email
                // ka natija phir bhi imaandari se ('smtp_off' — kabhi jhoot
                // nahi) notification data aur audit log mein likha jata hai;
                // bas woh ab in-app delivery ke timestamp ko
                // rokta nahi hai.
                $delivered = $this->sendAlert($device, 'offline', $emailOutcomes);
                if ($delivered) {
                    $device->offline_alert_sent_at = $now;
                    $device->save();
                    $alertsSent++;
                } else {
                    Log::warning('devices:check-offline — alert for device '.$device->name.' was not delivered; it will be retried on a later run.');
                }
            } catch (\Throwable $e) {
                // Ek kharab device se poora check kabhi nahi marna chahiye.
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
     * Ek alert dono tareeqon se bhejta hai: pehle email (AlertMailer
     * kabhi throw nahi karta aur kabhi jhoot nahi bolta), phir in-app
     * notification jis mein email ka natija bhi hota hai, taa ke lene
     * wala saaf dekh sake ke email ka kya hua. True return karta hai
     * jab alert asal mein IN-APP DELIVER ho jaye: notification kam se
     * kam ek recipient tak pahunch jaye. Email ka natija is ko nahi
     * rokta — jab SMTP OFF ho to email imaandari se 'smtp_off' hota hai
     * (log + audit log mein, kabhi jhoot nahi), aur us par rok lagane
     * se timestamp kabhi set nahi hoti thi aur har 5-minute run par
     * usi episode ki dobara notification jati thi (Master Report 10
     * P1-3). Email 'failed' bhi log/audit hota hai lekin bell ko
     * dobara spam nahi karta: in-app notification recipients tak
     * pahunch chuki hoti hai, aur failure logs aur notification data
     * mein nazar aata hai. False sirf tab jab KISI ko in-app
     * notification nahi mili (koi recipient nahi), is liye caller
     * offline_alert_sent_at NULL chhor deta hai aur agle run par dobara koshish hoti hai.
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

        // Master Report 8 P2: har user ki email_notifications opt-in
        // (users.email_notifications) tay karti hai ke EMAIL kis ko jaye.
        // Jo recipient opt-out hai us ko phir bhi neeche wali in-app
        // notification milti hai — sirf email roka jata hai.
        // AlertMailer::send() har recipient ke liye wohi opt-in dobara
        // check karta hai, is liye seedha call bhi us ko bypass nahi kar sakti.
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

    /** Alert kis ko jata hai: Admin (admin + super_admin) + IT logins jin ki email ho (sirf active accounts). HR sirf jab Device Settings kahe. */
    protected function alertRecipients(): \Illuminate\Support\Collection
    {
        $includeHr = DeviceSettings::includeHr();

        // NOTE: yeh list IN-APP recipients ki hai — har user ki email_notifications
        // opt-in is ko filter NAHI karti (opt-out user ko phir bhi in-app
        // notification milti hai). Opt-in sirf EMAIL recipients par lagti hai,
        // neeche sendAlert() mein aur phir AlertMailer::send() ke andar.
        // Wajah — kaun ko notification jati hai: device band hona IT ka kaam hai,
        // is liye IT ko khabar milti hai; Admin ko is liye ke woh poori system ka
        // zimmedar hai aur device theek karwana us ki nigraani mein hai. HR ko
        // sirf tab jab Device Settings mein includeHr ON ho — HR device theek nahi
        // karta, is liye default us ko alert nahi jata; university chahe to setting
        // se ON kar sakti hai (masalan jab attendance mutasir ho).
        // Master Report 8 P1-27: role + active QUERY mein filter hote hain, PHP
        // mein nahi — koi login tab gina jata hai jab YA to us ki apni role ya us
        // se linked employee record ki role Admin (admin/super_admin) / IT ho (HR
        // bhi jab Device Settings kahe), aur woh active tab hota hai jab us ka koi
        // linked employee record na ho ya woh record active ho (User::isActiveAccount()
        // ka rule, query mein likha hua, taa ke list pehle memory mein na banani pare).
        // FIX (2026-12-05, DeviceOfflineAlertTest failures 3+4): 'super_admin' ko
        // 'admin' ke saath likhna ZAROORI hai — app dono ko Admin manti hai
        // (User::isAdmin() / effectiveRole(): admin rank 2, super_admin rank 3), aur
        // asal admin login (seeded haroon@uni.local bhi) 'super_admin' hai. Sirf
        // ['admin', 'it'] likhne par super_admin login — aur us ka linked employee
        // record, jis ki role default 'employee' hoti hai — query ke kisi hisse se
        // match nahi karta tha, is liye admin ko KOI in-app notification nahi milti
        // thi, jab ke command phir bhi alert delivered batati thi (sirf IT login se
        // recipients list khaali nahi thi, aur wahi offline_alert_sent_at set karta
        // hai). Wahi list employee-role side ko bhi orWhereHas se milti hai, is liye
        // super_admin employee record bhi cover hota hai.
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
