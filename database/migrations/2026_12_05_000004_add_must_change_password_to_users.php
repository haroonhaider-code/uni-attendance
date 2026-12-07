<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Must-change-password flag (audit Q3, 2026-12-05): Admin jab naya
     * login account banata hai to user ko pehli login par apna password
     * badalna LAZMI hai - Admin ka diya hua password permanent nahi
     * reh sakta. Default FALSE hai, is liye puranay accounts (seeder
     * admin haroon@uni.local samet) kabhi force nahi hotay; sirf
     * UserController::store() naye user par isay TRUE karta hai, aur
     * PasswordController / NewPasswordController password badalnay par
     * isay FALSE karte hain.
     */
    public function up(): void
    {
        // Idempotent guard (same class of bug as the 160000 blocker):
        // no-op on already-migrated DBs.
        if (! Schema::hasColumn('users', 'must_change_password')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('must_change_password')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'must_change_password')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('must_change_password');
            });
        }
    }
};
