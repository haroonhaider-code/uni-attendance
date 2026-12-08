<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\DeviceIngestionLog;
use App\Services\AdmsIngestionService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * ADMS push endpoints for ZKTeco devices (Haroon, 2026-12-06).
 *
 * WHAT THIS IS FOR: the HTTP surface the K40 Pro talks to - the
 * device polls GET /iclock/getrequest for commands, handshakes on
 * GET /iclock/cdata, and pushes attendance lines to POST
 * /iclock/cdata?table=ATTLOG. This controller only resolves and
 * authenticates the device (serial allowlist, IP allowlist, optional
 * comm key); the punch work itself lives in AdmsIngestionService.
 *
 * WHAT THIS IS NOT FOR: this is NOT a login and NOT an admin page -
 * the routes are PUBLIC because a fingerprint terminal cannot log
 * in. It is NOT a user-sync endpoint: OPERLOG (user info) is
 * accepted with OK but nothing is stored from it, and ATTPHOTO
 * (face photos) is refused outright - templates and images are
 * NEVER stored, logged or transmitted (docs/BIOMETRIC-POLICY.md).
 * It is NOT a command channel either: getrequest always answers
 * OK (no commands are queued yet - a command queue is Phase 2).
 *
 * SECURITY (DEPLOY.md §7, red-team Group F R1 + R8, 2026-12-09):
 * the device is identified by its serial against the `devices`
 * table, but the serial is an IDENTIFIER, never a secret - a push
 * from a serial alone is refused. A secured ADMS device needs all
 * three: a known serial, a push from its configured IP (an empty
 * IP matches nothing - fail-closed), and the per-device comm key
 * presented (X-ADMS-Key header or ?key=) and matching the stored
 * hash. Devices that predate this fix are flagged legacy by
 * migration 2026_12_09_000001 and keep working during their grace
 * period (a presented key must still match, a set IP is still
 * enforced) until an admin secures them - the device page shows a
 * blocking warning until then. HMAC challenge: the K40 Pro ADMS
 * firmware sends no challenge and no key in its pushes (the
 * protocol has no authentication), so no HMAC exchange is possible
 * on this firmware - the comm key + mandatory IP + LAN-only rule
 * is the achievable layer, and the first contact from a serial/IP
 * pair is logged as a warning so a new pair is never silent.
 * Request bodies are NEVER written to the application log - only
 * the serial and counts.
 */
class AdmsPushController extends Controller
{
    public function __construct(protected AdmsIngestionService $ingestion)
    {
    }

    /**
     * Device heartbeat / command poll.
     *
     * The device asks every few seconds whether the server has a
     * command for it. There is no command queue yet, so the answer
     * is always plain OK - and the contact itself updates
     * last_seen_at, which is what the offline badge reads.
     *
     * M-4 (2026-12-07): last_seen_at sirf tab update hoti hai jab
     * device waqai authenticated ho - wahi checks jo cdata()
     * karta hai (active, ADMS type, IP, comm key). Is se pehle
     * sirf serial jan'na kaafi tha, to koi bhi serial jan kar
     * device ko "online" dikha sakta tha aur offline alert
     * chup ho jata tha - deactivated ya ghalat-type device ke
     * liye bhi.
     */
    public function getrequest(Request $request): Response
    {
        $serial = $this->serialFrom($request);

        if ($serial === null) {
            return $this->ok();
        }

        $device = Device::where('serial', $serial)->first();

        if ($device === null) {
            // Unknown serial - answer OK so the device does not
            // retry forever, but record the attempt (serial only,
            // never the payload).
            Log::warning('ADMS getrequest from unknown device serial', ['serial' => $serial]);

            return $this->ok();
        }

        if (! $this->heartbeatAuth($device, $request, 'getrequest')) {
            return $this->ok();
        }

        // Contact hua - last_seen_at update karein (explicit
        // assignment; form ya mass-assignment se kabhi nahi).
        $device->last_seen_at = now();
        $device->save();

        return $this->ok();
    }

    /**
     * Device handshake (GET /iclock/cdata).
     *
     * The device calls this when it (re)connects. The server does
     * not request device options yet (no GET OPTION exchange) - plain
     * OK is enough for the K40 Pro to start pushing. If a firmware
     * ever refuses to push on a bare OK, the morning transcript will
     * show what it asked for and this endpoint grows the option
     * exchange then - not before.
     *
     * M-4 (2026-12-07): getrequest jaisa - last_seen_at sirf
     * authenticated device ke liye update hoti hai (heartbeatAuth).
     */
    public function cdataGet(Request $request): Response
    {
        $serial = $this->serialFrom($request);

        if ($serial !== null) {
            $device = Device::where('serial', $serial)->first();

            if ($device !== null && $this->heartbeatAuth($device, $request, 'cdataGet')) {
                $device->last_seen_at = now();
                $device->save();
            }
        }

        return $this->ok();
    }

    /**
     * Heartbeat auth (M-4, 2026-12-07; fail-closed Group F,
     * 2026-12-09): getrequest / cdataGet ke liye wahi device checks
     * jo cdata() ATTLOG push ke liye karta hai - active, ADMS-push
     * type, IP allowlist, comm key. WHAT THIS IS FOR: sirf waqai
     * device ki contact par last_seen_at update ho, taake offline
     * alert koi serial jan kar chupa na sake. WHAT THIS IS NOT FOR:
     * yeh punch authentication NAHI hai - punch ka kaam
     * AdmsIngestionService karta hai; yeh sirf heartbeat /
     * handshake ki last_seen_at update ka gate hai. Fail hone
     * par bhi jawab OK hota hai (device retry na kare), sirf
     * last_seen_at update nahi hoti aur warning log hoti hai.
     */
    protected function heartbeatAuth(Device $device, Request $request, string $endpoint): bool
    {
        return $this->authenticateAdmsDevice($device, $request, $endpoint) === null;
    }

    /**
     * Red-team Group F (R1 + R8, 2026-12-09): the ONE device auth
     * check for every iclock endpoint - heartbeat (getrequest /
     * cdataGet) and push (cdata) both call this, so a hole fixed
     * in one place cannot survive in the other.
     *
     * Returns null when the device is authenticated, else the
     * DeviceIngestionLog reason for the refusal. Order: active,
     * ADMS-push type, IP allowlist (fail-closed - an empty IP
     * matches nothing on a secured device; a legacy device with
     * an empty IP is the only exception, and only during grace),
     * comm key (a secured device must present a matching key; a
     * legacy device needs none, but a presented key must match).
     * The first contact ever from a serial (last_seen_at still
     * null) is logged as a warning with the remote IP - a
     * first-seen serial/IP pair is never silent.
     *
     * WHAT THIS IS NOT FOR: yeh punch validation NAHI hai - PIN,
     * consent, window, dedupe aur verify code AdmsIngestionService
     * dekhta hai. Yeh sirf device ki pehchan hai.
     */
    protected function authenticateAdmsDevice(Device $device, Request $request, string $endpoint): ?string
    {
        if (! $device->is_active) {
            Log::warning('ADMS '.$endpoint.' from deactivated device', ['serial' => $device->serial]);

            return DeviceIngestionLog::REASON_DEVICE_INACTIVE;
        }

        if ($device->connection_type !== 'adms_push') {
            Log::warning('ADMS '.$endpoint.' for a non-ADMS device', ['serial' => $device->serial, 'connection_type' => $device->connection_type]);

            return DeviceIngestionLog::REASON_WRONG_CONNECTION_TYPE;
        }

        if (! $device->admsIpCheckPasses($request->ip())) {
            $reason = empty($device->ip_address) && ! $device->isAdmsLegacyInsecure()
                ? DeviceIngestionLog::REASON_IP_MISSING
                : DeviceIngestionLog::REASON_IP_MISMATCH;
            Log::warning('ADMS '.$endpoint.' IP check failed', ['serial' => $device->serial, 'remote_ip' => $request->ip(), 'reason' => $reason]);

            return $reason;
        }

        $presentedKey = $request->header('X-ADMS-Key') ?? $request->query('key');

        if (! $device->admsCommKeyCheckPasses($presentedKey !== null ? (string) $presentedKey : null)) {
            $reason = $presentedKey !== null
                ? DeviceIngestionLog::REASON_COMM_KEY_MISMATCH
                : DeviceIngestionLog::REASON_COMM_KEY_REQUIRED;
            Log::warning('ADMS '.$endpoint.' comm key check failed', ['serial' => $device->serial, 'reason' => $reason]);

            return $reason;
        }

        if ($device->isAdmsLegacyInsecure()) {
            Log::warning('ADMS '.$endpoint.' from legacy insecure device - serial-only grace period, secure this device', ['serial' => $device->serial, 'remote_ip' => $request->ip()]);
        }

        // Pehli contact: device kabhi dekha hi nahi gaya - serial /
        // IP ka pehla joda warning ke saath log karo, taake admin ko
        // pata chale ke ek naya pair pehli baar aaya hai.
        if ($device->last_seen_at === null) {
            Log::warning('ADMS first contact from a serial/IP pair', ['serial' => $device->serial, 'remote_ip' => $request->ip(), 'endpoint' => $endpoint]);
        }

        return null;
    }

    /**
     * Device data push (POST /iclock/cdata).
     *
     * table=ATTLOG → punches, handled by AdmsIngestionService.
     * table=OPERLOG → user-info sync; answered OK, nothing stored
     * (enrolment happens on the device and is synced as an employee
     * record only - never as a template).
     * table=ATTPHOTO → face photos; refused, nothing stored, ever.
     * Any other table → answered OK, ignored, recorded.
     */
    public function cdata(Request $request): Response
    {
        $serial = $this->serialFrom($request);
        $table = strtoupper((string) $request->query('table', ''));

        $device = $serial !== null ? Device::where('serial', $serial)->first() : null;

        // Device ki pehchan: serial devices table mein hona lazmi hai.
        // Unknown serial ko OK jawab de kar drop karte hain (device
        // retry karna band kar de) aur koshish record karte hain.
        if ($device === null) {
            $this->logRejection(null, $serial, DeviceIngestionLog::REASON_UNKNOWN_DEVICE, null);
            Log::warning('ADMS push from unknown device serial', ['serial' => $serial, 'table' => $table]);

            return $this->ok();
        }

        // Device ki pehchan: serial devices table mein hona lazmi hai
        // - lekin serial sirf pehchan hai, secret nahi. Asal auth
        // authenticateAdmsDevice() karta hai (Group F, 2026-12-09):
        // active + ADMS-push type + IP allowlist (fail-closed) +
        // comm key (secured device par lazmi). Deactivated / ghalat
        // type par OK jawab de kar drop karte hain (device retry
        // karna band kar de); auth fail (IP / key) par 401 hai.
        $authReason = $this->authenticateAdmsDevice($device, $request, 'cdata');

        if ($authReason !== null) {
            $this->logRejection($device, $serial, $authReason, null);

            if (in_array($authReason, [DeviceIngestionLog::REASON_DEVICE_INACTIVE, DeviceIngestionLog::REASON_WRONG_CONNECTION_TYPE], true)) {
                return $this->ok();
            }

            return response('Unauthorized', 401)->header('Content-Type', 'text/plain');
        }

        // Sirf ATTLOG mein punches hote hain. OPERLOG user-info hai
        // (store nahi karte), ATTPHOTO face photo hai (kabhi store
        // nahi karte). Dono ko OK jawab dete hain taake device retry
        // na kare, aur record karte hain ke kya ignore/refuse hua.
        if ($table === 'ATTLOG') {
            $this->ingestion->ingestAttlog($device, (string) $request->getContent());

            return $this->ok();
        }

        if ($table === 'OPERLOG') {
            $this->logRejection($device, $serial, DeviceIngestionLog::REASON_IGNORED_TABLE, null);
            Log::info('ADMS OPERLOG ignored - user info is never stored from a device push', ['serial' => $serial]);

            return $this->ok();
        }

        if ($table === 'ATTPHOTO') {
            $this->logRejection($device, $serial, DeviceIngestionLog::REASON_REFUSED_PAYLOAD, null);
            Log::warning('ADMS ATTPHOTO refused - face photos are never accepted', ['serial' => $serial]);

            return $this->ok();
        }

        $this->logRejection($device, $serial, DeviceIngestionLog::REASON_IGNORED_TABLE, null);
        Log::info('ADMS unknown table ignored', ['serial' => $serial, 'table' => $table]);

        return $this->ok();
    }

    /** Serial from the SN query param (the ADMS allowlist key). */
    protected function serialFrom(Request $request): ?string
    {
        $serial = trim((string) $request->query('SN', ''));

        return $serial === '' ? null : $serial;
    }

    /** The ADMS answer: plain OK, text/plain. */
    protected function ok(): Response
    {
        return response('OK', 200)->header('Content-Type', 'text/plain');
    }

    /** One ingestion-log row for a push rejected before any line was read. */
    protected function logRejection(?Device $device, ?string $serial, string $reason, ?string $rawLine): void
    {
        DeviceIngestionLog::create([
            'device_id' => $device?->id,
            'serial' => $serial,
            'employee_pin' => null,
            'punch_time' => null,
            'result' => DeviceIngestionLog::RESULT_REJECTED,
            'reason' => $reason,
            'raw_line' => $rawLine,
        ]);
    }
}
