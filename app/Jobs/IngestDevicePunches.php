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
 * Device ingestion job (ADMS live since 2026-12-06; SDK pull still a stub).
 *
 * WHAT THIS IS FOR: the queued pull half of ingestion. It is
 * dispatched from the ingestion-status page ("Request ingestion").
 * For an ADMS-push device there is nothing to pull - punches arrive
 * on their own at POST /iclock/cdata, so the job just records that
 * fact and returns. For an SDK-pull device it is the place a real
 * TCP 4370 pull would run - but NO ZKTeco SDK library is installed
 * in this environment, so the job honestly logs that the pull is
 * unavailable instead of faking a contact. A fake "success" here
 * would be worse than the stub: the admin would believe punches
 * were pulled when nothing happened.
 *
 * WHAT THIS IS NOT FOR: this job does NOT receive ADMS pushes
 * (AdmsPushController + AdmsIngestionService do that, on the HTTP
 * request itself, not via the queue) and does NOT touch
 * last_seen_at unless a real device contact happened - a queued job
 * that merely ran is not contact.
 *
 * DUAL VERIFICATION (Master Report 8 P1): every punch a real pull
 * creates MUST go through self::punchAttributes() below, which
 * calls $device->evaluateVerification() with the factors the device
 * ACTUALLY reported (e.g. the ADMS VerifyType / SDK verify mode)
 * and stores the returned factors + status. A dual-mode punch with
 * only one factor is stored as 'incomplete' and flagged on the
 * Attendance page - the missing factor must NEVER be invented or
 * assumed (never pass the device's REQUIRED factors in as the
 * reported ones). Manual punches (AttendancePunchController::store)
 * and correction punches (PunchCorrectionRequestController::
 * finalApprove) already set verification_status 'not_applicable'
 * with no factors - device punches are the only path that ever
 * evaluates factors, and this helper is that path.
 */
class IngestDevicePunches implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Round 5 fix (Technical P1-6): the job had no retry/timeout
    // limits - a hung device call retried forever (default: until the
    // queue gave up) and a slow one held a worker indefinitely. 3
    // tries, 120 seconds each; after that the job goes to the failed
    // table where it can be inspected (php artisan queue:failed)
    // instead of silently looping. (The body is still the STUB below
    // until the on-site K40 Pro test - the limits are set now so the
    // real implementation inherits them.)
    public $tries = 3;
    public $timeout = 120;

    public function __construct(public int $deviceId)
    {
    }

    public function handle(): void
    {
        $device = Device::find($this->deviceId);

        if ($device === null) {
            Log::warning('Device ingestion skipped - device no longer exists', [
                'device_id' => $this->deviceId,
            ]);

            return;
        }

        // ADMS-push device: punches arrive on their own at
        // POST /iclock/cdata - pull karne ko kuch nahi hai. Job
        // sirf ye record karti hai aur wapas jati hai; last_seen_at
        // ko haath nahi lagati (contact nahi hua, sirf job chali).
        if ($device->connection_type === 'adms_push') {
            Log::info('Device ingestion skipped - ADMS push-driven device, nothing to pull', [
                'device_id' => $device->id,
                'device_name' => $device->name,
                'serial' => $device->serial,
                'note' => 'Punches arrive via POST /iclock/cdata when the device pushes them.',
            ]);

            return;
        }

        // SDK pull: yahan asal TCP 4370 pull chalna chahiye - lekin
        // is environment mein koi ZKTeco SDK library installed nahi
        // hai, is liye pull ho hi nahi sakta. Jhooti "success" likhne
        // se behtar hai saaf likhna ke pull available nahi hai: admin
        // ko pata chalta hai ke punches ADMS push ya CSV se aane
        // chahiye, aur SDK pull tab aayega jab library install hogi.
        Log::warning('Device ingestion not available - no ZKTeco SDK library installed', [
            'device_id' => $device->id,
            'device_name' => $device->name,
            'connection_type' => $device->connection_type,
            'ip_address' => $device->ip_address,
            'note' => 'SDK pull is a stub until an SDK library is installed and wired here. No punches read, no data written, last_seen_at untouched.',
        ]);

        // STUB (SDK pull only): nothing else happens here - no ADMS/SDK
        // call, no punches, no fake data, no last_seen_at update.
        //
        // DUAL VERIFICATION (Master Report 8 P1): when the real SDK
        // pull replaces this stub, every punch it creates MUST go
        // through self::punchAttributes() below - that is the one
        // place evaluateVerification() is called for device punches.
        // See that method's docblock for the no-faking rule.
    }

    /**
     * Master Report 8 P1 - build the attributes for ONE device punch,
     * with its verification evaluated, never faked.
     *
     * $reportedFactors are ONLY the factors the device actually
     * reported for this punch (e.g. ['fingerprint'] from the ADMS
     * VerifyType). evaluateVerification() compares them against the
     * device's mode: 'verified' when every required factor is
     * present, 'incomplete' when a dual-mode punch arrived with one
     * factor, 'not_applicable' when the device reported none at all.
     * Master Report 10: verification_factors / verification_status
     * are NOT mass-assignable on AttendancePunch - the caller must
     * create() with the fillable keys only and then assign these two
     * explicitly (see AutoCheckoutService / the correction
     * controller), never pass this whole array to create().
     * The caller stores the returned factors + status verbatim -
     * passing the device's required factors here to "complete" a
     * punch would forge a verification that never happened.
     */
    public static function punchAttributes(Device $device, array $reportedFactors, string $employeeId, string $punchTime, string $punchType, string $source = 'biometric'): array
    {
        $verification = $device->evaluateVerification($reportedFactors);

        return [
            'employee_id' => $employeeId,
            'punch_time' => $punchTime,
            'punch_type' => $punchType,
            // Red-team Group F (R11, 2026-12-09): the caller passes
            // the true source - 'password' when the device reported
            // verify code 0 (keypad), 'biometric' otherwise. The
            // default stays 'biometric' so the old call sites keep
            // working, but a password punch must never be stored as
            // biometric again.
            'source' => $source,
            'device_serial' => $device->serial,
            'verification_factors' => $verification['factors'],
            'verification_status' => $verification['status'],
        ];
    }
}
