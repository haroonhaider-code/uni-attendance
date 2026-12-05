<?php // employees table banati hai — staff ka record: ID, department, shift, role

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * employees table banati hai — staff ka record: ID, department, shift, role.
 */
return new class extends Migration
{
    /**
     * employees table banati hai.
     */
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_id')->unique(); // har employee ka code unique hai (punch aur login isi se jorte hain)
            $table->string('name');
            $table->string('designation')->nullable();
            $table->string('email')->nullable()->unique();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete(); // department delete ho to employee ka record bach jaye, sirf link khatam ho
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete(); // shift delete ho to employee ka record bach jaye, sirf link khatam ho
            $table->string('campus')->default('CFD Campus');
            $table->enum('role', ['employee', 'admin', 'super_admin'])->default('employee'); // staff file par role; login rights users.role se milte hain (donon sync hote hain)
            $table->boolean('is_active')->default(true); // jo employee kaam par na ho use band karne ke liye, delete kiye baghair
            $table->timestamps();
        });
    }

    /**
     * employees table delete karti hai (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};