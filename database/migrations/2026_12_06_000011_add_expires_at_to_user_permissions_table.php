<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Time-bound grants (Haroon, 2026-12-06, Phase 3): the generic
 * expiry mechanism for per-user grants.
 *
 * `expires_at` is a DATE, NULL = never expires (today's behaviour,
 * unchanged). A grant with expires_at before today is inert - the
 * gate check treats it as not granted, and it stops showing as an
 * extra right. No cleanup job deletes it: the row stays as the
 * record of what was granted and when it lapsed.
 */
return new class extends Migration
{
    public function up(): void
    {
        // L-13 (2026-12-07): hasColumn guard - dobara chale to
        // duplicate column error na de (partially migrated DB ya
        // dobara run).
        if (Schema::hasColumn('user_permissions', 'expires_at')) {
            return;
        }

        Schema::table('user_permissions', function (Blueprint $table) {
            $table->date('expires_at')->nullable()->after('granted');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('user_permissions', 'expires_at')) {
            return;
        }

        Schema::table('user_permissions', function (Blueprint $table) {
            $table->dropColumn('expires_at');
        });
    }
};
