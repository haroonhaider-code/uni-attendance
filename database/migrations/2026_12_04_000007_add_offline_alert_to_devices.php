<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration devices mein offline alert ki per-device
     * settings + episode tracking deti hai (2026-12-04).
     * offline_threshold_minutes (nullable): kitne minute bina
     * contact ke device OFFLINE mana jaye — NULL ka matlab Device
     * Settings ka global default (15 minute).
     * offline_alerts_enabled: per-device on/off (default true) —
     * global switch Device Settings mein hai; alert tabhi fire hota
     * hai jab dono on hon. offline_since (nullable): maujooda
     * offline episode kab shuru hui (last_seen_at + threshold) —
     * NULL ka matlab koi episode nahi. offline_alert_sent_at
     * (nullable): is episode ka alert kab bheja gaya — NULL ka
     * matlab is episode ke liye abhi alert nahi gaya; yehi cheez
     * 5-minute wali check ko rokhti hai ke device theek hone tak
     * har run par ek alert spam na kare. offline_since /
     * offline_alert_sent_at mass-assignable NAHI hain (Device::
     * $fillable dekhein) — sirf devices:check-offline command
     * inhein likhta hai, bilkul waisi hi jaise last_seen_at sirf
     * asal ingestion run likhta hai. Form se episode fake nahi ho
     * sakti. Sachi rule: OFFLINE sirf last_seen_at (aakhri asal
     * punch / heartbeat / ADMS contact) se tay hota hai. App server
     * campus LAN ko ping nahi kar sakta, is liye live reachability
     * ka dawa kabhi nahi kiya jata. Jo device KABHI dekha hi nahi
     * gaya (last_seen_at NULL) use offline flag nahi kiya jata —
     * pehle contact tak 'Never seen' dikhta hai.
     *
     *
     */
    /**
     * Migration aage barhao: devices mein offline threshold, alert switch aur episode columns (offline_since, offline_alert_sent_at) add karo.
     */
    public function up(): void
    {
        // Master Report 10: hasColumn guards — dobara chalane (ya
        // aadhi reh gayi pehli run) par pehle 'column already exists'
        // se marr jata tha. Fresh migrate par behaviour waisa hi hai.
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

    /**
     * Rollback: offline wale chaaro columns hatao (jo mojood hon).
     */
    public function down(): void
    {
        // Master Report 10: rollback ko bhi waisi hi guard karo jaisi
        // up() mein hai — jo column hai hi nahi use drop karna
        // rollback ko fail kar deta hai bajaye no-op ke.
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
