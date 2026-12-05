<?php // notifications table banati hai — Laravel standard table, leave faislon ki in-app notifications ke liye

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * notifications table banati hai — Laravel standard table, leave faislon
 * ki in-app notifications ke liye.
 */
return new class extends Migration
{
    /**
     * Database notifications table (Panel P1, 2026-12-03): standard
     * Laravel notifications table, jo leave-decision notifications ko
     * in-app (database channel) dikhati hai. Email/SMTP ka is se koi
     * lena dena nahi. Guarded hai taake dobara run kabhi error na de.
     */
    public function up(): void
    {
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('notifiable_type');
                $table->unsignedBigInteger('notifiable_id');
                $table->string('type');
                $table->mediumText('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * notifications table delete karti hai (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
