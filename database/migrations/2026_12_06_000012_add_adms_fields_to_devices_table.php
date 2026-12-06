<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADMS device auth fields (Haroon, 2026-12-06 — ADMS ingestion build).
 *
 * WHAT THIS IS FOR: two columns on `devices` so a ZKTeco K40 Pro can be
 * authenticated when it pushes punches to /iclock/cdata —
 * `comm_key_hash` (SHA-256 of the per-device shared secret; the
 * plaintext secret is NEVER stored, so a stolen database backup does
 * not hand out device keys) and `require_comm_key` (strict mode:
 * the push must carry the key, otherwise the device is refused).
 *
 * WHAT THIS IS NOT FOR: this does NOT make the comm key mandatory —
 * real K40 Pro firmware sends NO key in its ADMS push requests (the
 * protocol has no authentication), so the default is SN + IP allowlist
 * and the key is only enforced when the request actually presents one,
 * or when `require_comm_key` is switched on for a device whose
 * requests carry the key (e.g. via a proxy). See
 * AdmsPushController::resolveDevice() for the exact rules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            // Guarded so a re-run (or a laptop that already ran a
            // half-applied copy) never aborts the migrate.
            if (! Schema::hasColumn('devices', 'comm_key_hash')) {
                // SHA-256 hex of the shared secret — one-way only.
                // The plaintext is shown to the admin ONCE at set
                // time and never stored anywhere (not in the DB, not
                // in logs, not in the audit trail).
                $table->string('comm_key_hash', 64)->nullable()->after('port');
            }
            if (! Schema::hasColumn('devices', 'require_comm_key')) {
                // False = standard ADMS behaviour (SN + IP allowlist).
                // True = a push without a matching key is refused
                // with 401. Default false: real firmware sends no key.
                $table->boolean('require_comm_key')->default(false)->after('comm_key_hash');
            }
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            if (Schema::hasColumn('devices', 'require_comm_key')) {
                $table->dropColumn('require_comm_key');
            }
            if (Schema::hasColumn('devices', 'comm_key_hash')) {
                $table->dropColumn('comm_key_hash');
            }
        });
    }
};
