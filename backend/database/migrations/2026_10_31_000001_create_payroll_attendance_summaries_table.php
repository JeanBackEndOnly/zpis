<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step P3: what each employee's attendance means for pay in one payroll period.
 * One row per employee and period. Payroll fills it from the Daily Time Record (DtrCalculator),
 * the holiday calendar, approved leave and approved overtime. The computation (step P5) reads it.
 * All "minutes" columns are whole minutes; the "days" columns are whole days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_attendance_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employee_information')->cascadeOnDelete();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods')->cascadeOnDelete();

            $table->unsignedSmallInteger('scheduled_days')->default(0);
            $table->unsignedSmallInteger('present_days')->default(0);
            $table->unsignedSmallInteger('absent_days')->default(0);
            $table->unsignedSmallInteger('paid_leave_days')->default(0);
            $table->unsignedSmallInteger('unpaid_leave_days')->default(0);

            $table->unsignedInteger('regular_minutes')->default(0);
            $table->unsignedInteger('late_minutes')->default(0);
            $table->unsignedInteger('undertime_minutes')->default(0);

            // Holidays that apply to the employee in the period, and the minutes worked on them
            $table->unsignedSmallInteger('regular_holiday_days')->default(0);
            $table->unsignedSmallInteger('special_holiday_days')->default(0);
            $table->unsignedInteger('regular_holiday_minutes')->default(0);
            $table->unsignedInteger('special_holiday_minutes')->default(0);

            // Minutes worked on a day with no schedule, and between 22:00 and 06:00
            $table->unsignedInteger('rest_day_minutes')->default(0);
            $table->unsignedInteger('night_minutes')->default(0);

            $table->unsignedInteger('overtime_minutes')->default(0); // approved overtime only

            $table->timestamp('computed_at')->nullable();
            $table->foreignId('computed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'payroll_period_id'], 'pas_employee_period_unique');
            $table->index('payroll_period_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_attendance_summaries');
    }
};