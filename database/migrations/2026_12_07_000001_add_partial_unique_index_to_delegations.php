<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * L-12 (2026-12-07): active delegations par partial unique index
 * - ek user + department ki ek waqt mein sirf ek unrevoked
 * delegation ho sakti hai.
 *
 * WHAT THIS IS FOR: Delegation::grant() ka app-level check
 * (active duplicate ho to refuse) race mein do grants se nahi
 * bacha sakta - DB index woh gap band karta hai. Partial is
 * liye hai ke revoked ya expired delegation dobara grant ko na
 * roke: sirf revoked_at IS NULL wali rows unique hain.
 *
 * WHAT THIS IS NOT FOR: yeh expiry enforce NAHI karta -
 * expiry abhi bhi gate par check hoti hai (Delegation::
 * isActive). Index mein CURRENT_DATE jaisi shart nahi lag
 * sakti (PostgreSQL ko index predicate mein immutable function
 * chahiye), is liye "active" ka matlab yahan sirf "not
 * revoked" hai; grant() expired lekin unrevoked rows ko pehle
 * revoke kar deta hai, taake dobara grant index se na takraye.
 *
 * Yeh NAYI migration hai - purani migrations ki up() dobara
 * nahi likhi gayi, taake Haroon ke laptop ki DB na toote.
 */
return new class extends Migration
{
    public const INDEX_NAME = 'delegations_user_department_active_unique';

    public function up(): void
    {
        $exists = collect(Schema::getIndexes('delegations'))
            ->contains(fn ($index) => $index['name'] === self::INDEX_NAME);

        if ($exists) {
            return;
        }

        DB::statement(
            'CREATE UNIQUE INDEX '.self::INDEX_NAME.' ON delegations (user_id, department_id) WHERE revoked_at IS NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS '.self::INDEX_NAME);
    }
};
