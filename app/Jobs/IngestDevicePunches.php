<?php

namespace App\Jobs;

use App\Models\Device;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * ADMS/SDK ingestion STUB (Admin fix, role testing 2026-12-03).
 *
 * Skeleton only: the job is dispatchable and queueable so the wiring
 * (routes → controller → job) exists and can be filled in once the K40
 * Pro has been tested on site, but handle() deliberately does NO
 * network call, reads NO punches, writes NO rows and updates NO
 * last_seen_at. It only logs that ingestion is not yet live. Any
 * future real implementation must replace this body — and must update
 * last_seen_at only after a real, successful device contact.
 *
 * DUAL VERIFICATION (Master Report 8 P1): the live implementation
 * MUST build every punch through punchAttributes() below, which calls
 * $device->evaluateVerification() with the factors the device ACTUALLY
 * reported (e.g. the ADMS VerifyType / SDK verify mode) and stores the
 * returned factors + status. A dual-mode punch with only one factor is
 * stored as 'incomplete' and flagged on the Attendance page — the
 * missing factor must NEVER be invented or assumed (never pass the
 * device's REQUIRED factors in as the reported ones). Manual punches
 * (AttendancePunchController::store) and correction punches
 * (PunchCorrectionRequestController::finalApprove) already set
 * verification_status 'not_applicable' with no factors — device
 * punches are the only path that ever evaluates factors, and this
 * helper is that path.
 */
class IngestDevicePunches implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Round 5 fix (Technical P1-6): the job had no retry/timeout
    // limits — a hung device call retried forever (default: until the
    // queue gave up) and a slow one held a worker indefinitely. 3
    // tries, 120 seconds each; after that the job goes to the failed
    // table where it can be inspected (php artisan queue:failed)
    // instead of silently looping. (The body is still the STUB below
    // until the on-site K40 Pro test — the limits are set now so the
    // real implementation inherits them.)
    public $tries = 3;
    public $timeout = 120;

    public function __construct(public int $deviceId)
    {
    }

    public function handle(): void
    {
        $device = Device::find($this->deviceId);

        Log::warning('Device ingestion not yet live — on-site K40 Pro test pending', [
            'device_id' => $this->deviceId,
            'device_name' => $device?->name,
            'connection_type' => $device?->connection_type,
            'ip_address' => $device?->ip_address,
        ]);

        // STUB: nothing else happens here — no ADMS/SDK call, no punches,
        // no fake data, no last_seen_at update.
        //
        // DUAL VERIFICATION (Master Report 8 P1): when the real
        // implementation replaces this stub, every punch it creates
        // MUST go through self::punchAttributes() below — that is the
        // one place evaluateVerification() is called for device
        // punches. See that method's docblock for the no-faking rule.
    }

    /**
     * Master Report 8 P1 — build the attributes for ONE device punch,
     * with its verification evaluated, never faked.
     *
     * $reportedFactors are ONLY the factors the device actually
     * reported for this punch (e.g. ['fingerprint'] from the ADMS
     * VerifyType). evaluateVerification() compares them against the
     * device's mode: 'verified' when every required factor is
     * present, 'incomplete' when a dual-mode punch arrived with one
     * factor, 'not_applicable' when the device reported none at all.
     * Master Report 10: verification_factors / verification_status
     * are NOT mass-assignable on AttendancePunch — the caller must
     * create() with the fillable keys only and then assign these two
     * explicitly (see AutoCheckoutService / the correction
     * controller), never pass this whole array to create().
     * The caller stores the returned factors + status verbatim —
     * passing the device's required factors here to "complete" a
     * punch would forge a verification that never happened.
     */
    public static function punchAttributes(Device $device, array $reportedFactors, string $employeeId, string $punchTime, string $punchType): array
    {
        $verification = $device->evaluateVerification($reportedFactors);

        return [
            'employee_id' => $employeeId,
            'punch_time' => $punchTime,
            'punch_type' => $punchType,
            'source' => 'biometric',
            'device_serial' => $device->serial,
            'verification_factors' => $verification['factors'],
            'verification_status' => $verification['status'],
        ];
    }
}
