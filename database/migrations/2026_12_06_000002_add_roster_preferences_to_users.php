<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guard roster (Haroon, 2026-12-06): section toggles ka
 * server-side persistence — guard-admin ki pasand reload par
 * bhi rehti hai (JS-only hide nahi).
 *
 * roster_preferences: JSON, NULL = default (sab sections
 * visible). Andar sirf 'security_roster_sections' key hoti hai
 * (['duty', 'info', 'roster', 'assign'] mein se) — koi alag
 * table nahi, koi naya model nahi, ek column hi kaafi hai.
 * User::$fillable mein NAHI hai (role jaisa) — sirf explicit
 * assignment se set hota hai, kabhi mass-assignment se nahi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('roster_preferences')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('roster_preferences');
        });
    }
};
