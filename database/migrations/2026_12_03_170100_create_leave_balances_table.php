<?php // leave_balances table banati hai — har employee ki saalana chhutti ka hisaab (entitled/used)

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * leave_balances table banati hai — har employee ki saalana chhutti ka hisaab (entitled/used).
 */
return new class extends Migration
{
    /**
     * leave_balances table banati hai.
     */
    public function up(): void
    {
        Schema::create('leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete(); // employee delete ho to uska balance bhi delete ho
            $table->integer('year');
            $table->enum('type', ['casual', 'earned', 'sick']);
            $table->integer('entitled')->default(0);
            $table->integer('used')->default(0);
            $table->timestamps();

            $table->unique(['employee_id', 'year', 'type']); // ek employee + ek saal + ek qisam ka sirf ek balance row ho
        });
    }

    /**
     * leave_balances table delete karti hai (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_balances');
    }
};
