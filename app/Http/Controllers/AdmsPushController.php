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
 * WHAT THIS IS FOR: the HTTP surface the K40 Pro talks to — the
 * device polls GET /iclock/getrequest for commands, handshakes on
 * GET /iclock/cdata, and pushes attendance lines to POST
 * /iclock/cdata?table=ATTLOG. This controller only resolves and
 * authenticates the device (serial allowlist, IP allowlist, optional
 * comm key); the punch work itself lives in AdmsIngestionService.
 *
 * WHAT THIS IS NOT FOR: this is NOT a login and NOT an admin page —
 * the routes are PUBLIC because a fingerprint terminal cannot log
 * in. It is NOT a user-sync endpoint: OPERLOG (user info) is
 * accepted with OK but nothing is stored from it, and ATTPHOTO
 * (face photos) is refused outright — templates and images are
 * NEVER stored, logged or transmitted (docs/BIOMETRIC-POLICY.md).
 * It is NOT a command channel either: getrequest always answers
 * OK (no commands are queued yet — a command queue is Phase 2).
 *
 * SECURITY (DEPLOY.md §7): the device is identified by its serial
 * against the `devices` table; a push from an unknown serial, a
 * deactivated device, or a non-ADMS device is dropped (but answered
 * OK so the device stops retrying, and the attempt is recorded in
 * device_ingestion_logs). When the device has an IP configured, the
 * push must come from that IP. A comm key, when the request presents
 * one, must match the stored hash; `require_comm_key` makes the key
 * mandatory. Real K40 Pro firmware sends NO key in ADMS pushes —
 * the protocol has no authentication — so the key is an extra layer,
 * not the only one; the LAN-only firewall rule (TCP 4370 / the web
 * port reachable only from the campus LAN) is the other half and
 * lives outside this code. Request bodies are NEVER written to the
 * application log — only the serial and counts.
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
     * is always plain OK — and the contact itself updates
     * last_seen_at, which is what the offline badge reads.
     */
    public function getrequest(Request $request): Response
    {
        $serial = $this->serialFrom($request);

        if ($serial === null) {
            return $this->ok();
        }

        $device = Device::where('serial', $serial)->first();

        if ($device === null) {
            // Unknown serial — answer OK so the device does not
            // retry forever, but record the attempt (serial only,
            // never the payload).
            Log::warning('ADMS getrequest from unknown device serial', ['serial' => $serial]);

            return $this->ok();
        }

        // Contact hua — last_seen_at update karein (explicit
        // assignment; form ya mass-assignment se kabhi nahi).
        $device->last_seen_at = now();
        $device->save();

        return $this->ok();
    }

    /**
     * Device handshake (GET /iclock/cdata).
     *
     * The device calls this when it (re)connects. The server does
     * not request device options yet (no GET OPTION exchange) — plain
     * OK is enough for the K40 Pro to start pushing. If a firmware
     * ever refuses to push on a bare OK, the morning transcript will
     * show what it asked for and this endpoint grows the option
     * exchange then — not before.
     */
    public function cdataGet(Request $request): Response
    {
        $serial = $this->serialFrom($request);

        if ($serial !== null) {
            $device = Device::where('serial', $serial)->first();

            if ($device !== null) {
                $device->last_seen_at = now();
                $device->save();
            }
        }

        return $this->ok();
    }

    /**
     * Device data push (POST /iclock/cdata).
     *
     * table=ATTLOG → punches, handled by AdmsIngestionService.
     * table=OPERLOG → user-info sync; answered OK, nothing stored
     * (enrolment happens on the device and is synced as an employee
     * record only — never as a template).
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

        if (! $device->is_active) {
            $this->logRejection($device, $serial, DeviceIngestionLog::REASON_DEVICE_INACTIVE, null);
            Log::warning('ADMS push from deactivated device', ['serial' => $serial, 'table' => $table]);

            return $this->ok();
        }

        if ($device->connection_type !== 'adms_push') {
            $this->logRejection($device, $serial, DeviceIngestionLog::REASON_WRONG_CONNECTION_TYPE, null);
            Log::warning('ADMS push for a non-ADMS device', ['serial' => $serial, 'connection_type' => $device->connection_type]);

            return $this->ok();
        }

        // IP allowlist: device ki IP set hai to push usi IP se aana
        // lazmi hai. IP set nahi hai to check skip (device abhi
        // register hua hai, IP baad mein lagti hai). Yeh check
        // serial ke baad is liye hai ke ghalat IP se aane wali
        // koshish ka device pata ho.
        if (! $device->ipMatches($request->ip())) {
            $this->logRejection($device, $serial, DeviceIngestionLog::REASON_IP_MISMATCH, null);
            Log::warning('ADMS push IP mismatch', ['serial' => $serial, 'remote_ip' => $request->ip()]);

            return response('Unauthorized', 401)->header('Content-Type', 'text/plain');
        }

        // Comm key: real firmware ADMS push mein key NAHI bhejta
        // (protocol mein authentication hai hi nahi), is liye key
        // na bhejna aam baat hai aur theek hai — jab tak
        // require_comm_key on na ho. Key bheji gayi to match hona
        // lazmi hai; ghalat key 401 hai, chahe require on ho ya na.
        $presentedKey = $request->header('X-ADMS-Key') ?? $request->query('key');

        if ($presentedKey !== null && ! $device->verifyCommKey((string) $presentedKey)) {
            $this->logRejection($device, $serial, DeviceIngestionLog::REASON_COMM_KEY_MISMATCH, null);
            Log::warning('ADMS push comm key mismatch', ['serial' => $serial]);

            return response('Unauthorized', 401)->header('Content-Type', 'text/plain');
        }

        if ($presentedKey === null && (bool) $device->require_comm_key) {
            $this->logRejection($device, $serial, DeviceIngestionLog::REASON_COMM_KEY_REQUIRED, null);
            Log::warning('ADMS push without required comm key', ['serial' => $serial]);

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
            Log::info('ADMS OPERLOG ignored — user info is never stored from a device push', ['serial' => $serial]);

            return $this->ok();
        }

        if ($table === 'ATTPHOTO') {
            $this->logRejection($device, $serial, DeviceIngestionLog::REASON_REFUSED_PAYLOAD, null);
            Log::warning('ADMS ATTPHOTO refused — face photos are never accepted', ['serial' => $serial]);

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
