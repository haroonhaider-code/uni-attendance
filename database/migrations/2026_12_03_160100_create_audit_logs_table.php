<?php // audit_logs table banati hai — har change ka record: kisne, kya, kab

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * audit_logs table banati hai — har change ka record: kisne, kya, kab.
 */
return new class extends Migration
{
    /**
     * audit_logs table banati hai.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // user delete ho to log phir bhi rahe, sirf user ka link khatam ho
            $table->string('action');
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            // Append-only: sirf created_at hai, updated_at nahi. Rows app
            // se kabhi update ya delete nahi hoti (is ka koi route hai hi nahi).
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * audit_logs table delete karti hai (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
