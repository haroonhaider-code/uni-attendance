<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * L-13 (2026-12-07): device_ingestion_logs par (serial, result)
 * index - ingestion-status page aur per-device history isi pair
 * par filter karte hain, aur table har pushed line par ek row
 * barhti hai, to index ke baghair har list poori table scan
 * karti hai.
 *
 * Retention pruning ka hissa (model:prune schedule,
 * routes/console.php + DeviceIngestionLog::prunable) isi ke
 * saath aaya hai: 90 din se purani receipts prune hoti hain.
 * Yeh migration sirf index banati hai - pruning ka kaam
 * command/model mein hai, yahan nahi.
 *
 * Yeh NAYI migration hai - purani migrations ki up() dobara
 * nahi likhi gayi, taake Haroon ke laptop ki DB na toote.
 */
return new class extends Migration
{
    public const INDEX_NAME = 'device_ingestion_logs_serial_result_index';

    public function up(): void
    {
        $exists = collect(Schema::getIndexes('device_ingestion_logs'))
            ->contains(fn ($index) => $index['name'] === self::INDEX_NAME);

        if ($exists) {
            return;
        }

        Schema::table('device_ingestion_logs', function (Blueprint $table) {
            $table->index(['serial', 'result'], self::INDEX_NAME);
        });
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS '.self::INDEX_NAME);
    }
};
