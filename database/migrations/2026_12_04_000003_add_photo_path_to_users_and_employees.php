<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Profile photos (Haroon, 2026-12-04): a plain profile picture
     * for the Profile page and employee records - NOT a
     * fingerprint/biometric photo (templates stay on the device).
     * The path is relative to the 'public' disk
     * (storage/app/public/profile-photos/...), served as /storage/...
     * after `php artisan storage:link`. Both tables carry the column
     * so a login without a linked employee record can still have a
     * photo; the two columns are kept in sync (same file) whenever
     * a photo is uploaded or removed.
     */
    public function up(): void
    {
        // Round 6 P2: hasColumn guards (like the email-notifications
        // migration) - a partial-failure re-run used to die on
        // "duplicate column photo_path".
        if (! Schema::hasColumn('users', 'photo_path')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('photo_path')->nullable()->after('email');
            });
        }

        if (! Schema::hasColumn('employees', 'photo_path')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->string('photo_path')->nullable()->after('email');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'photo_path')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('photo_path');
            });
        }

        if (Schema::hasColumn('employees', 'photo_path')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('photo_path');
            });
        }
    }
};
