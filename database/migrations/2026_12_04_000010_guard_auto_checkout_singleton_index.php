<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration auto_checkout_settings ke singleton unique
     * index par guard lagati hai (Master Report 8 P1-13): migration
     * 2026_12_04_000009 ne singleton_key + unique index add kiye
     * the, lekin uski up() assume karti thi ke index abhi bana hi
     * nahi — migration dobara chalane (ya aadhi reh gayi pehli run
     * jis ne index bana kar phir marr jana ho) par 'index already
     * exists' se fail hoti thi bajaye no-op ke. Yeh guard migration
     * unique index SIRF tab add karti hai jab woh missing ho (SQLite par sqlite_master, PostgreSQL par pg_indexes), aur us
     * se pehle 000009 wala merge-first step bhi karti hai (sab se
     * pehli row rakho, baqi ko 1 stamp karo — tabhi unique index
     * lagana safe hai). Column bhi pehle add hota hai jab missing
     * ho, 000009 jaisa. down() index sirf tab drop karti hai jab woh
     * mojood ho (aur column bhi sirf tab jab mojood ho) — P2 down()
     * guards.
     */
    /**
     * Migration aage barhao: singleton_key column (agar missing ho) aur unique index (agar missing ho) lagao — pehle rows merge karo.
     */
    public function up(): void
    {
        Schema::table('auto_checkout_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('auto_checkout_settings', 'singleton_key')) {
                $table->integer('singleton_key')->default(1);
            }
        });

        // Pehle merge karo: sab se pehli row rakho, extra rows hatao,
        // phir bachne wali har row par constant key lagao — tabhi
        // unique index lagana safe hai.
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

    /**
     * Rollback: unique index hatao (agar ho), phir singleton_key column hatao (agar ho).
     */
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

    /** Sach hai jab naam wala index pehle se mojood ho (kisi bhi driver par). */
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
