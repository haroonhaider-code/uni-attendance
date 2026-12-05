<?php // holidays table banati hai — chhuttiyon ka calendar (date + naam)

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * holidays table banati hai — chhuttiyon ka calendar (date + naam).
 */
return new class extends Migration
{
    /**
     * HR Fix (Team A, 2026-12-03): holiday calendar table.
     * Har holiday ki ek row (date + naam). `date` unique hai — ek hi
     * din do dafa enter nahi ho sakta. Is ka timestamp latest maujooda
     * migration (190000) ke baad ka hai taake yeh sab current tables ke baad chale.
     */
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique(); // ek hi din do dafa holiday nahi ban sakta
            $table->string('name');
            $table->timestamps();
        });
    }

    /**
     * holidays table delete karti hai (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
