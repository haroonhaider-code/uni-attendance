<?php

// Yeh file: biometric device ka record (masalan ZKTeco K40 Pro) — kaunsa device,
// kis mode par, kab aakhri dafa contact hua. AttendancePunch se judi hai
// (punch device_serial se match hota hai) aur offline alerts yahan se chalte hain.

namespace App\Models;

use App\Services\DeviceSettings;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Device — campus mein laga biometric device.
 * Verification mode, offline status aur last-seen time yahan se milta hai.
 */
class Device extends Model
{
    /**
     * Verification modes (device add/edit form par select box, 2026-12-04).
     * Default sirf Thumb (Fingerprint) hai.
     *
     * Hardware ki imandari wali baat: ZKTeco K40 Pro mein sirf fingerprint +
     * card hai — face camera NAHI hai. 'face' aur 'face_card' aane wale
     * face-capable device ke liye diye gaye hain aur form mein "(needs a
     * face-capable device)" likha hota hai; K40 Pro par inhen select karne
     * par warning aati hai — K40 par face verification ka dawa kabhi na karein.
     */
    public const VERIFICATION_MODES = [
        'fingerprint' => 'Thumb (Fingerprint) only',
        'card' => 'Card only',
        'face' => 'Face only (needs a face-capable device)',
        'fingerprint_card' => 'Fingerprint + Card (both required)',
        'face_card' => 'Face + Card (both required, needs a face-capable device)',
    ];

    /** Har mode ko punch verified manne ke liye kaunse factors chahiye. */
    public const VERIFICATION_MODE_FACTORS = [
        'fingerprint' => ['fingerprint'],
        'card' => ['card'],
        'face' => ['face'],
        'fingerprint_card' => ['fingerprint', 'card'],
        'face_card' => ['face', 'card'],
    ];

    protected $fillable = [
        'name',
        'brand',
        'model',
        'serial',
        'ip_address',
        'port',
        'connection_type',
        'verification_mode',
        // Device Offline Alert (2026-12-04): per-device threshold override
        // (null = global default) aur per-device alert on/off — dono admin
        // form ke fields hain.
        'offline_threshold_minutes',
        'offline_alerts_enabled',
        'is_active',
        // 'last_seen_at' mass-assignable NAHI hai — sirf asal ingestion run
        // hi isay update kar sakta hai (kabhi form ya mass-assignment write
        // se nahi). Yeh sirf ingestion flow mein explicit assignment se set
        // hota hai.
        // Offline episode columns ke liye bhi wahi rule (2026-12-04):
        // 'offline_since' aur 'offline_alert_sent_at' SIRF devices:check-offline
        // command likhta hai — form ya mass-assignment write se kabhi offline
        // episode jaali (ya clear) nahi ho sakta. Yeh columns sirf command
        // likhta hai, koi form nahi.
    ];

    // Casts hain taake is_active bool, port integer aur last_seen_at Carbon
    // mile — warna IT dashboard last_seen_at ko Carbon se compare nahi kar
    // sakta tha aur is_active/port ghalat type mein aate the. Casts ke
    // baghair dashboard ke time comparisons ghalat ho jate the.
    protected $casts = [
        'is_active' => 'boolean',
        'port' => 'integer',
        'last_seen_at' => 'datetime',
        'offline_threshold_minutes' => 'integer',
        'offline_alerts_enabled' => 'boolean',
        'offline_since' => 'datetime',
        'offline_alert_sent_at' => 'datetime',
    ];

    /** Is device ke verification mode ka insani label. */
    public function verificationModeLabel(): string
    {
        return self::VERIFICATION_MODES[$this->verification_mode ?? 'fingerprint']
            ?? self::VERIFICATION_MODES['fingerprint'];
    }

    /** Is device ke mode ko kaunse factors chahiye (1 = single, 2 = dual). */
    public function requiredFactors(): array
    {
        return self::VERIFICATION_MODE_FACTORS[$this->verification_mode ?? 'fingerprint']
            ?? ['fingerprint'];
    }

    /** Kya is device ke mode mein dual verification chahiye (2 factors)? */
    public function requiresDualVerification(): bool
    {
        return count($this->requiredFactors()) > 1;
    }

    /** Kya is device ka mode face verification use karta hai? */
    public function verificationModeUsesFace(): bool
    {
        return in_array('face', $this->requiredFactors(), true);
    }

    /**
     * Sach hai jab yeh device K40 Pro (ya K40 family) ho — jis mein face
     * camera NAHI hai. Us par face mode select karne se verification kabhi poori nahi ho sakti.
     */
    public function faceUnsupportedOnThisDevice(): bool
    {
        return $this->verificationModeUsesFace()
            && str_contains(strtolower((string) $this->model), 'k40');
    }

    /**
     * Device ne ek punch ke liye jo factors report kiye, unhen is device ke
     * mode se milata hai. Return karta hai store karne wale factors aur
     * status: 'verified' (har required factor maujood), 'incomplete' (dual
     * mode mein kam factors aaye — punch RAKHA jata hai aur FLAG kiya jata
     * hai, missing factor kabhi jaali nahi banaya jata), ya 'not_applicable'
     * (device se koi factor hi nahi aaya). Asal ingestion (IngestDevicePunches)
     * ko yeh method call karni chahiye — usay kabhi doosra factor khud se
     * nahi banana.
     */
    public function evaluateVerification(array $reportedFactors): array
    {
        $reported = array_values(array_unique(array_map('strtolower', array_map('trim', $reportedFactors))));
        $required = $this->requiredFactors();

        if ($reported === []) {
            return ['factors' => null, 'status' => 'not_applicable'];
        }

        $missing = array_diff($required, $reported);

        return [
            'factors' => implode(',', $reported),
            'status' => $missing === [] ? 'verified' : 'incomplete',
        ];
    }

    // -----------------------------------------------------------------
    // Device Offline Alert (2026-12-04)
    //
    // OFFLINE sirf last_seen_at se tay hota hai — aakhri asal punch /
    // heartbeat / ADMS contact. Yeh server campus LAN ko ping nahi kar
    // sakta, is liye live reachability ka dawa kabhi nahi kiya jata:
    // yahan "Online" ka matlab hai "threshold ke andar contact hua", aur
    // har badge ke saath asal last-seen time dikhaya jata hai taake verify
    // ho sake. Kabhi contact na hua ho to device offline nahi — pehle
    // contact tak "Never seen" dikhata hai.
    // -----------------------------------------------------------------

    /** Kitne minute bina contact ke device OFFLINE mana jaye: per-device override, warna global default (15). */
    public function offlineThresholdMinutes(): int
    {
        return $this->offline_threshold_minutes ?? DeviceSettings::threshold();
    }

    /** Kya yeh device offline alert bhej sakta hai? Global switch AUR per-device switch dono ON hone chahiye. */
    public function offlineAlertsEnabled(): bool
    {
        return DeviceSettings::alertsEnabled() && (bool) ($this->offline_alerts_enabled ?? true);
    }

    /**
     * Badge ke liye offline status: 'inactive' (monitor nahi ho raha),
     * 'never_seen' (kabhi contact nahi hua — offline flag nahi lagta),
     * 'online' (threshold ke andar dekha gaya) ya 'offline' (aakhri contact
     * threshold se pehle ka hai).
     */
    public function offlineStatus(?Carbon $now = null): string
    {
        if (! $this->is_active) {
            return 'inactive';
        }

        if ($this->last_seen_at === null) {
            return 'never_seen';
        }

        $now ??= Carbon::now();

        return Carbon::parse($this->last_seen_at)->lt($now->copy()->subMinutes($this->offlineThresholdMinutes()))
            ? 'offline'
            : 'online';
    }

    /** Kya yeh device is waqt offline hai (threshold se zyada der se koi contact nahi)? */
    public function isOffline(?Carbon $now = null): bool
    {
        return $this->offlineStatus($now) === 'offline';
    }
}
