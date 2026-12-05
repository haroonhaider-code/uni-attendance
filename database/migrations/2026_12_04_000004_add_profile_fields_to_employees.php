<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration employees mein Specialization, Date of Birth
     * aur Category (Faculty / Staff) add karti hai (Haroon,
     * 2026-12-04) taake My Record mein ALMS jaisa poora Information
     * card dikh sake — read-only. Teeno admin-only fields hain (EmployeeController non-admin edit par stored values wapas
     * force kar deta hai); nullable hain taake purane records mein
     * '—' dikhe.
     */
    /**
     * Migration aage barhao: employees mein specialization, date_of_birth aur category columns add karo.
     */
    public function up(): void
    {
        // Round 6 P2: hasColumn guards — photo migration wali aadhi-run
        // dobara-chalane wali bug class (dobara chale to duplicate column).
        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'specialization')) {
                $table->string('specialization')->nullable()->after('designation');
            }
            if (! Schema::hasColumn('employees', 'date_of_birth')) {
                $table->date('date_of_birth')->nullable()->after('specialization');
            }
            if (! Schema::hasColumn('employees', 'category')) {
                $table->string('category')->nullable()->after('date_of_birth');
            }
        });
    }

    /**
     * Rollback: teeno columns hatao (jo mojood hon).
     */
    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $drop = array_filter(['specialization', 'date_of_birth', 'category'], fn ($c) => Schema::hasColumn('employees', $c));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
