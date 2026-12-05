<?php // audit_logs par created_at index lagati hai — audit log list (latest pehle) tez ho

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// IT fix (Role Testing): audit log list created_at se order hoti hai
// (AuditLogController latest() use karta hai = ORDER BY created_at DESC)
// aur log har write par barhta hai, lekin audit_logs par created_at ka
// koi index nahi tha — har list page poori table scan/sort karta tha. Ek index yeh theek karta hai.
/**
 * audit_logs par created_at index lagati hai — audit log list (latest pehle) tez ho.
 */
return new class extends Migration
{
    /**
     * audit_logs par created_at index lagati hai (sirf jab na ho).
     */
    public function up(): void
    {
        // Round 5 fix (Technical P2-12): add baghair guard ke tha — jis
        // database par index pehle se ho (aadha-run ya haath se fix kiya
        // install) wahan migration duplicate index par mar jati thi.
        // hasIndex use us case mein no-op bana deta hai; down() bhi usi
        // tarah guarded hai taake rollback missing index par kabhi na mare.
        if (! Schema::hasIndex('audit_logs', 'audit_logs_created_at_index')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->index('created_at');
            });
        }
    }

    /**
     * audit_logs se created_at index wapas hata deti hai (sirf jab ho).
     */
    public function down(): void
    {
        if (Schema::hasIndex('audit_logs', 'audit_logs_created_at_index')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->dropIndex(['created_at']);
            });
        }
    }
};
