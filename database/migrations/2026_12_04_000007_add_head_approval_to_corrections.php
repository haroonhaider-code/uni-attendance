<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration punch corrections mein two-step approval deti
     * hai — Regularisation Flow (2026-12-04): pehle Department
     * Head approve karke HR ko forward karta hai; HR/Admin final
     * approval dete hain, jis se punches bante hain. Head ka faisla
     * head_decided_* columns mein record hota hai — status enum ko
     * jaan boojh kar NAHI barhaya gaya. Chauthi enum value ke liye
     * enum alter chahiye hota, jo SQLite table rebuild ke baghair
     * nahi kar sakta: forward ki hui request status 'pending' hi
     * rehti hai aur head_decided_at set hota hai, is liye duplicate
     * rule (scopeLive + pending/approved par partial unique index)
     * bina kisi index change ke usay cover karta rehta hai.
     *
     */
    /**
     * Migration aage barhao: punch_correction_requests mein head_decided_by / head_decided_at / head_decision_note add karo.
     */
    public function up(): void
    {
        // Master Report 10: hasColumn guards — dobara chalane (ya
        // aadhi reh gayi pehli run) par pehle 'column already exists'
        // se marr jata tha. Fresh migrate par behaviour waisa hi hai.
        Schema::table('punch_correction_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('punch_correction_requests', 'head_decided_by')) {
                $table->foreignId('head_decided_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('punch_correction_requests', 'head_decided_at')) {
                $table->timestamp('head_decided_at')->nullable();
            }
            if (! Schema::hasColumn('punch_correction_requests', 'head_decision_note')) {
                $table->text('head_decision_note')->nullable();
            }
        });
    }

    /**
     * Rollback: head-decision wale teeno columns hatao (jo mojood hon).
     */
    public function down(): void
    {
        // Master Report 10: rollback ko bhi waisi hi guard karo jaisi
        // up() mein hai — jo column hai hi nahi use drop karna
        // rollback ko fail kar deta hai bajaye no-op ke.
        Schema::table('punch_correction_requests', function (Blueprint $table) {
            $drop = [];
            foreach (['head_decided_by', 'head_decided_at', 'head_decision_note'] as $column) {
                if (Schema::hasColumn('punch_correction_requests', $column)) {
                    $drop[] = $column;
                }
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
