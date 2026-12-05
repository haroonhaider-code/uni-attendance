<?php // cache aur cache_locks tables banati hai — Laravel cache system ke liye

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * cache aur cache_locks tables banati hai — Laravel cache system ke liye.
 */
return new class extends Migration
{
    /**
     * Migrations chalati hai (tables banati hai).
     */
    public function up(): void
    {
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary(); // key hi pehchan hai — ek key ki sirf ek cache entry
            $table->mediumText('value');
            $table->bigInteger('expiration')->index();
        });

        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner'); // lock kis ke paas hai, taake doosra process wait kare
            $table->bigInteger('expiration')->index();
        });
    }

    /**
     * Migrations wapas leti hai (tables delete karti hai).
     */
    public function down(): void
    {
        Schema::dropIfExists('cache');
        Schema::dropIfExists('cache_locks');
    }
};
