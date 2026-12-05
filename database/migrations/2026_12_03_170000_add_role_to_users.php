<?php // users mein role column jorti hai — yahi login rights (GATE authority) tay karta hai

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * users mein role column jorti hai — yahi login rights (GATE authority) tay karta hai.
 */
return new class extends Migration
{
    /**
     * users.role hi GATE authority hai: gates User::effectiveRole()
     * parhte hain, jo pehle users.role dekhta hai. employees.role
     * sirf staff file par HR record hai; dono DatabaseSeeder aur
     * EmployeeController (store/update) mein sync hote hain, taake
     * employee record par promote/demote hone wale ko wahi login
     * rights milen. Default 'employee': baghair role ke login plain employee hai.
     *
     * TEAM 2 NOTE (full retest 2026-12-03): users.role plain STRING
     * hai, jabke employees.role ENUM hai ['employee','admin',
     * 'super_admin'] — dono mein farq aa sakta hai (ghalat likha
     * users.role DB se guzar jata hai aur effectiveRole() use chup
     * chaap rank 0 / employee samajhta hai). Column jaan boojh kar
     * string rakha gaya hai taake 'hr'/'it' (migration 180000) doosri
     * users migration ke baghair qabool ho jayen; validation
     * EmployeeController mein hi rehni chahiye (TEAM2-REVIEW.md).
     */
    public function up(): void
    {
        // TEAM 2 FIX: pehle idempotent NAHI thi — guard lagaya gaya (wahi
        // qisam ka bug jo 160000 blocker tha). Pehle se migrated DB par no-op.
        if (! Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role')->nullable()->default('employee');
            });
        }
    }

    /**
     * users se role column wapas hata deti hai (sirf jab ho).
     */
    public function down(): void
    {
        if (Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('role');
            });
        }
    }
};
