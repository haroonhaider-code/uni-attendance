<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-user "Email notifications" preference (Haroon, 2026-12-04):
     * stored now, NOT acted on yet. Email sending is OFF (MAIL_MAILER
     * =log), so nothing reads this column today; when SMTP is enabled
     * later, only users who opted in (true) get email notifications.
     * Default false (opt-in, never opt-out by surprise).
     */
    public function up(): void
    {
        // Idempotent guard (same class of bug as the 160000 blocker):
        // no-op on already-migrated DBs.
        if (! Schema::hasColumn('users', 'email_notifications')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('email_notifications')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'email_notifications')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('email_notifications');
            });
        }
    }
};
