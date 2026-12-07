<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * HR Fix (Team A, 2026-12-03): holiday calendar table.
     * One row per holiday (date + name). `date` is unique - the same
     * day cannot be entered twice. Timestamped after the latest
     * existing migration (190000) so it runs after all current tables.
     */
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
