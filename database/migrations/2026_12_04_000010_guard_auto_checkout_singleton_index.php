<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 8 P1-13: migration 2026_12_04_000009 added
     * singleton_key + a unique index to auto_checkout_settings, but
     * its up() assumed the index did not exist yet — re-running the
     * migration (or a half-finished first run that added the index
     * and then died) fails with "index already exists" instead of
     * being a no-op. This guard migration adds the unique index
     * ONLY when it is missing (sqlite_master on SQLite, pg_indexes
     * on PostgreSQL), after the same merge-first step 000009 does
     * (keep the earliest row, stamp every survivor with 1 — only
     * then is the unique index safe). The column itself is added
     * first when missing, mirroring 000009.
     *
     * down() drops the index only when it exists (and the column
     * only when it exists) — the P2 down() guards.
     */
    public function up(): void
    {
        Schema::table('auto_checkout_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('auto_checkout_settings', 'singleton_key')) {
                $table->integer('singleton_key')->default(1);
            }
        });

        // Merge first: keep the earliest row, drop any extras, then
        // stamp every surviving row with the constant key — only
        // then is the unique index safe to add.
        $ids = DB::table('auto_checkout_settings')->orderBy('id')->pluck('id')->all();
        if (count($ids) > 1) {
            DB::table('auto_checkout_settings')->whereIn('id', array_slice($ids, 1))->delete();
        }
        DB::table('auto_checkout_settings')->update(['singleton_key' => 1]);

        if (! $this->indexExists('auto_checkout_settings_singleton_key_unique')) {
            Schema::table('auto_checkout_settings', function (Blueprint $table) {
                $table->unique('singleton_key');
            });
        }
    }

    public function down(): void
    {
        if ($this->indexExists('auto_checkout_settings_singleton_key_unique')) {
            Schema::table('auto_checkout_settings', function (Blueprint $table) {
                $table->dropUnique(['singleton_key']);
            });
        }

        Schema::table('auto_checkout_settings', function (Blueprint $table) {
            if (Schema::hasColumn('auto_checkout_settings', 'singleton_key')) {
                $table->dropColumn('singleton_key');
            }
        });
    }

    /** True when the named index already exists (any driver). */
    private function indexExists(string $index): bool
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            return (bool) DB::selectOne("SELECT 1 FROM sqlite_master WHERE type = 'index' AND name = ?", [$index]);
        }
        if ($driver === 'pgsql') {
            return (bool) DB::selectOne('SELECT 1 FROM pg_indexes WHERE indexname = ?', [$index]);
        }

        // MySQL: information_schema.statistics.
        return (bool) DB::selectOne(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND index_name = ? LIMIT 1',
            [$index]
        );
    }
};
