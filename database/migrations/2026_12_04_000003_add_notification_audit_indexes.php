<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration Round 5 audit mein mile hue missing indexes
     * lagati hai. notifications par (notifiable_type,
     * notifiable_id) composite — nav bell + mobile menu har page
     * load par unreadNotifications() chalate hain, index ke baghair
     * har page par full-table scan hota tha. audit_logs par action
     * aur user_id — audit list in dono se filter karti hai aur har
     * backup / restore / rollover action-filtered row likhta hai,
     * dono full scan the. (auditable + created_at pehle se indexed
     * hain — 180500 / 190000.) Sab adds getIndexes guard ke saath
     * hain, is liye dobara chalana no-op hai, fail nahi.
     *
     *
     *
     *
     *
     *
     *
     *
     */
    /**
     * Migration aage barhao: notifications aur audit_logs par missing indexes lagao (jo pehle se hon unhein chhoro).
     */
    public function up(): void
    {
        $this->addIndexIfMissing('notifications', 'notifications_notifiable_type_notifiable_id_index', fn (Blueprint $table) => $table->index(['notifiable_type', 'notifiable_id']));
        $this->addIndexIfMissing('audit_logs', 'audit_logs_action_index', fn (Blueprint $table) => $table->index('action'));
        $this->addIndexIfMissing('audit_logs', 'audit_logs_user_id_index', fn (Blueprint $table) => $table->index('user_id'));
    }

    /**
     * Rollback: teeno indexes hatao (jo mojood hon).
     */
    public function down(): void
    {
        $this->dropIndexIfExists('notifications', 'notifications_notifiable_type_notifiable_id_index');
        $this->dropIndexIfExists('audit_logs', 'audit_logs_action_index');
        $this->dropIndexIfExists('audit_logs', 'audit_logs_user_id_index');
    }

    /**
     * Index sirf tab lagao jab woh pehle se na ho — dobara chalana no-op hai.
     */
    private function addIndexIfMissing(string $table, string $index, callable $add): void
    {
        $indexes = collect(Schema::getIndexes($table))->pluck('name')->all();
        if (! in_array($index, $indexes, true)) {
            Schema::table($table, function (Blueprint $t) use ($add) {
                $add($t);
            });
        }
    }

    /**
     * Index sirf tab hatao jab woh mojood ho — rollback dobara chalana safe hai.
     */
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
