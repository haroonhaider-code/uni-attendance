<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E2 (Haroon, 2026-12-06): leaver checklist - jab koi employee
 * jata hai (deactivate), to ek checklist khulti hai jis se yaqeeni
 * banaya jata hai ke uska biometric template device se delete hua,
 * photo delete hui aur login band hua. Bina checklist ke leaver ka
 * fingerprint device par reh jata hai - wohi HIGH gap tha.
 *
 * items JSON: har item {done, done_by (user id), done_at} - photo
 * aur login deactivation par AUTO done hote hain (code karta hai),
 * device template MANUAL hai (koi admin machine par ja kar delete
 * kar ke tick karta hai - on-site step, subah ka kaam).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leaver_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('items');
            $table->string('status')->default('open');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leaver_checklists');
    }
};
