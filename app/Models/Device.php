<?php

namespace App\Models;

use App\Services\DeviceSettings;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Device extends Model
{
    /**
     * Verification modes (select box on the device add/edit form,
     * 2026-12-04). Default is Thumb (Fingerprint) only.
     *
     * Honest hardware note: the ZKTeco K40 Pro has fingerprint + card
     * only — NO face camera. 'face' and 'face_card' are offered for a
     * future face-capable device and are labelled "(needs a
     * face-capable device)" in the form; selecting one on a K40 Pro
     * shows a warning. Never claim face verification works on a K40.
     */
    public const VERIFICATION_MODES = [
        'fingerprint' => 'Thumb (Fingerprint) only',
        'card' => 'Card only',
        'face' => 'Face only (needs a face-capable device)',
        'fingerprint_card' => 'Fingerprint + Card (both required)',
        'face_card' => 'Face + Card (both required, needs a face-capable device)',
    ];

    /** Factors each mode requires before a punch counts as verified. */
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
        // Device Offline Alert (2026-12-04): per-device threshold
        // override (null = global default) and per-device alert
        // on/off — both are admin form fields.
        'offline_threshold_minutes',
        'offline_alerts_enabled',
        'is_active',
        // Round 3 (Team 2 P2): 'last_seen_at' is NOT mass-assignable —
        // only a real ingestion run may update it (never a form or a
        // mass-assignment write). It is set only by explicit assignment
        // in the ingestion flow.
        // Same rule for the offline episode columns (2026-12-04):
        // 'offline_since' and 'offline_alert_sent_at' are written
        // ONLY by the devices:check-offline command — a form or a
        // mass-assignment write must never be able to fake (or clear)
        // an offline episode.
    ];

    // TEAM 2 FIX (full retest 2026-12-03): casts were missing entirely —
    // is_active came back as int, port as string, last_seen_at as string.
    // Added so the IT dashboard can compare last_seen_at with Carbon
    // and treat is_active/port as their real types.
    protected $casts = [
        'is_active' => 'boolean',
        'port' => 'integer',
        'last_seen_at' => 'datetime',
        'offline_threshold_minutes' => 'integer',
        'offline_alerts_enabled' => 'boolean',
        'offline_since' => 'datetime',
        'offline_alert_sent_at' => 'datetime',
        // ADMS (2026-12-06): strict comm-key mode — see
        // verifyCommKey() below. `comm_key_hash` is deliberately NOT
        // in $fillable and NOT cast: the hash is set only by explicit
        // assignment in DeviceController, never by mass-assignment.
        'require_comm_key' => 'boolean',
    ];

    /** Human label for the device's verification mode. */
    public function verificationModeLabel(): string
    {
        return self::VERIFICATION_MODES[$this->verification_mode ?? 'fingerprint']
            ?? self::VERIFICATION_MODES['fingerprint'];
    }

    /** Factors this device's mode requires (1 = single, 2 = dual). */
    public function requiredFactors(): array
    {
        return self::VERIFICATION_MODE_FACTORS[$this->verification_mode ?? 'fingerprint']
            ?? ['fingerprint'];
    }

    public function requiresDualVerification(): bool
    {
        return count($this->requiredFactors()) > 1;
    }

    public function verificationModeUsesFace(): bool
    {
        return in_array('face', $this->requiredFactors(), true);
    }

    /**
     * True when this device is a K40 Pro (or K40 family) — which has
     * NO face camera. A face mode selected on it can never verify.
     */
    public function faceUnsupportedOnThisDevice(): bool
    {
        return $this->verificationModeUsesFace()
            && str_contains(strtolower((string) $this->model), 'k40');
    }

    /**
     * ADMS comm-key check (2026-12-06).
     *
     * The stored value is the SHA-256 hash of the shared secret — the
     * plaintext is never stored, so a presented key is hashed the
     * same way and compared in constant time. No hash stored means
     * no key was ever set, so nothing can match (returns false).
     *
     * NOTE: real K40 Pro firmware sends NO key in its ADMS push
     * requests (the protocol has no authentication), so this method
     * is only reached when a key was actually presented — see
     * AdmsPushController for when that happens.
     */
    public function verifyCommKey(?string $presented): bool
    {
        if ($presented === null || $presented === '' || empty($this->comm_key_hash)) {
            return false;
        }

        return hash_equals((string) $this->comm_key_hash, hash('sha256', $presented));
    }

    /**
     * ADMS IP allowlist check (2026-12-06).
     *
     * The push must come from the device's configured IP — but only
     * when one is configured. An empty ip_address means the device
     * was registered without an IP yet, so the check passes and the
     * serial allowlist is the only gate (the admin is expected to
     * fill the IP in on the device edit page).
     */
    public function ipMatches(?string $remoteIp): bool
    {
        if (empty($this->ip_address)) {
            return true;
        }

        return $remoteIp !== null && $remoteIp === $this->ip_address;
    }

    /**
     * M-17 (2026-12-07): is ADMS-push device ki IP abhi khaali
     * hai? Device registration par IP lazmi hai (DeviceController
     * store/update: `required_if:connection_type,adms_push`), lekin
     * purani rows ya type badalne par khaali IP reh sakti hai - tab
     * ipMatches() har IP ko pass kar deta hai aur sirf serial hi
     * gate rehta hai. WHAT THIS IS FOR: device page par warning
     * dikhane ka code-side hook (IP khaali ho to warning) - view
     * isay parh kar warning dikhaye. WHAT THIS IS NOT FOR: yeh
     * khud push ko block NAHI karta - cdata() ka ipMatches() hi
     * gate hai; yeh sirf batata hai ke warning dikhani hai.
     */
    public function admsIpMissing(): bool
    {
        return $this->connection_type === 'adms_push' && empty($this->ip_address);
    }

    /**
     * Evaluate the factors a device actually reported for one punch
     * against this device's mode. Returns the factors to store and
     * the status: 'verified' (every required factor present),
     * 'incomplete' (dual mode, fewer factors arrived — the punch is
     * KEPT and FLAGGED, the missing factor is NEVER faked), or
     * 'not_applicable' (no device factors at all). The real ingestion
     * implementation (IngestDevicePunches) must call this — it must
     * never invent a second factor.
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
    // OFFLINE is decided from last_seen_at ONLY — the last real punch
    // / heartbeat / ADMS contact. This server cannot ping the campus
    // LAN, so no live reachability is ever claimed: "Online" here
    // means "contacted within its threshold", and every badge is
    // shown next to the actual last-seen time so it is verifiable.
    // A device that has NEVER been seen is not offline — it shows
    // "Never seen" until its first contact.
    // -----------------------------------------------------------------

    /** Minutes without contact before this device counts as OFFLINE: per-device override, else the global default (15). */
    public function offlineThresholdMinutes(): int
    {
        return $this->offline_threshold_minutes ?? DeviceSettings::threshold();
    }

    /** May this device fire an offline alert? Global switch AND per-device switch must both be on. */
    public function offlineAlertsEnabled(): bool
    {
        return DeviceSettings::alertsEnabled() && (bool) ($this->offline_alerts_enabled ?? true);
    }

    /**
     * Offline status for badges: 'inactive' (not monitored),
     * 'never_seen' (no contact ever — not flagged offline),
     * 'online' (seen within its threshold) or 'offline' (last seen
     * longer ago than its threshold).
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

    public function isOffline(?Carbon $now = null): bool
    {
        return $this->offlineStatus($now) === 'offline';
    }
}
