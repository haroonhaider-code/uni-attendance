<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration users mein 'Email notifications' ki preference (email_notifications) add karti hai (Haroon, 2026-12-04).
     * Sirf save hoti hai, abhi is par amal nahi hota: email bhejna
     * OFF hai (MAIL_MAILER=log), is liye aaj is column ko kuch parhta nahi;
     * jab SMTP on hoga to sirf opt-in (true) users ko email milega.
     * Default false hai (opt-in, kisi ko surprise opt-out nahi).
     */
    /**
     * Migration aage barhao: users mein email_notifications column add karo (default false).
     */
    public function up(): void
    {
        // Idempotent guard (160000 blocker wali bug class): pehle se
        // migrated DB par no-op.
        if (! Schema::hasColumn('users', 'email_notifications')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('email_notifications')->default(false);
            });
        }
    }

    /**
     * Rollback: users se email_notifications column hatao.
     */
    public function down(): void
    {
        if (Schema::hasColumn('users', 'email_notifications')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('email_notifications');
            });
        }
    }
};
