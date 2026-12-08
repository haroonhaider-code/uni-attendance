<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Red-team Group F (R1 + R8, 2026-12-09): ADMS legacy grace flag.
     *
     * WHAT THIS IS FOR: fail-closed ADMS auth must not silently brick
     * the K40 Pro already on the wall. Devices created BEFORE this
     * fix may have no comm key, require_comm_key off, or no IP set -
     * under the new rules their pushes would all be refused. This
     * migration marks exactly those rows as legacy-insecure, so
     * their pushes keep working (with a warning) until an admin
     * completes the migration on the device page: set a comm key on
     * the machine AND in the software, set the device IP, and turn
     * the key requirement on. Devices created AFTER this migration
     * get the flag off (default false), so serial-only pushes to
     * them are refused outright.
     *
     * WHAT THIS IS NOT FOR: this is NOT a permanent exception - the
     * flag is cleared by DeviceController::update() as soon as the
     * device is secured, and the device page shows a blocking
     * warning while it is set. It is NOT a secret and NOT auth: a
     * legacy device is still checked (IP when one is set, a
     * presented key must match) - it only keeps the old
     * key-optional / IP-optional behaviour.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('devices', 'adms_legacy_insecure')) {
            Schema::table('devices', function (Blueprint $table) {
                $table->boolean('adms_legacy_insecure')->default(false)->after('require_comm_key');
            });
        }

        // Backfill: ADMS devices that are not fully secured yet.
        // A device is secured only when it has a comm key hash AND
        // require_comm_key on AND an IP set - anything else is legacy.
        DB::table('devices')
            ->where('connection_type', 'adms_push')
            ->where(function ($query) {
                $query->whereNull('comm_key_hash')
                    ->orWhere('require_comm_key', false)
                    ->orWhereNull('ip_address')
                    ->orWhere('ip_address', '');
            })
            ->update(['adms_legacy_insecure' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('devices', 'adms_legacy_insecure')) {
            Schema::table('devices', function (Blueprint $table) {
                $table->dropColumn('adms_legacy_insecure');
            });
        }
    }
};
