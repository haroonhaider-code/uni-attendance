<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration profile photo ke liye photo_path column add
     * karti hai — users aur employees dono mein (Haroon,
     * 2026-12-04). Yeh plain profile picture hai, fingerprint /
     * biometric photo NAHI (templates device par hi rehte hain).
     * Path 'public' disk ke hisaab se relative hota hai
     * (storage/app/public/profile-photos/...), `php artisan
     * storage:link` ke baad /storage/... se serve hota hai. Dono
     * tables mein column is liye hai taake bina linked employee record wale login ki bhi photo ho sake; upload ya remove par
     * dono columns sync rehte hain (ek hi file).
     */
    /**
     * Migration aage barhao: users aur employees mein photo_path column add karo.
     */
    public function up(): void
    {
        // Round 6 P2: hasColumn guards (email-notifications migration
        // ki tarah) — aadhi reh gayi pehli run dobara chale to
        // 'duplicate column photo_path' par marr jati thi.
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

    /**
     * Rollback: dono tables se photo_path column hatao.
     */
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
