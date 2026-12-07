<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dual verification (2026-12-04): per-device verification mode.
     *
     * Haroon asked for a select box on the device add/edit form:
     * Thumb (Fingerprint) only, Card only, Face only, Fingerprint +
     * Card, Face + Card - default Thumb (Fingerprint) only, admin can
     * change it any time. Plain string columns (not enum) so a future
     * factor can be added without an enum rebuild on PostgreSQL.
     *
     * Honest hardware note: the ZKTeco K40 Pro has fingerprint + card
     * only - it has NO face camera. Face modes are offered for a
     * future face-capable device and are labelled as such in the UI;
     * selecting Face on a K40 Pro shows a warning, never a claim that
     * face verification works on it.
     *
     * Punches gain verification_factors (comma-separated factors the
     * device actually reported, e.g. "fingerprint,card") and
     * verification_status: 'verified' (all required factors present),
     * 'incomplete' (dual mode required 2 factors but fewer arrived -
     * the punch is KEPT and FLAGGED, never faked), 'not_applicable'
     * (manual / HR-correction / CSV punches - no device verification).
     * Existing rows keep NULL status (unknown - recorded before this
     * feature); the list view shows '-' for them.
     */
    public function up(): void
    {
        // Master Report 10: hasColumn guards - a re-run (or a
        // half-finished first run) used to die with "column already
        // exists" instead of being a no-op. Behaviour on a fresh
        // migrate is unchanged: the columns are still added exactly
        // as before.
        Schema::table('devices', function (Blueprint $table) {
            if (! Schema::hasColumn('devices', 'verification_mode')) {
                $table->string('verification_mode')->default('fingerprint')->after('connection_type');
            }
        });

        Schema::table('attendance_punches', function (Blueprint $table) {
            if (! Schema::hasColumn('attendance_punches', 'verification_factors')) {
                $table->string('verification_factors')->nullable()->after('device_serial');
            }
            if (! Schema::hasColumn('attendance_punches', 'verification_status')) {
                $table->string('verification_status')->nullable()->after('verification_factors');
            }
        });
    }

    public function down(): void
    {
        // Master Report 10: dropping a column that is not there
        // fails the rollback instead of being a no-op - guard it
        // the same way up() is guarded.
        Schema::table('attendance_punches', function (Blueprint $table) {
            $drop = [];
            foreach (['verification_factors', 'verification_status'] as $column) {
                if (Schema::hasColumn('attendance_punches', $column)) {
                    $drop[] = $column;
                }
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });

        Schema::table('devices', function (Blueprint $table) {
            if (Schema::hasColumn('devices', 'verification_mode')) {
                $table->dropColumn('verification_mode');
            }
        });
    }
};
