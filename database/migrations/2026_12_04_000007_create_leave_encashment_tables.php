<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Yeh migration year-end leave encashment ki do tables banati hai
 * (Haroon, 2026-12-04) — OPTIONAL, default OFF. Locked default
 * (LeaveBalance year-end rule) waisa hi rehta hai: casual/sick
 * lapse, earned max 5 carry, NO encashment. Yeh do tables sirf
 * OPTIONAL encashment layer upar se add karti hain; balance ki
 * kisi row ko kabhi nahi badalti. leave_encashment_settings: ek
 * row per year — is_enabled default FALSE, encashable_types
 * default ["earned"], max_encashable_days default 5 (per employee, encashable types mein total), rate_per_day default NULL — yeh
 * per-day amount HR/Admin dalte hain, salary se KABHI auto-guess
 * nahi hoti (app mein kahin salary column hai hi nahi, aur yahan
 * bhi nahi add ho rahi). leave_encashments: ek row per (employee,
 * year, type) — sirf tab banti hai jab HR/Admin us employee ki
 * encashment Paid (ya wapas Unpaid) mark kare. Rollover, cron ya
 * page view se kabhi nahi banti: encashment KABHI automatically
 * nahi chalti, sirf report calculate karti hai
 * (LeaveEncashmentCalculator) aur insan manually payment mark
 * karta hai. Row mein paid hue din/rate/amount ka snapshot hota
 * hai, taake baad mein settings badalne se history dobara na likhi
 * jaye.
 */
return new class extends Migration
{
    /**
     * Migration aage barhao: leave_encashment_settings aur leave_encashments tables banao (encashment OPTIONAL, default OFF).
     */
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

    /**
     * Rollback: dono encashment tables hatao (pehle leave_encashments, phir settings).
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_encashments');
        Schema::dropIfExists('leave_encashment_settings');
    }
};
