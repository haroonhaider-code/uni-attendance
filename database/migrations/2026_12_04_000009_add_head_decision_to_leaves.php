<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration leaves mein head approval ki pehchan wapas
     * lati hai (Master Report 8 P1): leave head-approval identity
     * kho jati thi. LeaveController::approve() (head step) aur
     * finalApprove() dono decided_by/decided_at likhte the, is liye
     * jis lamhe HR ne leave final-approve ki, pehle approve karne
     * wala Department Head overwrite ho kar hamesha ke liye gum ho
     * jata tha. Head ka faisla ab apne columns mein rehta hai —
     * head_decided_by / head_decided_at / head_decision_note — head
     * step par set hote hain aur phir kabhi chhere nahi jate
     * (PunchCorrectionRequest aur ShiftChangeRequest wala pattern,
     * migration 2026_12_04_000007). Leave detail page head approver
     * inhi columns se dikhata hai. NAYI migration hai (purani edit
     * nahi): leaves table Haroon ke laptop par pehle se mojood hai,
     * is liye columns yahan add hote hain, hasColumn guard ke saath
     * taake dobara chalana safe ho.
     */
    /**
     * Migration aage barhao: leaves mein head_decided_by / head_decided_at / head_decision_note add karo.
     */
    public function up(): void
    {
        Schema::table('leaves', function (Blueprint $table) {
            if (! Schema::hasColumn('leaves', 'head_decided_by')) {
                $table->foreignId('head_decided_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('leaves', 'head_decided_at')) {
                $table->timestamp('head_decided_at')->nullable();
            }
            if (! Schema::hasColumn('leaves', 'head_decision_note')) {
                $table->text('head_decision_note')->nullable();
            }
        });
    }

    /**
     * Rollback: head-decision wale teeno columns hatao (jo mojood hon).
     */
    public function down(): void
    {
        // Master Report 8 P2: rollback ko bhi waisi hi guard karo
        // jaisi up() mein hai — jo column hai hi nahi use drop karna
        // rollback ko fail kar deta hai bajaye no-op ke.
        Schema::table('leaves', function (Blueprint $table) {
            $drop = [];
            foreach (['head_decided_by', 'head_decided_at', 'head_decision_note'] as $column) {
                if (Schema::hasColumn('leaves', $column)) {
                    $drop[] = $column;
                }
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
