<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Four punches per day:
     *   time_in       = Time in (AM)   (already there)
     *   time_out_am   = Time out (AM)  (going to lunch)   NEW
     *   time_in_pm    = Time in (PM)   (back from lunch)  NEW
     *   time_out      = Time out (PM)  (already there)
     * The two new punches are optional, so old rows stay valid.
     */
    public function up(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->time('time_out_am')->nullable()->after('time_in_method');
            $table->string('time_out_am_method', 20)->nullable()->after('time_out_am');
            $table->time('time_in_pm')->nullable()->after('time_out_am_method');
            $table->string('time_in_pm_method', 20)->nullable()->after('time_in_pm');
        });
    }

    public function down(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->dropColumn(['time_out_am', 'time_out_am_method', 'time_in_pm', 'time_in_pm_method']);
        });
    }
};