<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll step P4: adjustments, the deduction ledger, and the missing columns of deductions.
 *
 *  payroll_adjustments  one-time earnings and corrections (positive) or deductions, one period each.
 *                       A reversal is a new row with the opposite sign and reverses_id pointing at the original.
 *  deduction_payments   the ledger: what was taken from a deduction in a period, and the balance after.
 *  deductions           type, start period, total, installments, status, reference, who created it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employee_information')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods')->restrictOnDelete()->cascadeOnUpdate();
            $table->enum('kind', ['earning', 'deduction']);
            $table->foreignId('earning_type_id')->nullable()->constrained('earning_types')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('deduction_type_id')->nullable()->constrained('deduction_types')->restrictOnDelete()->cascadeOnUpdate();
            $table->decimal('amount', 12, 2);
            $table->text('reason');
            $table->enum('status', ['active', 'cancelled', 'reversed'])->default('active');
            $table->unsignedBigInteger('reverses_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamps();

            $table->foreign('reverses_id')->references('id')->on('payroll_adjustments')->restrictOnDelete();
            $table->index(['payroll_period_id', 'employee_id']);
            $table->index('status');
        });

        Schema::table('deductions', function (Blueprint $table) {
            $table->foreignId('deduction_type_id')->nullable()->after('employee_id')
                ->constrained('deduction_types')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('start_period_id')->nullable()->after('deduction_type_id')
                ->constrained('payroll_periods')->restrictOnDelete()->cascadeOnUpdate();
            $table->decimal('total_amount', 12, 2)->nullable()->after('start_period_id');
            $table->unsignedSmallInteger('installments')->nullable()->after('total_amount');
            $table->enum('status', ['active', 'paused', 'completed', 'cancelled'])->default('active')->after('remaining_balance');
            $table->string('reference_no', 60)->nullable()->after('status');
            $table->foreignId('created_by')->nullable()->after('reference_no')
                ->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamp('cancelled_at')->nullable()->after('created_by');
            $table->text('cancel_reason')->nullable()->after('cancelled_at');
            $table->index('status');
        });

        Schema::create('deduction_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deduction_id')->constrained('deductions')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods')->restrictOnDelete()->cascadeOnUpdate();
            $table->decimal('amount', 12, 2);
            $table->decimal('balance_after', 12, 2)->default(0);
            $table->boolean('reversed')->default(false);
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();

            $table->index(['deduction_id', 'payroll_period_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deduction_payments');

        Schema::table('deductions', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('deduction_type_id');
            $table->dropConstrainedForeignId('start_period_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['total_amount', 'installments', 'status', 'reference_no', 'cancelled_at', 'cancel_reason']);
        });

        Schema::dropIfExists('payroll_adjustments');
    }
};