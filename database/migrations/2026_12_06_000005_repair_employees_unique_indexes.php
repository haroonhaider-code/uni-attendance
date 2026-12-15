<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Repair (Haroon, 2026-12-06): employees ke UNIQUE indexes
 * wapas lao - jo pehli FK wali migration ke aadhe rebuild mein
 * kho gaye thay.
 *
 * Kya hua tha: 2026_12_06_000001 (FK wali) ne SQLite rebuild
 * chalaya - __temp__ table bani, data copy hua, purani table
 * drop hui, rename hua - phir index dobara banate waqt
 * "sqlite_autoindex_employees_1" reserved naam par fail hua.
 * Natija (laptop par db:table se confirm): dono naye columns
 * maujood hain, lekin employee_id aur email ke UNIQUE indexes
 * GONE hain - sirf department/shift/is_active wale plain
 * indexes bache hain. FKs sahi salamat hain.
 *
 * Ye migration:
 * 1. Agar __temp__employees ka debris para ho aur wo KHALI
 *    ho to use hata deti hai. Agar us mein rows hon to use
 *    chhede baghair chhor deti hai - live jaisa data kabhi
 *    delete nahi karna.
 * 2. employees.employee_id aur employees.email par UNIQUE
 *    index banati hai - sahi naamon se
 *    (employees_employee_id_unique, employees_email_unique) -
 *    lekin SIRF wahan jahan pehle se koi UNIQUE index us
 *    column ko cover na karta ho. Fresh DB par original
 *    create migration ke sqlite_autoindex_* dono columns ko
 *    cover karte hain, to ye migration wahan NO-OP hai -
 *    kabhi doosra redundant unique index nahi banta.
 *
 * Agar data mein pehle se duplicate employee_id ya email ho
 * to CREATE UNIQUE INDEX zor se fail hoga - ye sahi hai,
 * duplicate khamoshi se delete nahi karne.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Rebuild ka bacha hua khali temp table, agar ho to.
        if (Schema::hasTable('__temp__employees')) {
            if (DB::table('__temp__employees')->count() === 0) {
                Schema::drop('__temp__employees');
            }
            // Rows hon to chhor do - ho sakta hai wo live data ho.
        }

        // 2. UNIQUE wapas lao - sirf jahan missing ho.
        $this->ensureUniqueIndex('employee_id', 'employees_employee_id_unique');
        $this->ensureUniqueIndex('email', 'employees_email_unique');
    }

    /**
     * Us column par UNIQUE index banao, sirf agar koi UNIQUE
     * index pehle se us column ko cover na karta ho. Driver
     * aware hai: SQLite par sqlite_autoindex_* bhi cover
     * mana jata hai, PostgreSQL par constraint wale indexes
     * bhi - dono par Schema::getIndexes() ek jaisa jawab
     * deta hai (name / columns / unique / primary).
     */
    protected function ensureUniqueIndex(string $column, string $indexName): void
    {
        foreach (Schema::getIndexes('employees') as $index) {
            $unique = $index['unique'] ?? false;
            $columns = $index['columns'] ?? [];
            if ($unique && $columns === [$column]) {
                return;
            }
        }

        Schema::table('employees', function (Blueprint $table) use ($column, $indexName) {
            $table->unique($column, $indexName);
        });
    }

    public function down(): void
    {
        // Team 3 review 2026-12-15: jaan boojh kar NO-OP hai.
        // Yeh unique indexes load-bearing hain - attendance_punches
        // ka FK employees(employee_id) isi unique par khara hai, is
        // liye PostgreSQL par purana down() SQLSTATE 2BP01 se fail
        // hota tha aur poora rollback wahin ruk jata tha. Fresh DB
        // par up() waisay bhi no-op tha (unique create-table se
        // aaya tha), to rollback mein use girana ghalat bhi tha.
        // Unique girana kabhi mehfooz nahi: duplicate employee_id /
        // email ka darwaza khul jata hai. Wapas up() chalane par
        // ensureUniqueIndex() maujooda unique dekh kar no-op rehta
        // hai, is liye down/up cycle saaf rehta hai.
    }
};
