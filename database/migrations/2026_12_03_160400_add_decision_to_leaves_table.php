<?php // leaves mein faisle ka record jorti hai — kisne, kab aur kya note ke saath approve/reject kiya

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * leaves mein faisle ka record jorti hai — kisne, kab aur kya note ke saath approve/reject kiya.
 */
return new class extends Migration
{
    /**
     * leaves mein decided_by, decided_at aur decision_note jorti hai (sirf jab na hon).
     */
    public function up(): void
    {
        // TEAM 2 FIX (full retest 2026-12-03): pehle idempotent NAHI thi —
        // dobara chalne par "duplicate column" error aata tha. Guard lagaya gaya.
        if (! Schema::hasColumn('leaves', 'decided_by')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete(); // faisla karne wala user; woh delete ho to leave ka record phir bhi rahe
                $table->timestamp('decided_at')->nullable();
                $table->text('decision_note')->nullable();
            });
        }
    }

    /**
     * leaves se faisle wale columns wapas hata deti hai (sirf jab hon).
     */
    public function down(): void
    {
        if (Schema::hasColumn('leaves', 'decided_by')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->dropConstrainedForeignId('decided_by');
            });
        }
        Schema::table('leaves', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('leaves', 'decided_at')) {
                $columns[] = 'decided_at';
            }
            if (Schema::hasColumn('leaves', 'decision_note')) {
                $columns[] = 'decision_note';
            }
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
