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
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
    }
};
