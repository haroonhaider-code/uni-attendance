<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Band saal ka record (Haroon ka faisla, 2026-12-05):
 * rolloverYear() jis saal ko band karta hai, us ka saal yahan
 * darj hota hai — ek saal, ek row (year unique).
 *
 * Band saal mein NAYI leave nahi file ho sakti: Leave::creating
 * guard LeaveBalance::isYearClosed() se yahi table dekhta hai.
 * Sirf nayi leave band hai; pehle se file hui leave ka approve
 * hona is table se nahi rukta.
 *
 * SQLite + PostgreSQL dono par chalta hai — koi PG-only syntax
 * nahi (plain create table, unique integer, timestamps).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_year_closures', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('year')->unique();
            $table->timestamp('closed_at');
            $table->string('closed_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_year_closures');
    }
};
