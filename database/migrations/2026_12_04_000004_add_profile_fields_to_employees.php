<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ALMS Information card (Haroon, 2026-12-04): the employee
     * record needs Specialization, Date of Birth and Category
     * (Faculty / Staff) so My Record can show the full ALMS-style
     * Information card, read-only. All three are admin-only fields
     * (EmployeeController forces the stored values back for any
     * non-admin edit); they are nullable so old records show "-".
     */
    public function up(): void
    {
        // Round 6 P2: hasColumn guards - same partial-failure re-run
        // class as the photo migration (duplicate column on re-run).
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
