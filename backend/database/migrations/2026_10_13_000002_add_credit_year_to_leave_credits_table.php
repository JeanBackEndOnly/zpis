<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * credit_year = the last year the yearly allowance was added to this credit. The yearly job
     * uses it to add each year exactly once (and to catch up on missed years).
     */
    public function up(): void
    {
        Schema::table('leave_credits', function (Blueprint $table) {
            $table->unsignedSmallInteger('credit_year')->nullable()->after('remaining');
        });

        // Existing credits already have this year's allowance
        DB::table('leave_credits')->update(['credit_year' => (int) date('Y')]);

        // "Others" leave used to have no credits (0). Give the untouched rows the new yearly allowance (10).
        DB::table('leave_credits')
            ->where('leave_type', 'others')
            ->where('used', 0)
            ->where('remaining', 0)
            ->update(['remaining' => 10]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('leave_credits', function (Blueprint $table) {
            $table->dropColumn('credit_year');
        });
    }
};