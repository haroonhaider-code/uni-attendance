<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * G3 (Haroon, 2026-12-06): email_notifications ka default false tha,
 * is liye alerts "dead by default" the — SMTP on hone ke baad bhi
 * kisi ko alert email nahi jati (AlertMailer har recipient ko
 * email_notifications par filter karta hai). Yeh migration maujooda
 * Admin / super_admin / HR / IT users ko ON karti hai; naye users
 * ke liye User model ka $attributes default true hai.
 *
 * Plain employees ko migration ON nahi karti — woh alert recipients
 * nahi hote (AlertMailer ko caller sirf Admin/HR/IT deta hai).
 * Koi user apni Profile se ise kabhi bhi OFF kar sakta hai.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereIn('role', ['admin', 'super_admin', 'hr', 'it'])
            ->where('email_notifications', false)
            ->update(['email_notifications' => true]);
    }

    public function down(): void
    {
        DB::table('users')
            ->whereIn('role', ['admin', 'super_admin', 'hr', 'it'])
            ->where('email_notifications', true)
            ->update(['email_notifications' => false]);
    }
};
