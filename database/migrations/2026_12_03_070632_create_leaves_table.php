<?php // leaves table banati hai — chhutti ki darkhwast: casual, earned ya sick

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * leaves table banati hai — chhutti ki darkhwast: casual, earned ya sick.
 */
return new class extends Migration
{
    /**
     * leaves table banati hai.
     */
    public function up(): void
    {
        Schema::create('leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete(); // employee delete ho to uski leaves bhi delete ho jayen
            $table->enum('type', ['casual', 'earned', 'sick']);
            $table->date('from_date');
            $table->date('to_date');
            $table->text('reason')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending'); // nayi darkhwast pehle pending hoti hai, phir approve ya reject
            $table->timestamps();
        });
    }

    /**
     * leaves table delete karti hai (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('leaves');
    }
};