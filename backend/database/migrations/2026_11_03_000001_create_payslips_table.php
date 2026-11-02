<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll step P7: one payslip per payroll result.
 *
 *  data           the saved copy of everything printed on the payslip (so later changes to rates or
 *                 attendance never alter it); the PDF can always be made again from it
 *  file_path      the PDF on the private disk, never a public link
 *  released_at    empty = draft (only Payroll and Admin can see it)
 *  first_viewed_at the first time the employee opened it
 *  reissue_count  how many times the file was made again after release
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_detail_id')->unique()->constrained('payroll_details')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('employee_id')->constrained('employee_information')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods')->restrictOnDelete()->cascadeOnUpdate();
            $table->string('file_path')->nullable();
            $table->json('data');
            $table->timestamp('released_at')->nullable();
            $table->timestamp('first_viewed_at')->nullable();
            $table->unsignedSmallInteger('reissue_count')->default(0);
            $table->foreignId('generated_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'released_at']);
            $table->index('payroll_period_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
    }
};