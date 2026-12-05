<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration purani ghalat tareekhein theek karti hai
     * (live-test fix #2, 2026-12-04, LeaveBusinessLogicTest #6).
     * Purani 'date' cast DATETIME string ('2026-12-03 00:00:00')
     * SQLite mein save kar deti thi, kyunke Laravel Carbon ko
     * 'Y-m-d H:i:s' bind karta hai aur SQLite ka DATE column asal
     * mein TEXT hota hai — time part bach jata tha aur phir
     * exact-match ('2026-12-03' vs '2026-12-03 00:00:00') miss ho
     * jata tha. Nayi rows PunchCorrectionRequest ke date mutator se
     * sahi save hoti hain (leaves ki dates bhi yahan normalize
     * hoti hain, wohi bug class) — yeh sirf pehle likhi hui rows
     * ki one-time repair hai. PostgreSQL ko repair nahi chahiye
     * (uska DATE column likhte waqt coerce kar deta hai); MySQL
     * supported target nahi hai. Idempotent hai — plain dates
     * (length 10) ko chhera nahi jata.
     */
    /**
     * Migration aage barhao: SQLite par punch_correction_requests.date aur leaves.from/to_date se time part kaat kar plain dates banao.
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            return;
        }

        DB::statement("UPDATE punch_correction_requests SET date = substr(date, 1, 10) WHERE length(date) > 10");
        DB::statement("UPDATE leaves SET from_date = substr(from_date, 1, 10) WHERE length(from_date) > 10");
        DB::statement("UPDATE leaves SET to_date = substr(to_date, 1, 10) WHERE length(to_date) > 10");
    }

    /**
     * Rollback: no-op — time part kaatna wapas nahi ho sakta (woh hamesha 00:00:00 tha).
     */
    public function down(): void
    {
        // No-op: aadhi raat wala time part kaatna wapas nahi ho sakta,
        // aur wapas lane ko kuch hai bhi nahi — time part hamesha
        // 00:00:00 hota tha, us mein koi maloomat nahi thi.
    }
};
