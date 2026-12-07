<?php

use App\Casts\LegacyEncrypted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Encrypt date_of_birth + leave reason at rest (2026-12-05).
     *
     * - employees.date_of_birth: DATE -> TEXT on PostgreSQL (an
     *   encrypted payload does not fit a DATE column). On SQLite
     *   DATE is TEXT affinity already, so no schema change is
     *   needed there - the values are encrypted in place either way.
     * - leaves.reason: already TEXT, no schema change on any driver.
     * - Existing plaintext values are encrypted IN PLACE, row by
     *   row (already-encrypted rows are skipped, so re-running is
     *   safe). Null / empty values are left alone.
     *
     * ORDER MATTERS - run this AFTER `git pull` brings in the new
     * model code: the new Employee::dateOfBirth() mutator and the
     * Leave LegacyEncrypted cast read legacy plaintext fine, so
     * pull-then-migrate never breaks a page. Migrating BEFORE the
     * pull would leave the OLD code parsing encrypted payloads as
     * dates and crashing employee pages until the pull lands.
     *
     * BACK UP FIRST (`php artisan backup:database`) and confirm
     * APP_KEY is set - encryption uses APP_KEY, and a missing key
     * fails this migration loudly on purpose (encrypting with no
     * key is impossible, and a half-encrypted table is worse than
     * a plaintext one). See DEPLOY.md §4b.
     */
    public function up(): void
    {
        if (empty(config('app.key'))) {
            throw new \RuntimeException('APP_KEY is not set - refusing to encrypt date_of_birth / leave reason without a key. Set APP_KEY in .env, then re-run migrate.');
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            // DATE -> TEXT: the stored 'Y-m-d' strings survive the
            // cast unchanged ('1990-05-01'::text = '1990-05-01'),
            // so the encrypt step below sees the same values.
            DB::statement('ALTER TABLE employees ALTER COLUMN date_of_birth TYPE TEXT USING date_of_birth::text');
        }

        $this->encryptColumn('employees', 'date_of_birth');
        $this->encryptColumn('leaves', 'reason');
    }

    /**
     * Reverse: decrypt the values back to plaintext, then put the
     * PostgreSQL column type back to DATE. Rows that are already
     * plaintext (or undecryptable) are left as they are - down()
     * never destroys a value it cannot read.
     */
    public function down(): void
    {
        $this->decryptColumn('employees', 'date_of_birth');
        $this->decryptColumn('leaves', 'reason');

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE employees ALTER COLUMN date_of_birth TYPE DATE USING date_of_birth::date');
        }
    }

    /** Encrypt every plaintext value in one column, skipping nulls, empties and already-encrypted rows. */
    protected function encryptColumn(string $table, string $column): void
    {
        DB::table($table)->whereNotNull($column)->orderBy('id')->chunkById(200, function ($rows) use ($table, $column) {
            foreach ($rows as $row) {
                $value = $row->{$column};
                if (! is_string($value) || $value === '' || LegacyEncrypted::isEncrypted($value)) {
                    continue;
                }
                DB::table($table)->where('id', $row->id)->update([$column => Crypt::encryptString($value)]);
            }
        });
    }

    /** Decrypt every encrypted value in one column back to plaintext. */
    protected function decryptColumn(string $table, string $column): void
    {
        DB::table($table)->whereNotNull($column)->orderBy('id')->chunkById(200, function ($rows) use ($table, $column) {
            foreach ($rows as $row) {
                $value = $row->{$column};
                if (! is_string($value) || $value === '' || ! LegacyEncrypted::isEncrypted($value)) {
                    continue;
                }
                DB::table($table)->where('id', $row->id)->update([$column => Crypt::decryptString($value)]);
            }
        });
    }
};
