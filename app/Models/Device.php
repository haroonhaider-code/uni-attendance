<?php

namespace App\Models;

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
        'is_active',
        // Round 3 (Team 2 P2): 'last_seen_at' is NOT mass-assignable —
        // only a real ingestion run may update it (never a form or a
        // mass-assignment write). It is set only by explicit assignment
        // in the ingestion flow.
    ];

    // TEAM 2 FIX (full retest 2026-12-03): casts were missing entirely —
    // is_active came back as int, port as string, last_seen_at as string.
    // Added so the IT dashboard can compare last_seen_at with Carbon
    // and treat is_active/port as their real types.
    protected $casts = [
        'is_active' => 'boolean',
        'port' => 'integer',
        'last_seen_at' => 'datetime',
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
}
