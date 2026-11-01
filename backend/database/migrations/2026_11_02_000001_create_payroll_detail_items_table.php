<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll step P5: one row per figure on a payslip (each earning, overtime, deduction,
 * contribution, tax and adjustment). The totals on payroll_details are the sum of these lines.
 *
 *  direction: earning  = adds to gross pay
 *             deduction = taken from the employee
 *             employer  = employer share, shown for the reports, never taken from the employee
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_detail_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_detail_id')->constrained('payroll_details')
                ->restrictOnDelete()->cascadeOnUpdate();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->enum('line_type', ['earning', 'overtime', 'deduction', 'contribution', 'tax', 'adjustment']);
            $table->enum('direction', ['earning', 'deduction', 'employer']);
            $table->string('code', 60);
            $table->string('description', 150);
            $table->decimal('quantity', 12, 4)->nullable();
            $table->decimal('rate', 12, 4)->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->boolean('taxable')->default(false);
            $table->unsignedBigInteger('deduction_id')->nullable();
            $table->unsignedBigInteger('adjustment_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['payroll_detail_id', 'sort']);
            $table->index('deduction_id');
            $table->index('adjustment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_detail_items');
    }
};