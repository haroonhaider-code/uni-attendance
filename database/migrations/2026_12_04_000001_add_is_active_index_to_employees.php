<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Item 10 (Round 4): add an index on employees.is_active.
     * Nearly every dashboard / report / balance query filters
     * `is_active = true`. Works on PostgreSQL and SQLite; the
     * idempotent guard (hasIndex check) makes a re-run / half-
     * finished first run safe on both drivers.
     */
    public function up(): void
    {
        if (Schema::hasIndex('employees', 'employees_is_active_index')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        if (! Schema::hasIndex('employees', 'employees_is_active_index')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex('employees_is_active_index');
        });
    }
};
