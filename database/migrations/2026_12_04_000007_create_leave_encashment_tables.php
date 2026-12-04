<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Year-end leave encashment (Haroon, 2026-12-04) — OPTIONAL, OFF by default.
 *
 * Locked default (LeaveBalance year-end rule) stays: casual/sick lapse,
 * earned carries max 5, NO encashment. These two tables only add the
 * OPTIONAL encashment layer on top; they never change a balance row.
 *
 * - leave_encashment_settings: one row per year. is_enabled defaults
 *   to FALSE. encashable_types defaults to ["earned"]. max_encashable_days
 *   defaults to 5 (per employee, across encashable types). rate_per_day
 *   is NULL by default — it is a per-day amount entered by HR/Admin,
 *   NEVER auto-guessed from salary (there is no salary column anywhere
 *   in this app, and none is added here).
 * - leave_encashments: one row per (employee, year, type) — created ONLY
 *   when HR/Admin marks that employee's encashment Paid (or back to
 *   Unpaid). Nothing here is ever created by the rollover, a cron, or
 *   a page view: encashment NEVER runs automatically, it only ever
 *   calculates a report (LeaveEncashmentCalculator) and a human marks
 *   payment manually. The row snapshots the days/rate/amount that were
 *   paid, so a later settings change cannot rewrite history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_encashment_settings', function (Blueprint $table) {
            $table->id();
            $table->integer('year')->unique();
            $table->boolean('is_enabled')->default(false);
            $table->json('encashable_types')->nullable();
            $table->decimal('max_encashable_days', 8, 1)->default(5);
            $table->decimal('rate_per_day', 10, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('leave_encashments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->integer('year');
            $table->string('type');
            $table->decimal('encashable_days', 8, 1)->default(0);
            $table->decimal('rate_per_day', 10, 2)->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('status')->default('unpaid');
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'year', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_encashments');
        Schema::dropIfExists('leave_encashment_settings');
    }
};
