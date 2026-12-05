<?php // leaves mein half_day jorti hai — aadhi chhutti 0.5 din count ho; balances numeric(8,1) hote hain

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * leaves mein half_day jorti hai — aadhi chhutti 0.5 din count ho;
 * balances numeric(8,1) hote hain.
 */
return new class extends Migration
{
    /**
     * Round 5 P1 #16: half-day leave support.
     *
     * - leaves.half_day (boolean, default false): aadhi chhutti balance
     *   se 0.5 din khati hai (LeaveController::leaveDays + LeaveBalance
     *   float casts).
     * - leave_balances.used / entitled PostgreSQL par numeric(8,1) ho
     *   jate hain, taake 0.5 steps store ho saken — INTEGER column unhe
     *   reject/round kar deta. SQLite par koi change nahi chahiye:
     *   INTEGER-affinity column 0.5 ko REAL ke tor par store kar leta hai.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('leaves', 'half_day')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->boolean('half_day')->default(false)->after('type');
            });
        }

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE leave_balances ALTER COLUMN used TYPE numeric(8,1)');
            DB::statement('ALTER TABLE leave_balances ALTER COLUMN entitled TYPE numeric(8,1)');
        }
    }

    /**
     * leaves se half_day column wapas hata deti hai (sirf jab ho);
     * balances numeric(8,1) hi rehte hain.
     */
    public function down(): void
    {
        // Round 6 (Panel Round 5, IT minor): purani down() PostgreSQL par
        // leave_balances.used/entitled ko wapas integer kar deti thi, aur
        // store hua 0.5 half-day value chup chaap round ho jata tha.
        // Rollback kabhi balance data zaya na kare — chaure numeric(8,1)
        // columns rakhna be-zarar hai, is liye sirf half_day column hi
        // drop hoti hai.
        if (Schema::hasColumn('leaves', 'half_day')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->dropColumn('half_day');
            });
        }
    }
};
