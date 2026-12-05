<?php // punch_correction_requests table banati hai — missed punch ki darkhwast (date + claimed in/out + reason)

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * punch_correction_requests table banati hai — missed punch ki darkhwast
 * (date + claimed in/out + reason).
 */
return new class extends Migration
{
    /**
     * Round 5 P1 #17: Punch Correction Requests (missed-punch flow).
     *
     * Jis employee ka fingerprint punch miss ho gaya woh correction
     * mangta hai: date + claimed In aur/ya Out time + reason. Admin
     * approve karta hai (claimed punches ban jate hain, audit-logged)
     * ya reject karta hai (decision note lazmi). Punches khud append-only
     * rehte hain — correction sirf punches ADD karti hai, history ko
     * kabhi edit ya delete nahi karti.
     */
    public function up(): void
    {
        // Round 6 (Panel Round 5, IT FAIL): purane up() mein hasTable
        // guard nahi tha — aadha migrate table bana kar mar jata to har
        // agla migrate "table already exists" par fail hota (wahi
        // pattern jo 160500/170000 mein hai). Table pehle se ho to
        // banana chhoro.
        if (Schema::hasTable('punch_correction_requests')) {
            return;
        }

        Schema::create('punch_correction_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete(); // employee delete ho to uski correction requests bhi delete hon
            $table->date('date');
            $table->time('claimed_in')->nullable();
            $table->time('claimed_out')->nullable();
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete(); // faisla karne wala user; delete ho to request phir bhi rahe
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
        });
    }

    /**
     * punch_correction_requests table delete karti hai (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('punch_correction_requests');
    }
};
