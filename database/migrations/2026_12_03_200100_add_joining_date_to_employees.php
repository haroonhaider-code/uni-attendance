<?php // employees mein joining_date jorti hai — saal ke beech mein aane wale ki chhutti pro-rata hoti hai

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * employees mein joining_date jorti hai — saal ke beech mein aane wale
 * ki chhutti pro-rata hoti hai.
 */
return new class extends Migration
{
    /**
     * Joining date (Role Test HR, pro-rata, 2026-12-03): employees.joining_date
     * LeaveBalance::proRatedEntitlement() chalata hai — saal ke beech mein
     * aane wale employee ko sirf joining year ke liye pro-rated entitlement
     * milta hai. Nullable: is field se pehle hire hue employees ko poora
     * default entitlement milta rehta hai. Guarded hai taake dobara run kabhi error na de.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('employees', 'joining_date')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->date('joining_date')->nullable()->after('campus');
            });
        }
    }

    /**
     * employees se joining_date column wapas hata deti hai (sirf jab ho).
     */
    public function down(): void
    {
        if (Schema::hasColumn('employees', 'joining_date')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('joining_date');
            });
        }
    }
};
