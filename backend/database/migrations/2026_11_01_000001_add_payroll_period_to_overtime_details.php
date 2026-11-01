<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step H3: remember which payroll period paid an overtime request.
 * Payroll fills it when it processes attendance (step P3). An approved request that is still empty and whose
 * date lies in an approved period is paid by the next period that is processed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('overtime_details', function (Blueprint $table) {
            $table->foreignId('payroll_period_id')->nullable()->after('overtime_status')
                ->constrained('payroll_periods')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('overtime_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payroll_period_id');
        });
    }
};