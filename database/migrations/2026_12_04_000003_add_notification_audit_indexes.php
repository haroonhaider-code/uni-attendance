<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Round 5 fix (Technical P2-13): missing indexes the Round 5 audit
     * flagged.
     * - notifications: composite (notifiable_type, notifiable_id) - the
     *   nav bell + mobile menu run unreadNotifications() on EVERY page
     *   load (WHERE notifiable_type = ? AND notifiable_id = ? AND
     *   read_at IS NULL); without the index that is a full-table scan
     *   per page. (The stock Laravel notifications migration creates
     *   this index via morphs(); this project's custom 200200 table
     *   did not.)
     * - audit_logs: action + user_id - the audit-log list filters by
     *   action and by user (AuditLogController), and every backup /
     *   restore / rollover writes an action-filtered row; both were
     *   full scans. (auditable + created_at already indexed by 180500
     *   / 190000.)
     * All adds are guarded by the getIndexes pattern (migration
     * 180500), so a re-run is a no-op instead of a failure. New
     * migration - Haroon runs `php artisan migrate` (NEVER
     * migrate:fresh) to apply it.
     */
    public function up(): void
    {
        $this->addIndexIfMissing('notifications', 'notifications_notifiable_type_notifiable_id_index', fn (Blueprint $table) => $table->index(['notifiable_type', 'notifiable_id']));
        $this->addIndexIfMissing('audit_logs', 'audit_logs_action_index', fn (Blueprint $table) => $table->index('action'));
        $this->addIndexIfMissing('audit_logs', 'audit_logs_user_id_index', fn (Blueprint $table) => $table->index('user_id'));
    }

    public function down(): void
    {
        $this->dropIndexIfExists('notifications', 'notifications_notifiable_type_notifiable_id_index');
        $this->dropIndexIfExists('audit_logs', 'audit_logs_action_index');
        $this->dropIndexIfExists('audit_logs', 'audit_logs_user_id_index');
    }

    private function addIndexIfMissing(string $table, string $index, callable $add): void
    {
        $indexes = collect(Schema::getIndexes($table))->pluck('name')->all();
        if (! in_array($index, $indexes, true)) {
            Schema::table($table, function (Blueprint $t) use ($add) {
                $add($t);
            });
        }
    }

    private function dropIndexIfExists(string $table, string $index): void
    {
        $indexes = collect(Schema::getIndexes($table))->pluck('name')->all();
        if (! in_array($index, $indexes, true)) {
            return;
        }
        Schema::table($table, function (Blueprint $t) use ($index) {
            $t->dropIndex($index);
        });
    }
};
