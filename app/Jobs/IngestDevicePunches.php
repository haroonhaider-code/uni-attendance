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
 * ADMS/SDK ingestion STUB (2026-12-03) — Device model se judi hai. Sirf dhancha hai: job
 * dispatch aur queue ho sakti hai taake wiring (routes → controller → job) maujood ho aur
 * K40 Pro ke on-site test ke baad is mein asal kaam bhara ja sake, lekin handle() jaan-boojh
 * kar NA koi network call karta hai, NA punches parhta hai, NA koi row likhta hai, NA
 * last_seen_at update karta hai. Sirf log karta hai ke ingestion abhi live nahi hai.
 * Aane wali asal implementation ko is body ko badalna hoga — aur last_seen_at sirf tab
 * update karna hoga jab device se waqai kamyab rabta ho.
 *
 * DUAL VERIFICATION: live implementation ko har punch punchAttributes() se hi banana hoga,
 * jo $device->evaluateVerification() ko woh factors de kar bulata hai jo device ne WAQAI
 * report kiye (masalan ADMS VerifyType / SDK verify mode), aur mile hue factors + status
 * store karta hai. Dual-mode punch aik factor ke saath aaye to 'incomplete' store hoti hai
 * aur Attendance page par flag hoti hai — ghayab factor KABHI ghar kar nahi lagana ya farz
 * nahi karna (device ke REQUIRED factors ko reported factors bana kar kabhi nahi bhejna).
 * Manual punches (AttendancePunchController::store) aur correction punches
 * (PunchCorrectionRequestController::finalApprove) pehle se verification_status
 * 'not_applicable' rakhte hain, bina factors ke — device punches hi woh aik rasta hain jo
 * factors ko evaluate karta hai, aur yeh helper wohi rasta hai.
 *
 * handle() ke andar bhi yahi STUB line likhi hai: ADMS/SDK ingestion abhi sirf log karta
 * hai, koi punch accept nahi hoti — yeh sab se aham STUB hai.
 *
 * (Job ki retry/timeout had neeche set hai taake asal implementation ko warasat mein mile.)
 */
class IngestDevicePunches implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Retry/timeout ki had: pehle job ki koi had nahi thi — phansa hua device call hamesha
    // retry karta rehta aur sust call worker ko hamesha ke liye rok deti. 3 tries, har aik
    // 120 second; uske baad job failed table mein jati hai jahan use dekha ja sakta hai
    // (php artisan queue:failed), khamoshi se loop nahi karti.
    // (Body abhi bhi neeche wala STUB hai, on-site K40 Pro test tak — had abhi se is liye
    // lagayi hai taake asal implementation ko yeh warasat mein mile.)
    // (tries = 3 aur timeout = 120, dono public properties hain.)
    // (Device ka id constructor se milta hai: __construct(public int $deviceId).)
    public $tries = 3;
    public $timeout = 120;

    /**
     * Job banata hai: jis device ki punches leni hain uska id milta hai. Dispatch karne
     * wala (controller/route) is ko bulata hai.
     */
    public function __construct(public int $deviceId)
    {
    }

    /**
     * Queue worker is ko chalata hai. ABHI STUB hai: sirf warning log karta hai ke
     * ingestion live nahi hai (on-site K40 Pro test baaki hai) — na koi network call, na
     * punch, na last_seen_at update. Kuch wapas nahi karta.
     */
    public function handle(): void
    {
        $device = Device::find($this->deviceId);

        Log::warning('Device ingestion not yet live — on-site K40 Pro test pending', [
            'device_id' => $this->deviceId,
            'device_name' => $device?->name,
            'connection_type' => $device?->connection_type,
            'ip_address' => $device?->ip_address,
        ]);

        // STUB: ADMS/SDK ingestion abhi sirf log karta hai, koi punch accept nahi hoti — yeh sab se aham STUB hai.
        // Yahan iske ilawa kuch nahi hota — na ADMS/SDK call, na punches, na jhoota data,
        // na last_seen_at update.
        // (handle() sirf warning log karta hai aur kuch nahi karta.)
        // DUAL VERIFICATION: jab asal implementation is stub ko badle to har punch jo woh
        // banaye use self::punchAttributes() se hi guzarna hoga — device punches ke liye
        // evaluateVerification() ki wohi aik jagah hai. No-faking rule ke liye us method ka
        // docblock dekhen.
    }

    /**
     * EK device punch ke attributes banata hai, uski verification evaluate karke, kabhi jhoot
     * nahi. Yeh method handle() se nahi, aane wali asal implementation se bulaya jayega.
     *
     * $reportedFactors mein SIRF woh factors hote hain jo device ne is punch ke liye WAQAI
     * report kiye (masalan ADMS VerifyType se ['fingerprint']). evaluateVerification() inhe
     * device ke mode se milata hai: 'verified' jab har zaroori factor maujood ho,
     * 'incomplete' jab dual-mode punch aik factor ke saath aaye, 'not_applicable' jab device
     * ne kuch report hi na kiya ho.
     * verification_factors / verification_status AttendancePunch par mass-assignable NAHI
     * hain — bulane wale ko create() mein sirf fillable keys deni hain aur yeh dono alag se
     * set karne hain (AutoCheckoutService / correction controller dekhen), poora array kabhi
     * create() ko nahi dena.
     * Bulane wala mile hue factors + status waise hi store karta hai — device ke required
     * factors yahan de kar punch ko "poora" karna aisi verification gharna hota jo kabhi hui
     * hi nahi.
     *
     * (Punch ki baaki keys: employee_id, punch_time, punch_type, source 'biometric', device_serial.)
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
