<?php // users.employee_id ko unique banati hai — ek employee ka sirf ek login account ho

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * users.employee_id ko unique banati hai — ek employee ka sirf ek login account ho.
 */
return new class extends Migration
{
    /**
     * P1 DB: users.employee_id unique NAHI tha — do login accounts
     * ek hi employee record se link ho sakte the, to effectiveRole(),
     * isActiveAccount() aur "linked user" sync is baat par ikhtilaf
     * kar sakte the ke woh employee kaun hai. Yeh use unique banati hai.
     *
     * Duplicates constraint lagne se PEHLE hal hote hain: har
     * employee_id jo kayi users ke paas hai, sirf sab se purana account
     * (sab se chhoti id) link rakhta hai; baqi unlink ho jate hain
     * (employee_id = NULL) — kabhi delete nahi hote, taake koi login na khoye.
     */
    public function up(): void
    {
        DB::statement("UPDATE users SET employee_id = NULL WHERE employee_id IS NOT NULL AND id NOT IN (SELECT id FROM (SELECT MIN(id) AS id FROM users WHERE employee_id IS NOT NULL GROUP BY employee_id) AS keepers)");

        $indexes = collect(Schema::getIndexes('users'))->pluck('name')->all();
        if (! in_array('users_employee_id_unique', $indexes, true)) {
            Schema::table('users', function ($table) {
                $table->unique('employee_id');
            });
        }
    }

    /**
     * users.employee_id se unique constraint wapas hata deti hai (sirf jab ho).
     */
    public function down(): void
    {
        $indexes = collect(Schema::getIndexes('users'))->pluck('name')->all();
        if (in_array('users_employee_id_unique', $indexes, true)) {
            Schema::table('users', function ($table) {
                $table->dropUnique('users_employee_id_unique');
            });
        }
    }
};
