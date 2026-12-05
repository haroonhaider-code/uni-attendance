<?php // departments table banati hai — har department ka naam aur code

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * departments table banati hai — har department ka naam aur code.
 */
return new class extends Migration
{
    /**
     * departments table banati hai.
     */
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // do departments ka naam ek jaisa nahi ho sakta
            $table->string('code')->nullable()->unique(); // code khaali ho sakta hai, lekin jo ho woh unique ho
            $table->timestamps();
        });
    }

    /**
     * departments table delete karti hai (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};