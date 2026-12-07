<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Missed-punch alerts ki dedup table (Haroon, 2026-12-06).
 *
 * Har alert type (missed_checkin / missed_checkout) ek employee ko
 * ek shift-day mein SIRF EK dafa jata hai - chahe scheduler har 15
 * minute chale ya do run takra jayein. Is table ki unique key
 * (employee_id, alert_date, alert_type) hi woh guarantee hai:
 * SentAttendanceAlert::claim() insertOrIgnore se likhta hai, dobara
 * claim karna 0 rows deta hai, to doosri dafa alert nahi banta.
 *
 * employee_id yahan STRING code hai ('7044'), integer nahi -
 * AttendancePunch bhi code se likhta hai, is liye alert dedup bhi
 * code se hoti hai (Employee.id se nahi).
 *
 * SQLite + PostgreSQL dono par chalta hai - koi PG-only syntax
 * nahi (plain create table, unique index, timestamps).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sent_attendance_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('employee_id');
            $table->date('alert_date');
            $table->string('alert_type', 32);
            $table->string('email_status', 32)->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'alert_date', 'alert_type'], 'sent_attendance_alerts_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sent_attendance_alerts');
    }
};
