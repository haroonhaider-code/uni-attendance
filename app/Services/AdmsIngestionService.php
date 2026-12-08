<?php

namespace App\Services;

use App\Jobs\IngestDevicePunches;
use App\Models\AttendancePunch;
use App\Models\Device;
use App\Models\DeviceIngestionLog;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * ADMS push ingestion (Haroon, 2026-12-06 - ADMS ingestion build).
 *
 * WHAT THIS IS FOR: turning the tab-separated attendance lines a
 * ZKTeco K40 Pro pushes to /iclock/cdata into real punches - parse
 * each line (PIN, punch time, status, verify code), resolve the PIN
 * to an employee, validate the punch time against the ±window, dedupe
 * against the punches already on file, and store the punch with the
 * verification the device ACTUALLY reported (never an invented
 * second factor). Every line gets a DeviceIngestionLog row so the
 * admin can see what arrived and why a punch did or did not land.
 *
 * WHAT THIS IS NOT FOR: this is NOT a device driver and NOT a live
 * connection to the machine - the device pushes to us over HTTP, we
 * never open a socket to it. It does NOT pull anything (SDK pull is
 * a separate, still-stubbed path in IngestDevicePunches), does NOT
 * enrol users, does NOT sync templates (templates stay on the
 * device - see docs/BIOMETRIC-POLICY.md), and does NOT accept any
 * payload except ATTLOG punch lines: OPERLOG/ATTPHOTO and anything
 * else is refused before it reaches here.
 *
 * Protocol (ZKTeco Push SDK / ADMS, public docs - see the class
 * constants below): POST /iclock/cdata?SN=<serial>&table=ATTLOG
 * with a body of tab-separated lines:
 *   PIN \t YYYY-MM-DD HH:MM:SS \t Status \t Verify \t WorkCode ...
 * Status: 0 = check-in, 1 = check-out, 2 = break-out, 3 = break-in,
 * 4 = overtime-in, 5 = overtime-out. Verify: 0 = password,
 * 1 = fingerprint, 2/3/4 = card, 5 = fingerprint+card,
 * 6 = fingerprint+password, 7 = card+password,
 * 8 = card+fingerprint+password, 15/255 = face, 25 = palm.
 * ASSUMPTION (flagged for the morning test): this mapping is from
 * the public protocol docs and open-source ADMS implementations -
 * the K40 Pro's own firmware is the final word, and the morning
 * transcript (device_ingestion_logs.raw_line) will confirm it.
 */
class AdmsIngestionService
{
    /**
     * Punch window in minutes (default 15) - a punch is accepted only
     * when the device time is within this many minutes of the server
     * time. Locked design: NO hard-coded +8h/-3h offset, device
     * timezone + NTP correct. The value is configurable in Device
     * Settings (adms_punch_window_minutes) so a store-and-forward
     * catch-up after an outage can widen it - the default stays 15.
     */
    public static function punchWindowMinutes(): int
    {
        return DeviceSettings::punchWindowMinutes();
    }

    /**
     * Red-team Group F (R11, 2026-12-09): verify codes the app
     * models at all. Anything outside this list is not a
     * verification method the system knows - the line is rejected
     * as invalid_verify instead of being stored with no factors
     * and an invented story.
     */
    public const KNOWN_VERIFY_CODES = [0, 1, 2, 3, 4, 5, 6, 7, 8, 15, 25, 255];

    /**
     * Red-team Group F (R11, 2026-12-09): can this device have
     * produced this verify code? Face (15 / 255) and palm (25)
     * are impossible on a K40-family device - it has no face
     * camera and no palm sensor - so such a line is forged or
     * misconfigured and is rejected. Any other known code is
     * possible on any device (fingerprint, card and keypad exist
     * on the whole family). An unknown model is not K40, so it
     * is not rejected here - the device page warning covers it.
     */
    public static function verifySupportedByDevice(Device $device, int $verify): bool
    {
        if (! in_array($verify, self::KNOWN_VERIFY_CODES, true)) {
            return false;
        }

        if ($device->isK40Family() && in_array($verify, [15, 25, 255], true)) {
            return false;
        }

        return true;
    }

    /**
     * Red-team Group F (R11, 2026-12-09): the true punch source
     * for a verify code. Verify 0 is the device keypad - a
     * password punch, stored as source 'password', never as
     * 'biometric'. Every other code involves a biometric or card
     * factor (6 and 7 mix password with fingerprint / card, but
     * the biometric factor is what verified the person), so they
     * stay 'biometric'. Card-only codes stay 'biometric' too -
     * pre-existing behaviour, out of this fix's scope.
     */
    public static function verifyToSource(int $verify): string
    {
        return $verify === 0 ? 'password' : 'biometric';
    }

    /**
     * Verify code (column 4 of the ATTLOG line) → the factors the
     * device actually reported. Only these factors are ever passed
     * to evaluateVerification() - a code the app does not model
     * (password, palm, unknown) maps to NO factors, so the punch is
     * stored as 'not_applicable' rather than credited with a
     * verification that never happened.
     *
     * NOTE (Roman Urdu): password (0) aur palm (25) ko hum factor
     * nahi mante - app ke paas sirf fingerprint / card / face hain.
     * Agar device aisa code bhejta hai jo hum nahi jante, to factors
     * khaali rehte hain aur punch 'not_applicable' hoti hai; koi
     * factor kabhi andaze se nahi lagaya jata.
     */
    public static function verifyToFactors(int $verify): array
    {
        return match ($verify) {
            1 => ['fingerprint'],
            2, 3, 4 => ['card'],
            5, 8 => ['fingerprint', 'card'],
            // 6 = fingerprint + password: password app ka factor
            // nahi hai, sirf fingerprint record hota hai.
            6 => ['fingerprint'],
            // 7 = card + password: sirf card record hota hai.
            7 => ['card'],
            15, 255 => ['face'],
            default => [],
        };
    }

    /**
     * Status code (column 3) → punch_type. The app only stores
     * in/out, so break and overtime states fold into them: leaving
     * (break-out, check-out, overtime-out) is 'out', returning
     * (check-in, break-in, overtime-in) is 'in'. The raw status
     * stays in the ingestion log's raw_line, so the fold is always
     * auditable and never hidden.
     */
    public static function statusToPunchType(int $status): ?string
    {
        return match ($status) {
            0, 3, 4 => 'in',
            1, 2, 5 => 'out',
            default => null,
        };
    }

    /**
     * Parse ONE ATTLOG line. Returns null when the line is malformed
     * (too few fields, empty PIN, unparseable time, unknown status)
     * - the caller logs it as invalid and moves on; one bad line
     * never aborts the whole push.
     *
     * NOTE: device tab-separated bhejta hai; kuch firmware lines ke
     * aakhir mein extra fields bhi bhejti hain (WorkCode waghera) -
     * pehle 4 fields hi kaam ke hain, baaki ignore hote hain. Line
     * ke aakhir ka \r (Windows line ending) bhi saaf kar diya jata
     * hai, warna time parse nahi hota.
     */
    public static function parseAttlogLine(string $line): ?array
    {
        $parts = explode("\t", trim($line, "\r\n"));

        if (count($parts) < 4) {
            return null;
        }

        $pin = trim((string) $parts[0]);
        $timeRaw = trim((string) $parts[1]);
        $status = filter_var(trim((string) $parts[2]), FILTER_VALIDATE_INT);
        $verify = filter_var(trim((string) $parts[3]), FILTER_VALIDATE_INT);

        if ($pin === '' || $status === false || $verify === false) {
            return null;
        }

        // Device ka time uski local time hai - app ka timezone
        // Asia/Karachi hai aur device ki clock bhi PKT par honi
        // chahiye (locked design: device timezone + NTP correct).
        // Koi offset add/subtract nahi hota.
        try {
            $punchTime = Carbon::createFromFormat('Y-m-d H:i:s', $timeRaw);
        } catch (\Throwable) {
            return null;
        }

        if ($punchTime === false) {
            return null;
        }

        $punchType = self::statusToPunchType($status);

        if ($punchType === null) {
            return null;
        }

        return [
            'pin' => $pin,
            'punch_time' => $punchTime,
            'status' => $status,
            'verify' => $verify,
            'punch_type' => $punchType,
        ];
    }

    /**
     * Ingest a whole ATTLOG body for one (already resolved) device.
     * Returns counts: accepted / duplicates / rejected.
     *
     * Har line ka faisla alag hota hai - ek reject hui line baaki
     * lines ko nahi rokti. Punch sirf tab banta hai jab: PIN ka
     * employee maujood hai AUR active hai AUR us ne biometric
     * consent di hui hai (H-1), punch time ±window ke andar hai,
     * aur wohi punch pehle se file mein nahi hai - exact time par
     * bhi, aur 60 second ki window ke andar bhi (M-7; device
     * retry par wohi punch 1 second ke farq se dobara bhejta hai).
     * Dedupe ke liye device_serial + employee_id + punch_time +
     * punch_type par unique index bhi hai, to race mein bhi
     * duplicate nahi banta.
     *
     * last_seen_at sirf tab update hoti hai jab device se waqai
     * contact hua - yeh method call hona hi contact ka saboot hai.
     * Request ka poora body kabhi log nahi hota (DEPLOY.md §7) -
     * sirf counts aur serial log hote hain; har line ka record
     * device_ingestion_logs mein hai.
     */
    public function ingestAttlog(Device $device, string $body, ?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $windowMinutes = self::punchWindowMinutes();

        $accepted = 0;
        $duplicates = 0;
        $rejected = 0;

        // \r\n aur \n dono chalte hain; khaali lines lines nahi hain.
        $lines = preg_split('/\r\n|\n|\r/', $body) ?: [];

        foreach ($lines as $rawLine) {
            $rawLine = trim((string) $rawLine, "\r\n");

            if ($rawLine === '') {
                continue;
            }

            $parsed = self::parseAttlogLine($rawLine);

            if ($parsed === null) {
                $this->logLine($device, null, null, DeviceIngestionLog::RESULT_REJECTED, DeviceIngestionLog::REASON_INVALID_LINE, $rawLine);
                $rejected++;
                continue;
            }

            $employee = Employee::where('employee_id', $parsed['pin'])->first();

            if ($employee === null) {
                $this->logLine($device, $parsed['pin'], $parsed['punch_time'], DeviceIngestionLog::RESULT_REJECTED, DeviceIngestionLog::REASON_UNKNOWN_EMPLOYEE, $rawLine);
                $rejected++;
                continue;
            }

            if (! (bool) $employee->is_active) {
                $this->logLine($device, $parsed['pin'], $parsed['punch_time'], DeviceIngestionLog::RESULT_REJECTED, DeviceIngestionLog::REASON_EMPLOYEE_INACTIVE, $rawLine);
                $rejected++;
                continue;
            }

            // H-1 (2026-12-07): biometric consent is ENFORCED here,
            // not just recorded on the employee form. Bina consent
            // ke fingerprint punch kabhi record nahi hota - reject
            // karo aur log mein wajah likho, taake admin ko pata
            // chale ke punch kyun nahi aaya (consent form se deni
            // hai, phir device dobara bhej dega ya HR manual punch
            // karega). Yeh check is_active ke bilkul baad hai.
            if (! $employee->hasBiometricConsent()) {
                $this->logLine($device, $parsed['pin'], $parsed['punch_time'], DeviceIngestionLog::RESULT_REJECTED, DeviceIngestionLog::REASON_NO_CONSENT, $rawLine);
                Log::warning('ADMS punch rejected - no biometric consent', [
                    'serial' => $device->serial,
                    'employee_id' => $parsed['pin'],
                ]);
                $rejected++;
                continue;
            }

            // Window check - device time vs server time. Koi hard-coded
            // offset nahi: dono clocks PKT par honi chahiye; agar
            // device ki clock ghalat hai to punch reject hogi aur
            // status page par wajah dikhegi (device clock theek karein).
            $diffMinutes = abs($now->diffInMinutes($parsed['punch_time'], true));

            if ($diffMinutes > $windowMinutes) {
                $this->logLine($device, $parsed['pin'], $parsed['punch_time'], DeviceIngestionLog::RESULT_REJECTED, DeviceIngestionLog::REASON_OUT_OF_WINDOW, $rawLine);
                $rejected++;
                continue;
            }

            // R11 (2026-12-09): device ke verify code par bharosa
            // nahi - code ko device ki capabilities se milao. Jo
            // code app janti hi nahi, woh invalid hai; face ya palm
            // K40 family par namumkin hai (na camera hai, na sensor),
            // is liye aisi line forged ya ghalat-configured hai.
            // Dono reject hote hain - punch kabhi store nahi hota.
            if (! in_array($parsed['verify'], self::KNOWN_VERIFY_CODES, true)) {
                $this->logLine($device, $parsed['pin'], $parsed['punch_time'], DeviceIngestionLog::RESULT_REJECTED, DeviceIngestionLog::REASON_INVALID_VERIFY, $rawLine);
                $rejected++;
                continue;
            }

            if (! self::verifySupportedByDevice($device, $parsed['verify'])) {
                $this->logLine($device, $parsed['pin'], $parsed['punch_time'], DeviceIngestionLog::RESULT_REJECTED, DeviceIngestionLog::REASON_VERIFY_UNSUPPORTED, $rawLine);
                Log::warning('ADMS punch rejected - verify code not possible on this device', [
                    'serial' => $device->serial,
                    'employee_id' => $parsed['pin'],
                    'verify' => $parsed['verify'],
                    'model' => $device->model,
                ]);
                $rejected++;
                continue;
            }

            $punchTimeString = $parsed['punch_time']->format('Y-m-d H:i:s');

            // M-7 (2026-12-07): time-window dedup - device aksar
            // wohi punch dobara bhej deta hai (retry), sirf 1 second
            // ke farq se, to exact-timestamp check use pakad nahi
            // pata. Is liye pehle 60-second window check: usi
            // employee ki usi type (in/out) ki punch agar is time
            // ke 60 second ke andar pehle se file mein hai, to yeh
            // dobara bheji hui line hai - duplicate, nayi punch
            // nahi. Device_serial yahan nahi dekhte: doosri machine
            // se 60 second ke andar wohi in/out bhi waqai duplicate
            // hi hota hai (ek banda do jagah ek saath punch nahi
            // karta).
            $windowStart = $parsed['punch_time']->copy()->subSeconds(60)->format('Y-m-d H:i:s');
            $windowEnd = $parsed['punch_time']->copy()->addSeconds(60)->format('Y-m-d H:i:s');
            $nearDuplicate = AttendancePunch::where('employee_id', $parsed['pin'])
                ->where('punch_type', $parsed['punch_type'])
                ->whereBetween('punch_time', [$windowStart, $windowEnd])
                ->exists();

            if ($nearDuplicate) {
                $this->logLine($device, $parsed['pin'], $parsed['punch_time'], DeviceIngestionLog::RESULT_DUPLICATE, DeviceIngestionLog::REASON_DUPLICATE, $rawLine);
                $duplicates++;
                continue;
            }

            // Dedupe: pehle check, phir unique index race ke liye
            // catch - dono raaste 'duplicate' par khatam hote hain,
            // punch kabhi do baar nahi banta.
            $exists = AttendancePunch::where('device_serial', $device->serial)
                ->where('employee_id', $parsed['pin'])
                ->where('punch_time', $punchTimeString)
                ->where('punch_type', $parsed['punch_type'])
                ->exists();

            if ($exists) {
                $this->logLine($device, $parsed['pin'], $parsed['punch_time'], DeviceIngestionLog::RESULT_DUPLICATE, DeviceIngestionLog::REASON_DUPLICATE, $rawLine);
                $duplicates++;
                continue;
            }

            // R11 (2026-12-09): in/out alternation - manual punch
            // wali check (AttendancePunchController::store), dono
            // taraf. Is time se pehle ki latest punch aur is time
            // ke baad ki pehli punch, dono ko isi type se mukhtalif
            // hona lazmi hai - In ke baad In ya Out ke baad Out
            // namumkin sequence hai aur reject hoti hai, store
            // nahi hoti. Dedupe se BAAD mein hai, taake device ki
            // dobara bheji line duplicate hi rahe (sequence
            // violation nahi). Pehli punch Out bhi ho sakti hai -
            // manual path ke bar-aks yahan pehle se In hona lazmi
            // nahi (device ki pehli punch ya khoi hui In), sirf
            // alternation lazmi hai.
            $latestBefore = AttendancePunch::where('employee_id', $parsed['pin'])
                ->where('punch_time', '<', $punchTimeString)
                ->orderByDesc('punch_time')
                ->first();

            if ($latestBefore !== null && $latestBefore->punch_type === $parsed['punch_type']) {
                $this->logLine($device, $parsed['pin'], $parsed['punch_time'], DeviceIngestionLog::RESULT_REJECTED, DeviceIngestionLog::REASON_SEQUENCE_VIOLATION, $rawLine);
                $rejected++;
                continue;
            }

            $nextAfter = AttendancePunch::where('employee_id', $parsed['pin'])
                ->where('punch_time', '>', $punchTimeString)
                ->orderBy('punch_time')
                ->first();

            if ($nextAfter !== null && $nextAfter->punch_type === $parsed['punch_type']) {
                $this->logLine($device, $parsed['pin'], $parsed['punch_time'], DeviceIngestionLog::RESULT_REJECTED, DeviceIngestionLog::REASON_SEQUENCE_VIOLATION, $rawLine);
                $rejected++;
                continue;
            }

            try {
                $attributes = IngestDevicePunches::punchAttributes(
                    $device,
                    self::verifyToFactors($parsed['verify']),
                    $parsed['pin'],
                    $punchTimeString,
                    $parsed['punch_type'],
                    // R11: asli source - verify 0 (keypad password)
                    // 'password' hai, baaki sab 'biometric'. Punch
                    // ko wohi source milta hai jo device ne report
                    // kiya, andaze se 'biometric' nahi.
                    self::verifyToSource($parsed['verify'])
                );

                // Master Report 10: verification_factors /
                // verification_status mass-assignable NAHI hain - pehle
                // sirf fillable fields se create karein, phir dono
                // fields explicitly assign karein aur ek hi save mein
                // likhein. Kabhi device ke REQUIRED factors ko reported
                // factors bana kar na bhejein (punchAttributes ye
                // faisla evaluateVerification se karta hai).
                $punch = new AttendancePunch(Arr::only($attributes, [
                    'employee_id', 'punch_time', 'punch_type', 'source', 'device_serial',
                ]));
                $punch->verification_factors = $attributes['verification_factors'];
                $punch->verification_status = $attributes['verification_status'];
                $punch->save();
            } catch (QueryException $e) {
                // Unique index race: doosri request ne beech mein
                // wohi punch likh di - duplicate hi samjhein.
                if (str_starts_with((string) $e->getCode(), '23')) {
                    $this->logLine($device, $parsed['pin'], $parsed['punch_time'], DeviceIngestionLog::RESULT_DUPLICATE, DeviceIngestionLog::REASON_DUPLICATE, $rawLine);
                    $duplicates++;
                    continue;
                }

                throw $e;
            }

            $this->logLine($device, $parsed['pin'], $parsed['punch_time'], DeviceIngestionLog::RESULT_ACCEPTED, null, $rawLine);
            $accepted++;
        }

        // Contact hua - last_seen_at update karein (explicit
        // assignment; form ya mass-assignment se kabhi nahi).
        $device->last_seen_at = $now;
        $device->save();

        Log::info('ADMS ATTLOG ingested', [
            'device_id' => $device->id,
            'serial' => $device->serial,
            'accepted' => $accepted,
            'duplicates' => $duplicates,
            'rejected' => $rejected,
        ]);

        return [
            'accepted' => $accepted,
            'duplicates' => $duplicates,
            'rejected' => $rejected,
        ];
    }

    /**
     * One ingestion-log row per line. raw_line mein sirf punch ke
     * fields hote hain (PIN/time/status/verify) - template/image
     * kabhi yahan nahi aati, woh endpoint par hi reject hoti hai.
     */
    protected function logLine(
        Device $device,
        ?string $pin,
        ?Carbon $punchTime,
        string $result,
        ?string $reason,
        string $rawLine
    ): void {
        DeviceIngestionLog::create([
            'device_id' => $device->id,
            'serial' => $device->serial,
            'employee_pin' => $pin,
            'punch_time' => $punchTime?->format('Y-m-d H:i:s'),
            'result' => $result,
            'reason' => $reason,
            'raw_line' => $rawLine,
        ]);
    }
}
