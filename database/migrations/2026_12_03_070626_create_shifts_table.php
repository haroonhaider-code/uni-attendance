<?php // shifts table banati hai — duty timing: start, late, exit, end

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * shifts table banati hai — duty timing: start, late, exit, end.
 */
return new class extends Migration
{
    /**
     * shifts table banati hai.
     */
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->time('start_time');
            $table->time('late_time'); // is waqt ke baad punch late count hoga
            $table->time('min_exit_time'); // is se pehle nikalna early exit mana jayega
            $table->time('end_time');
            $table->integer('grace_minutes')->default(0); // chhoot — kitne minute late bardasht hai
            $table->boolean('is_night_shift')->default(false); // raat wali shift ki pehchan (din ginne ke hisaab ke liye)
            $table->timestamps();
        });
    }

    /**
     * shifts table delete karti hai (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};