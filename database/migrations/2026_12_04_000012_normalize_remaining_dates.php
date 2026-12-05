<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration date-normalisation repair ko poora karti hai jo
     * migration 2026_12_04_000005 ne shuru ki thi (Master Report 10
     * P1-2). 000005 ne sirf punch_correction_requests.date aur
     * leaves.from/to_date theek kiye the, lekin purani 'date'-cast
     * wali bug (Carbon 'Y-m-d H:i:s' bind hota hai SQLite DATE
     * column mein, jo asal mein TEXT hai, is liye time part likha
     * reh jata hai) ne chaar aur columns ko bhi ganda kiya tha — ab
     * sab mein Attribute mutators se plain 'Y-m-d' save hota hai,
     * is liye yeh un rows ki one-time repair hai jo mutators se
     * pehle likhi gayi thin, bilkul 000005 ki tarah:
     * overtime_approvals.date — gandi row ('2026-12-25 00:00:00')
     * OvertimeApprovalController::store() wale Rule::unique dedup
     * (exact-match) aur (employee_id, date) partial unique index
     * dono ko hara deti hai. holidays.date — gandi row
     * Holiday::isHoliday() ke exact match se miss ho jati hai, is
     * liye asal holiday leave counts aur reports mein working day
     * gin-ti hai. employees.joining_date aur employees.date_of_birth
     * — wohi class; exact-match / display code plain dates ki umeed
     * karta hai. NAYI migration hai (000005 ko edit nahi kiya jata
     * — woh Haroon ke laptop par pehle hi chal chuki thi, OT table
     * banne se bhi pehle). Sirf SQLite: PostgreSQL ke DATE columns
     * likhte waqt coerce kar dete hain, is liye wahan repair ki koi
     * cheez nahi hai. Idempotent hai — plain dates (length 10) ko
     * chhera nahi jata. down() 000005 ki tarah no-op hai: aadhi raat
     * wala time part kaatna wapas nahi ho sakta, aur time part
     * hamesha 00:00:00 tha — us mein koi maloomat nahi thi.
     *
     *
     *
     */
    /**
     * Migration aage barhao: SQLite par overtime_approvals.date, holidays.date, employees.joining_date aur date_of_birth se time part kaat kar plain dates banao.
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            return;
        }

        if (Schema::hasTable('overtime_approvals')) {
            DB::statement("UPDATE overtime_approvals SET date = substr(date, 1, 10) WHERE length(date) > 10");
        }
        if (Schema::hasTable('holidays')) {
            DB::statement("UPDATE holidays SET date = substr(date, 1, 10) WHERE length(date) > 10");
        }
        if (Schema::hasTable('employees')) {
            DB::statement("UPDATE employees SET joining_date = substr(joining_date, 1, 10) WHERE joining_date IS NOT NULL AND length(joining_date) > 10");
            DB::statement("UPDATE employees SET date_of_birth = substr(date_of_birth, 1, 10) WHERE date_of_birth IS NOT NULL AND length(date_of_birth) > 10");
        }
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
