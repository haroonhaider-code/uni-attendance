<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Team 4 (2026-12-15): approved leave ne asal mein kitne din
     * consume kiye, saal ke hisaab se snapshot.
     *
     * Yeh kis liye hai: cancel / re-pend par release pehle range
     * ko DOBARA gin kar hota tha - beech mein holiday add/move ho
     * jaye ya employee ki shift/off-days badal jayein to release
     * consume se kam ya zyada ho jata tha aur balance mein din
     * phans jate thay (ya ghayab ho jate thay). Ab approval par
     * consumed split yahan likha jata hai aur release bilkul
     * wahi din wapas karta hai.
     *
     * Yeh kis liye NAHI hai: purani approved rows ka backfill
     * nahi hota - un ka snapshot null rehta hai aur release purane
     * dobara-gin-ne wale hisaab par girta hai, kyunke asal
     * consumed din ab maloom nahi ho sakte.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('leaves', 'consumed_days_by_year')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->json('consumed_days_by_year')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('leaves', 'consumed_days_by_year')) {
            Schema::table('leaves', function (Blueprint $table) {
                $table->dropColumn('consumed_days_by_year');
            });
        }
    }
};
