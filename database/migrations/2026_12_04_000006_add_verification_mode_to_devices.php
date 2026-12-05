<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration per-device verification mode deti hai — dual
     * verification (2026-12-04). Haroon ne device add/edit form par
     * select box manga tha: Thumb (Fingerprint) only, Card only,
     * Face only, Fingerprint + Card, Face + Card — default Thumb
     * (Fingerprint) only, admin kabhi bhi badal sakta hai. Plain
     * string columns hain (enum nahi) taake future factor PostgreSQL
     * par enum rebuild ke baghair add ho sake. Sachi hardware note:
     * ZKTeco K40 Pro mein fingerprint + card hi hai — us mein face
     * camera NAHI hai. Face modes future face-capable device ke
     * liye hain aur UI mein aise hi label hain; K40 Pro par Face
     * select karne par warning dikhti hai, kabhi ye dawa nahi ke
     * face verification us par chalti hai. Punches ko
     * verification_factors milte hain (comma-separated factors jo
     * device ne asal mein report kiye, masalan 'fingerprint,card')
     * aur verification_status: 'verified' (zaroori factors sab
     * mojood), 'incomplete' (dual mode ko 2 factors chahiye the
     * lekin kam aaye — punch RAKHA jata hai aur FLAG hota hai, kabhi
     * fake nahi kiya jata), 'not_applicable' (manual / HR-correction
     * / CSV punch — koi device verification nahi). Purani rows ka
     * status NULL rehta hai (is feature se pehle ki maloom nahi);
     * list view mein un ke liye '—' dikhta hai.
     *
     */
    /**
     * Migration aage barhao: devices mein verification_mode aur attendance_punches mein verification_factors / verification_status add karo.
     */
    public function up(): void
    {
        // Master Report 10: hasColumn guards — dobara chalane (ya
        // aadhi reh gayi pehli run) par pehle 'column already exists'
        // se marr jata tha, bajaye no-op ke. Fresh migrate par
        // behaviour waisa hi hai: columns bilkul waisi hi add hoti
        // hain.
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

    /**
     * Rollback: verification wale columns hatao (jo mojood hon).
     */
    public function down(): void
    {
        // Master Report 10: rollback ko bhi waisi hi guard karo jaisi
        // up() mein hai — jo column hai hi nahi use drop karna
        // rollback ko fail kar deta hai bajaye no-op ke.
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
