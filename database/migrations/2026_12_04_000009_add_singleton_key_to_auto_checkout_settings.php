<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Report 8 P2: the auto check-out settings table must hold
     * exactly ONE row (a singleton). AutoCheckoutSetting::singleton()
     * already enforced that in code (firstOrCreate), but nothing in
     * the database stopped a second row - two rows would make
     * effective() (which reads first()) depend on row order.
     *
     * A constant key enforces it at the DB level: singleton_key is
     * always 1, with a unique index on it. Existing rows are merged
     * first (the earliest row wins, the rest are deleted - settings
     * rows carry no history), so the unique index can never fail on
     * existing data. singleton() now looks the row up by that key.
     *
     * NEW migration (the 000008 migration that created the table
     * already ran on Haroon's laptop - it is NOT edited).
     */
    public function up(): void
    {
        Schema::table('auto_checkout_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('auto_checkout_settings', 'singleton_key')) {
                $table->integer('singleton_key')->default(1);
            }
        });

        // Merge first: keep the earliest row, drop any extras, then
        // stamp every surviving row with the constant key - only
        // then is the unique index safe to add.
        $ids = DB::table('auto_checkout_settings')->orderBy('id')->pluck('id')->all();
        if (count($ids) > 1) {
            DB::table('auto_checkout_settings')->whereIn('id', array_slice($ids, 1))->delete();
        }
        DB::table('auto_checkout_settings')->update(['singleton_key' => 1]);

        Schema::table('auto_checkout_settings', function (Blueprint $table) {
            $table->unique('singleton_key');
        });
    }

    public function down(): void
    {
        // Master Report 10: guard the rollback - dropping a unique
        // index or a column that is not there fails the rollback
        // instead of being a no-op. (The 000010-guard migration
        // already guards its own down() this way; this one did not.)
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

    /** Does a named index exist? (Same helper as migration 000010-guard.) */
    private function indexExists(string $name): bool
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            return (bool) DB::selectOne("SELECT 1 AS x FROM sqlite_master WHERE type = 'index' AND name = ?", [$name]);
        }

        if ($driver === 'pgsql') {
            return (bool) DB::selectOne('SELECT 1 AS x FROM pg_indexes WHERE indexname = ?', [$name]);
        }

        // MySQL: information_schema.statistics.
        return (bool) DB::selectOne(
            'SELECT 1 AS x FROM information_schema.statistics WHERE table_schema = DATABASE() AND index_name = ? LIMIT 1',
            [$name]
        );
    }
};
