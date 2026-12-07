<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 10 P1-2: finish the date-normalisation repair
     * migration 2026_12_04_000005 started. 000005 repaired only
     * punch_correction_requests.date and leaves.from/to_date, but
     * the same old 'date'-cast bug (a Carbon bound as
     * 'Y-m-d H:i:s' into a SQLite DATE column, which is just TEXT,
     * so the time part survived the write) also affected four more
     * columns, all of which now store plain 'Y-m-d' via Attribute
     * mutators - so this is a one-time repair for rows written
     * before those mutators, exactly like 000005:
     * - overtime_approvals.date - a dirty row ('2026-12-25
     *   00:00:00') defeats the Rule::unique dedup in
     *   OvertimeApprovalController::store() (exact-match) and the
     *   (employee_id, date) partial unique index.
     * - holidays.date - a dirty row is missed by
     *   Holiday::isHoliday() exact match, so a real holiday counts
     *   as a working day in leave counts and reports.
     * - employees.joining_date and employees.date_of_birth - same
     *   class; exact-match / display code expects plain dates.
     *
     * NEW migration (000005 is NOT edited in place - it already ran
     * on Haroon's laptop, before 000008 even created the OT table).
     * SQLite only: PostgreSQL DATE columns coerce on write, so
     * there is nothing to repair there - but the statements are
     * written so a PG run would also be a safe no-op (substr/length
     * work on PG text too; the driver guard keeps the intent
     * explicit). Idempotent - already-plain dates are untouched
     * (length 10). down() is a no-op like 000005: trimming a
     * midnight time part off a date is not reversible, and the time
     * part was always 00:00:00 - it carried no information.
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

    public function down(): void
    {
        // No-op: trimming a midnight time part off a date is not
        // reversible, and there is nothing to restore - the time
        // part was always 00:00:00, it carried no information.
    }
};
