<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Q9 (security audit 2026-12-08): device_ingestion_logs par
 * created_at ka alag index.
 *
 * Kya karta hai: daily prune (`model:prune`, 90 din se purani
 * receipts) `where created_at < now()-90d` chalata hai. Pehle
 * sirf (device_id, created_at) composite tha, jo created_at
 * wali akeli shart par poori tarah istemal nahi hota tha.
 *
 * Kya NAHI karta: yeh prune ka kaam nahi karta, sirf uski
 * query ko index deta hai. Pruning DeviceIngestionLog::prunable()
 * mein hai, yahan nahi.
 *
 * Yeh NAYI migration hai - purani migrations ki up() dobara
 * nahi likhi gayi, taake Haroon ke laptop ki DB na toote.
 */
return new class extends Migration
{
    public const INDEX_NAME = 'device_ingestion_logs_created_at_index';

    public function up(): void
    {
        $exists = collect(Schema::getIndexes('device_ingestion_logs'))
            ->contains(fn ($index) => $index['name'] === self::INDEX_NAME);

        if ($exists) {
            return;
        }

        Schema::table('device_ingestion_logs', function (Blueprint $table) {
            $table->index('created_at', self::INDEX_NAME);
        });
    }

    public function down(): void
    {
        Schema::table('device_ingestion_logs', function (Blueprint $table) {
            $table->dropIndex(self::INDEX_NAME);
        });
    }
};
