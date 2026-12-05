<?php // devices table banati hai — biometric machines (ZKTeco waghera) ka record

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * devices table banati hai — biometric machines (ZKTeco waghera) ka record.
 */
return new class extends Migration
{
    /**
     * devices table banati hai.
     */
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('brand');
            $table->string('model')->nullable();
            $table->string('serial')->nullable()->unique(); // har machine ka serial number unique hai; khaali ho sakta hai agar serial na pata ho
            $table->string('ip_address')->nullable();
            $table->integer('port')->default(4370); // ZKTeco machines ka standard port
            $table->enum('connection_type', ['adms_push', 'sdk_pull', 'isapi', 'biostar_api', 'csv_usb']); // machine kis tareeqe se data bhejti hai — alag brands ke alag tareeqe
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable(); // machine aakhri dafa kab online dikhi (offline alert ke liye)
            $table->timestamps();
        });
    }

    /**
     * devices table delete karti hai (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};