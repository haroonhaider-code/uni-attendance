<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One pushed attendance line and what happened to it (Haroon,
 * 2026-12-06 - ADMS ingestion build).
 *
 * WHAT THIS IS FOR: the debuggable record of every line a device
 * pushes to /iclock/cdata - accepted (a punch was stored), duplicate
 * (the same punch was already on file), or rejected (unknown PIN,
 * inactive employee, out-of-window time, malformed line, unknown
 * device). The ingestion-status page lists the recent rows, so when
 * a punch does not appear on the Attendance page the admin can see
 * exactly why instead of guessing.
 *
 * WHAT THIS IS NOT FOR: this is NOT the punch itself - accepted
 * punches live in `attendance_punches` (this row is only the receipt).
 * It is NOT an audit log (admin actions live in `audit_logs`), and
 * it NEVER holds fingerprint templates or images: `raw_line` is the
 * verbatim tab-separated punch line only (PIN, time, status, verify
 * code), and any template/image payload is rejected by the endpoint
 * before it reaches this table (see docs/BIOMETRIC-POLICY.md).
 */
class DeviceIngestionLog extends Model
{
    use Prunable;

    /**
     * Retention (L-13, 2026-12-07): ingestion receipts are kept 90
     * days, then pruned by the daily `model:prune` schedule
     * (routes/console.php). WHAT THIS IS FOR: the table grows one
     * row per pushed line, so without pruning it grows forever.
     * WHAT THIS IS NOT FOR: this is NOT the punch record - accepted
     * punches live in `attendance_punches` and are never pruned by
     * this; only the per-line receipt is dropped after 90 days.
     */
    public function prunable()
    {
        return static::query()->where('created_at', '<', now()->subDays(90));
    }
    /** Result values - `result` is one of these, never free text. */
    public const RESULT_ACCEPTED = 'accepted';
    public const RESULT_DUPLICATE = 'duplicate';
    public const RESULT_REJECTED = 'rejected';

    public const RESULTS = [
        self::RESULT_ACCEPTED,
        self::RESULT_DUPLICATE,
        self::RESULT_REJECTED,
    ];

    /** Machine-readable reasons (stored in `reason`, shown on the status page). */
    public const REASON_UNKNOWN_DEVICE = 'unknown_device';
    public const REASON_DEVICE_INACTIVE = 'device_inactive';
    public const REASON_WRONG_CONNECTION_TYPE = 'wrong_connection_type';
    public const REASON_IP_MISMATCH = 'ip_mismatch';
    public const REASON_COMM_KEY_MISMATCH = 'comm_key_mismatch';
    public const REASON_COMM_KEY_REQUIRED = 'comm_key_required';
    // Red-team Group F (R8, 2026-12-09): a push to a secured ADMS
    // device with no IP configured - fail-closed, same 401 as an IP
    // mismatch. Kept separate from ip_mismatch so the admin can see
    // the fix is "set the IP", not "fix the sender IP".
    public const REASON_IP_MISSING = 'ip_missing';
    // Red-team Group F (R11, 2026-12-09): the device reported a
    // verify code it cannot have produced (face/palm on a K40
    // family device), a verify code the app does not model at all,
    // or a punch that breaks the in/out alternation the manual
    // punch path already enforces.
    public const REASON_VERIFY_UNSUPPORTED = 'verify_not_supported';
    public const REASON_INVALID_VERIFY = 'invalid_verify';
    public const REASON_SEQUENCE_VIOLATION = 'sequence_violation';
    public const REASON_UNKNOWN_EMPLOYEE = 'unknown_employee';
    public const REASON_EMPLOYEE_INACTIVE = 'employee_inactive';
    // H-1 (2026-12-07): punch rejected because the employee never
    // gave biometric consent - consent is checked at ingestion, not
    // just recorded on the employee form.
    public const REASON_NO_CONSENT = 'no_biometric_consent';
    public const REASON_OUT_OF_WINDOW = 'out_of_window';
    public const REASON_INVALID_LINE = 'invalid_line';
    public const REASON_DUPLICATE = 'duplicate';
    public const REASON_IGNORED_TABLE = 'ignored_table';
    public const REASON_REFUSED_PAYLOAD = 'refused_payload';

    protected $fillable = [
        'device_id',
        'serial',
        'employee_pin',
        'punch_time',
        'result',
        'reason',
        'raw_line',
    ];

    protected $casts = [
        'punch_time' => 'datetime',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /** Human label for the result, as shown on the status page. */
    public function resultLabel(): string
    {
        return match ($this->result) {
            self::RESULT_ACCEPTED => 'Accepted',
            self::RESULT_DUPLICATE => 'Duplicate - already on file',
            self::RESULT_REJECTED => 'Rejected',
            default => ucfirst((string) $this->result),
        };
    }

    /** Human label for the reason, as shown on the status page. */
    public function reasonLabel(): string
    {
        return match ($this->reason) {
            self::REASON_UNKNOWN_DEVICE => 'Unknown device serial - not registered in Devices',
            self::REASON_DEVICE_INACTIVE => 'Device is deactivated',
            self::REASON_WRONG_CONNECTION_TYPE => 'Device is not an ADMS-push device',
            self::REASON_IP_MISMATCH => 'Push came from a different IP than the device IP',
            self::REASON_IP_MISSING => 'No IP is set for this device - set the device IP before it can accept pushes',
            self::REASON_COMM_KEY_MISMATCH => 'Comm key did not match',
            self::REASON_COMM_KEY_REQUIRED => 'Comm key is required for this device but none was sent',
            self::REASON_VERIFY_UNSUPPORTED => 'Verify code is not possible on this device (for example face on a K40 Pro, which has no face camera)',
            self::REASON_INVALID_VERIFY => 'Verify code is unknown - the device reported a verification method the system does not model',
            self::REASON_SEQUENCE_VIOLATION => 'Punch breaks the in/out sequence - the punch before or after it is the same type',
            self::REASON_UNKNOWN_EMPLOYEE => 'PIN is not an employee in the system',
            self::REASON_EMPLOYEE_INACTIVE => 'Employee is deactivated',
            self::REASON_NO_CONSENT => 'Employee has not given biometric consent',
            self::REASON_OUT_OF_WINDOW => 'Punch time is outside the ±window (device clock may be wrong)',
            self::REASON_INVALID_LINE => 'Line could not be parsed',
            self::REASON_DUPLICATE => 'Same punch already stored',
            self::REASON_IGNORED_TABLE => 'Table is not ATTLOG - ignored, nothing stored',
            self::REASON_REFUSED_PAYLOAD => 'Payload refused - templates/images are never accepted',
            default => (string) ($this->reason ?? '-'),
        };
    }
}
