<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Device Offline Alert (2026-12-04): per-device offline settings
     * + episode tracking.
     *
     * - offline_threshold_minutes (nullable): minutes without contact
     *   before the device counts as OFFLINE. NULL = use the global
     *   default from Device Settings (15 minutes).
     * - offline_alerts_enabled: per-device on/off for the offline
     *   alert (default true). The global switch lives in Device
     *   Settings; both must be on for an alert to fire.
     * - offline_since (nullable): when the CURRENT offline episode
     *   started (last_seen_at + threshold). NULL = not in an episode.
     * - offline_alert_sent_at (nullable): when the alert for the
     *   current episode was sent. NULL = not alerted yet for this
     *   episode — this is what stops the 5-minute check from spamming
     *   one alert per run until the device recovers.
     *
     * offline_since / offline_alert_sent_at are NOT mass-assignable
     * (see Device::$fillable) — only the devices:check-offline
     * command writes them, exactly like last_seen_at is only written
     * by a real ingestion run. A form can never fake an episode.
     *
     * Honest rule: OFFLINE is decided from last_seen_at (last real
     * punch / heartbeat / ADMS contact) only. The app server cannot
     * ping the campus LAN, so no live reachability is ever claimed.
     * A device that has NEVER been seen (last_seen_at NULL) is NOT
     * flagged offline — it shows "Never seen" until its first contact.
     */
    public function up(): void
    {
        // Master Report 10: hasColumn guards — a re-run (or a
        // half-finished first run) used to die with "column already
        // exists". Behaviour on a fresh migrate is unchanged.
        Schema::table('devices', function (Blueprint $table) {
            if (! Schema::hasColumn('devices', 'offline_threshold_minutes')) {
                $table->integer('offline_threshold_minutes')->nullable()->after('verification_mode');
            }
            if (! Schema::hasColumn('devices', 'offline_alerts_enabled')) {
                $table->boolean('offline_alerts_enabled')->default(true)->after('offline_threshold_minutes');
            }
            if (! Schema::hasColumn('devices', 'offline_since')) {
                $table->timestamp('offline_since')->nullable()->after('last_seen_at');
            }
            if (! Schema::hasColumn('devices', 'offline_alert_sent_at')) {
                $table->timestamp('offline_alert_sent_at')->nullable()->after('offline_since');
            }
        });
    }

    public function down(): void
    {
        // Master Report 10: guard the rollback the same way up()
        // is guarded — dropping a column that is not there fails
        // the rollback instead of being a no-op.
        Schema::table('devices', function (Blueprint $table) {
            $drop = [];
            foreach (['offline_threshold_minutes', 'offline_alerts_enabled', 'offline_since', 'offline_alert_sent_at'] as $column) {
                if (Schema::hasColumn('devices', $column)) {
                    $drop[] = $column;
                }
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
