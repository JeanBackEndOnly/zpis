<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remember how each time in / time out was recorded (fingerprint or face).
     */
    public function up(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->string('time_in_method', 20)->nullable()->after('time_in');
            $table->string('time_out_method', 20)->nullable()->after('time_out');
        });
    }

    public function down(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->dropColumn(['time_in_method', 'time_out_method']);
        });
    }
};