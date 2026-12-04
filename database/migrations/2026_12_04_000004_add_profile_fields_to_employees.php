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
     * non-admin edit); they are nullable so old records show "—".
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('specialization')->nullable()->after('designation');
            $table->date('date_of_birth')->nullable()->after('specialization');
            $table->string('category')->nullable()->after('date_of_birth');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['specialization', 'date_of_birth', 'category']);
        });
    }
};
