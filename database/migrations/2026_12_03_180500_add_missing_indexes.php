<?php // audit mein mile hue missing indexes lagati hai — audit_logs, punches aur leaves ki queries tez hon

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * audit mein mile hue missing indexes lagati hai — audit_logs, punches
 * aur leaves ki queries tez hon.
 */
return new class extends Migration
{
    /**
     * P1 Perf: audit ne jo missing indexes bataye woh lagati hai.
     * - audit_logs: viewer auditable (type + id) se filter karta hai.
     *   (created_at yahan NAHI lagaya — upar wali migration 190000
     *   audit_logs_created_at_index pehle se lagati hai; yahan bhi
     *   lagana nayi DBs par 190000 ko duplicate index par fail kar deta.)
     * - attendance_punches: composite (employee_id, punch_time) —
     *   har employee ki history query dono se filter karti hai.
     * - leaves: composite (employee_id, status, from_date, to_date) —
     *   overlap check, dashboard aur report queries employee + status
     *   + date range ek saath filter karte hain.
     * Har add getIndexes pattern se guarded hai (migration
     * 160000/160500), taake dobara run fail hone ke bajaye no-op ho.
     */
    public function up(): void
    {
        $this->addIndexIfMissing('audit_logs', 'audit_logs_auditable_type_auditable_id_index', fn (Blueprint $table) => $table->index(['auditable_type', 'auditable_id']));
        $this->addIndexIfMissing('attendance_punches', 'attendance_punches_employee_id_punch_time_index', fn (Blueprint $table) => $table->index(['employee_id', 'punch_time']));
        $this->addIndexIfMissing('leaves', 'leaves_employee_id_status_from_date_to_date_index', fn (Blueprint $table) => $table->index(['employee_id', 'status', 'from_date', 'to_date']));
    }

    /**
     * Teenon indexes wapas hata deti hai (sirf jo hon).
     */
    public function down(): void
    {
        $this->dropIndexIfExists('audit_logs', 'audit_logs_auditable_type_auditable_id_index');
        $this->dropIndexIfExists('attendance_punches', 'attendance_punches_employee_id_punch_time_index');
        $this->dropIndexIfExists('leaves', 'leaves_employee_id_status_from_date_to_date_index');
    }

    /**
     * Index lagati hai, lekin sirf tab jab woh pehle se na ho (dobara run par no-op).
     */
    private function addIndexIfMissing(string $table, string $index, callable $add): void
    {
        $indexes = collect(Schema::getIndexes($table))->pluck('name')->all();
        if (! in_array($index, $indexes, true)) {
            Schema::table($table, function (Blueprint $t) use ($add) {
                $add($t);
            });
        }
    }

    /**
     * Index hatati hai, lekin sirf tab jab woh ho (rollback kabhi missing index par na mare).
     */
    private function dropIndexIfExists(string $table, string $index): void
    {
        $indexes = collect(Schema::getIndexes($table))->pluck('name')->all();
        if (! in_array($index, $indexes, true)) {
            return;
        }
        // Schema::dropIndex ko kuch drivers par column list chahiye; yahan
        // Blueprint dropIndex call ke liye index naam hi kaafi hai, taake
        // driver-neutral rahe (raw drop ke zariye).
        Schema::table($table, function (Blueprint $t) use ($index) {
            $t->dropIndex($index);
        });
    }
};
