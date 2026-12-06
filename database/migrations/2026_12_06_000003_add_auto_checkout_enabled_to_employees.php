<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-employee auto check-out (Haroon, 2026-12-06): har employee
 * ke liye alag tick — ON ho to shift end par system khud
 * check-out kar de, OFF ho to kabhi nahi. Event wale din ka hal:
 * OFF wala banda khud Out karta hai (23:30 tak kaam), is liye
 * uska overtime zaya nahi hota — grace yaad rakhne par koi
 * inhisar nahi.
 *
 * auto_checkout_enabled: NULL = shift ke peeche chalo (ON
 * jaisa) — purani rows NULL rehti hain, unka behaviour bilkul
 * nahi badalta. Sirf explicit false = kabhi auto check-out nahi.
 * (Employee::wantsAutoCheckout() ye rule lagata hai; 'boolean'
 * cast jaan-boojh kar nahi hai, kyunke cast NULL ko false bana
 * deta — purani rows ghalat OFF ho jatin.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('auto_checkout_enabled')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('auto_checkout_enabled');
        });
    }
};
