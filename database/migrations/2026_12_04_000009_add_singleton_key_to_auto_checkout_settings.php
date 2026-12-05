<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration auto_checkout_settings ko singleton banati hai
     * (Master Report 8 P2): table mein sirf EK row honi chahiye.
     * AutoCheckoutSetting::singleton() code mein pehle se yehi
     * enforce karta tha (firstOrCreate), lekin database mein kuch
     * nahi rokta tha ke doosri row na bane — do rows hon to
     * effective() (jo first() parhta hai) row order par depend
     * karne lagta. Constant key DB level par enforce karti hai:
     * singleton_key hamesha 1 hota hai, us par unique index hai.
     * Pehle mojooda rows merge hoti hain (sab se pehli row jeet-ti
     * hai, baqi delete — settings rows mein koi history nahi hoti),
     * taake unique index mojooda data par kabhi fail na ho.
     * singleton() ab row ko usi key se dhoondta hai. NAYI migration
     * hai (000008 wali migration jis ne table banayi thi, Haroon ke
     * laptop par chal chuki hai — usay edit NAHI kiya jata).
     */
    /**
     * Migration aage barhao: auto_checkout_settings mein singleton_key add karo, extra rows merge karo aur unique index lagao.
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

        Schema::table('auto_checkout_settings', function (Blueprint $table) {
            $table->unique('singleton_key');
        });
    }

    /**
     * Rollback: unique index hatao (agar ho), phir singleton_key column hatao.
     */
    public function down(): void
    {
        // Master Report 10: rollback ko guard karo — jo unique index
        // ya column hai hi nahi use drop karna rollback ko fail kar
        // deta hai bajaye no-op ke. (000010-guard migration apni down()
        // ko pehle se aise hi guard karti hai; yeh wali nahi karti thi.)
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

    /** Kya naam wala index mojood hai? (000010-guard migration wala helper.) */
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
