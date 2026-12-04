<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// IT fix (Role Testing): the audit log list orders by created_at
// (AuditLogController uses latest() = ORDER BY created_at DESC) and the
// log grows on every write, but audit_logs had NO index on created_at —
// every list page was a full-table scan/sort. One index fixes it.
return new class extends Migration
{
    public function up(): void
    {
        // Round 5 fix (Technical P2-12): the add was unguarded — on a
        // database where the index already exists (a partially-run or
        // hand-fixed install) the migration died on a duplicate index.
        // hasIndex makes it a no-op in that case; the down() is guarded
        // the same way so a rollback never dies on a missing index.
        if (! Schema::hasIndex('audit_logs', 'audit_logs_created_at_index')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->index('created_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('audit_logs', 'audit_logs_created_at_index')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->dropIndex(['created_at']);
            });
        }
    }
};
