<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * P1 Perf: missing indexes the audit flagged.
     * - audit_logs: the viewer filters by auditable (type + id).
     *   (created_at is NOT added here — upstream migration 190000
     *   already adds audit_logs_created_at_index; adding it here too
     *   would make 190000 fail with a duplicate index on fresh DBs.)
     * - attendance_punches: composite (employee_id, punch_time) —
     *   every per-employee history query filters both.
     * - leaves: composite (employee_id, status, from_date, to_date) —
     *   the overlap check, dashboard and report queries all filter
     *   employee + status + date range together.
     * All adds are guarded by the getIndexes pattern (migration
     * 160000/160500), so a re-run is a no-op instead of a failure.
     */
    public function up(): void
    {
        $this->addIndexIfMissing('audit_logs', 'audit_logs_auditable_type_auditable_id_index', fn (Blueprint $table) => $table->index(['auditable_type', 'auditable_id']));
        $this->addIndexIfMissing('attendance_punches', 'attendance_punches_employee_id_punch_time_index', fn (Blueprint $table) => $table->index(['employee_id', 'punch_time']));
        $this->addIndexIfMissing('leaves', 'leaves_employee_id_status_from_date_to_date_index', fn (Blueprint $table) => $table->index(['employee_id', 'status', 'from_date', 'to_date']));
    }

    public function down(): void
    {
        $this->dropIndexIfExists('audit_logs', 'audit_logs_auditable_type_auditable_id_index');
        $this->dropIndexIfExists('attendance_punches', 'attendance_punches_employee_id_punch_time_index');
        $this->dropIndexIfExists('leaves', 'leaves_employee_id_status_from_date_to_date_index');
    }

    private function addIndexIfMissing(string $table, string $index, callable $add): void
    {
        $indexes = collect(Schema::getIndexes($table))->pluck('name')->all();
        if (! in_array($index, $indexes, true)) {
            Schema::table($table, function (Blueprint $t) use ($add) {
                $add($t);
            });
        }
    }

    private function dropIndexIfExists(string $table, string $index): void
    {
        $indexes = collect(Schema::getIndexes($table))->pluck('name')->all();
        if (! in_array($index, $indexes, true)) {
            return;
        }
        // Schema::dropIndex needs the column list on some drivers; the
        // index name alone is enough for the Blueprint dropIndex call
        // used here via raw drop to stay driver-neutral.
        Schema::table($table, function (Blueprint $t) use ($index) {
            $t->dropIndex($index);
        });
    }
};
