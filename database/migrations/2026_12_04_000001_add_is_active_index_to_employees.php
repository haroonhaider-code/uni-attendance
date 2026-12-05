<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration employees.is_active par index lagati hai.
     * Dashboard / report / balance ki taqreeban har query
     * is_active = true se filter karti hai, is liye index ke
     * baghair har dafa full-table scan hota tha. PostgreSQL aur
     * SQLite dono par chalta hai; hasIndex guard se dobara chalana safe hai (aadhi reh gayi pehli run bhi dobara fail nahi karti).
     */
    /**
     * Migration aage barhao: employees.is_active par index lagao (agar pehle se na ho).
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

    /**
     * Rollback: employees.is_active wala index hatao (agar mojood ho).
     */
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
