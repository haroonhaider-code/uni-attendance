<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // TEAM 2 FIX (full retest 2026-12-03): was NOT idempotent —
        // "duplicate column" on a re-run / partial migrate. Guard added.
        if (! Schema::hasColumn('leaves', 'decided_by')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('decision_note')->nullable();
            });
        }
    }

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
