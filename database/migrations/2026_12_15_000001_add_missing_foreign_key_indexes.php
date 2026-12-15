<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Team 3 review 2026-12-15: PostgreSQL par kai foreign-key columns
 * par index hi nahi tha, jabke SQLite par wohi indexes maujood
 * thay (purani SQLite table-rebuild migrations ne woh indexes
 * dobara bana diye thay, lekin PostgreSQL par woh rebuild kabhi
 * chala hi nahi aur Laravel ka foreignId()->constrained() khud
 * index NAHI banata).
 *
 * Asar server par: department/shift se employees dhoondhna,
 * decided_by se leaves/corrections dhoondhna, aur sab se barh kar
 * kisi user/department/shift ko delete karna - PostgreSQL har
 * referencing table ko poora scan karke FK check karta hai
 * (ON DELETE SET NULL / RESTRICT), kyunke index nahi hai.
 * 2000 employees / 10 lakh punches wale test data par yeh farq
 * saaf nazar aaya; table barhne par aur barhega.
 *
 * Yeh migration sirf index ADD karti hai (IF NOT EXISTS, is liye
 * SQLite par jahan index pehle se hai wahan no-op hai) aur
 * employees.alternate_shift_id par asal FK lagati hai:
 * - alternate_shift_id par pehle koi FK nahi tha, sirf Shift model
 *   ka deleting hook use null karta tha. Raw SQL delete ya koi
 *   aur rasta us hook ko bypass kar ke dangling shift id chhor
 *   sakta tha. Pehle dangling values null ki jati hain, phir
 *   PostgreSQL par FK (ON DELETE SET NULL) lagta hai.
 * - SQLite par maujooda table mein FK add nahi ho sakta (poori
 *   table rebuild chahiye, jo employees par pehle hi ek dafa
 *   indexes khone ki wajah ban chuki hai) - wahan sirf index
 *   lagta hai aur model hook hifazat karta rehta hai. Yeh farq
 *   jaan boojh kar hai, ghalti nahi.
 *
 * down() indexes NAHI girata: index reh jane se koi nuqsan nahi
 * hota, lekin SQLite par kuch indexes is migration se PEHLE ke
 * hain - unhein girana rollback ko nuqsan-deh bana deta. Sirf
 * alternate_shift_id wala FK girta hai. Dobara up() chalana
 * IF NOT EXISTS ki wajah se hamesha mehfooz hai.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> index name => [table, column] */
    private array $indexes = [
        'employees_department_id_index' => ['employees', 'department_id'],
        'employees_shift_id_index' => ['employees', 'shift_id'],
        'employees_alternate_shift_id_index' => ['employees', 'alternate_shift_id'],
        'leaves_decided_by_index' => ['leaves', 'decided_by'],
        'leaves_head_decided_by_index' => ['leaves', 'head_decided_by'],
        'punch_correction_requests_employee_id_index' => ['punch_correction_requests', 'employee_id'],
        'punch_correction_requests_decided_by_index' => ['punch_correction_requests', 'decided_by'],
        'punch_correction_requests_head_decided_by_index' => ['punch_correction_requests', 'head_decided_by'],
        'overtime_approvals_employee_id_index' => ['overtime_approvals', 'employee_id'],
        'overtime_approvals_decided_by_index' => ['overtime_approvals', 'decided_by'],
        'shift_change_requests_decided_by_index' => ['shift_change_requests', 'decided_by'],
        'shift_change_requests_head_decided_by_index' => ['shift_change_requests', 'head_decided_by'],
        'shift_change_requests_from_shift_id_index' => ['shift_change_requests', 'from_shift_id'],
        'shift_change_requests_to_shift_id_index' => ['shift_change_requests', 'to_shift_id'],
        'delegations_department_id_index' => ['delegations', 'department_id'],
        'delegations_granted_by_index' => ['delegations', 'granted_by'],
        'approval_requests_approver_id_index' => ['approval_requests', 'approver_id'],
        'approval_requests_requester_id_index' => ['approval_requests', 'requester_id'],
        'leave_encashments_paid_by_index' => ['leave_encashments', 'paid_by'],
        'role_templates_created_by_index' => ['role_templates', 'created_by'],
    ];

    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            // MySQL supported target nahi hai (SQLite laptop /
            // PostgreSQL server) - baaki migrations ki tarah no-op.
            return;
        }

        // Redundant index girao: attendance_punches(employee_id)
        // akela index composite (employee_id, punch_time) ka prefix
        // hai - har query jo akela wala istemal karti thi woh
        // composite se bhi chalti hai, lekin har punch insert par
        // ek extra index update hota tha. Punches sab se zyada
        // likhi jane wali table hai, is liye yeh bojh hatana hai.
        DB::statement('DROP INDEX IF EXISTS attendance_punches_employee_id_index');

        foreach ($this->indexes as $name => [$table, $column]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON {$table} ({$column})");
            }
        }

        if ($driver === 'pgsql' && Schema::hasColumn('employees', 'alternate_shift_id')) {
            // FK lagane se pehle dangling values saaf karo - woh
            // shift ab hai hi nahi, to alternate bhi nahi hai.
            // Yeh data delete NAHI karta, sirf toota hua reference
            // null karta hai (wahi jo Shift ka deleting hook karta).
            DB::statement('UPDATE employees SET alternate_shift_id = NULL WHERE alternate_shift_id IS NOT NULL AND alternate_shift_id NOT IN (SELECT id FROM shifts)');

            $exists = (bool) DB::selectOne(
                "SELECT 1 FROM pg_constraint WHERE conname = 'employees_alternate_shift_id_foreign'"
            );
            if (! $exists) {
                DB::statement('ALTER TABLE employees ADD CONSTRAINT employees_alternate_shift_id_foreign FOREIGN KEY (alternate_shift_id) REFERENCES shifts (id) ON DELETE SET NULL');
            }
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE employees DROP CONSTRAINT IF EXISTS employees_alternate_shift_id_foreign');
        }
        // Indexes jaan boojh kar rehne diye jate hain - upar wali
        // wajah parho. Index rehna kabhi ghalat result nahi deta.
    }
};
