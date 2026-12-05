<?php // users table mein employee_id column jorti hai — login account kis employee ka hai

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * users table mein employee_id column jorti hai — login account kis employee ka hai.
 */
return new class extends Migration
{
    /**
     * users mein employee_id column jorti hai (sirf jab na ho).
     */
    public function up(): void
    {
        // TEAM 2 FIX (full retest 2026-12-03): pehle idempotent NAHI thi —
        // dobara chalne par "duplicate column" error aata tha agar
        // users.employee_id pehle se ho. Guard lagaya gaya; jis DB par yeh
        // chal chuki hai (Haroon ka laptop bhi) wahan kuch nahi hota.
        if (! Schema::hasColumn('users', 'employee_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete(); // login account kis employee se linked hai; employee delete ho to login bach jaye
            });
        }
    }

    /**
     * users se employee_id column wapas hata deti hai (sirf jab ho).
     */
    public function down(): void
    {
        if (Schema::hasColumn('users', 'employee_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropConstrainedForeignId('employee_id');
            });
        }
    }
};
