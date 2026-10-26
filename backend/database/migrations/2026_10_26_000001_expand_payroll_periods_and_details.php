<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll step F2: payroll tables.
 *
 *  - payroll_periods : controlled status, period type, who / when for each step, reopen reason, totals.
 *  - payroll_details : status, held flag, rate snapshot, pay and deduction columns, employer shares,
 *                      carried-over deduction, computed by / at. One row per employee per period.
 *  - payroll_details and deductions: cascade delete -> restrict (payroll history must never be wiped).
 *
 * Assumes MySQL/MariaDB (uses ALTER ... ENUM like the other migrations).
 * The status lists are written out here on purpose, so this migration never changes
 * when the model constants change later.
 */
return new class extends Migration
{
    private array $periodStatuses = [
        'Draft', 'Open', 'Computed', 'Under Review', 'Approved', 'Released', 'Closed',
    ];

    private array $detailStatuses = [
        'Draft', 'Computed', 'Approved', 'Released',
    ];

    public function up(): void
    {
        /* ------------------------------------------------------------
         * 1. payroll_periods
         * ---------------------------------------------------------- */

        // Old rows may hold any text: anything that is not a valid status becomes Draft
        DB::table('payroll_periods')
            ->whereNotIn('status', $this->periodStatuses)
            ->update(['status' => 'Draft']);

        $list = "'" . implode("','", $this->periodStatuses) . "'";
        DB::statement("ALTER TABLE payroll_periods MODIFY status ENUM({$list}) NOT NULL DEFAULT 'Draft'");

        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->string('period_type', 20)->default('semi_monthly')->after('pay_date');

            // Who prepared and submitted
            $table->foreignId('created_by')->nullable()->after('status')
                ->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('submitted_by')->nullable()->after('created_by')
                ->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamp('submitted_at')->nullable()->after('submitted_by');

            // Approval
            $table->foreignId('approved_by')->nullable()->after('submitted_at')
                ->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->text('approval_remark')->nullable()->after('approved_at');
            $table->text('rejection_remark')->nullable()->after('approval_remark');

            // Release
            $table->foreignId('released_by')->nullable()->after('rejection_remark')
                ->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamp('released_at')->nullable()->after('released_by');

            // Close and reopen
            $table->timestamp('closed_at')->nullable()->after('released_at');
            $table->foreignId('reopened_by')->nullable()->after('closed_at')
                ->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamp('reopened_at')->nullable()->after('reopened_by');
            $table->text('reopen_reason')->nullable()->after('reopened_at');

            // Totals (filled when the run is computed)
            $table->unsignedInteger('total_employees')->default(0)->after('reopen_reason');
            $table->decimal('total_gross', 14, 2)->default(0)->after('total_employees');
            $table->decimal('total_deductions', 14, 2)->default(0)->after('total_gross');
            $table->decimal('total_net', 14, 2)->default(0)->after('total_deductions');
            $table->decimal('total_employer_share', 14, 2)->default(0)->after('total_net');

            $table->index('status');
            $table->index(['period_start', 'period_end']);
        });

        /* ------------------------------------------------------------
         * 2. payroll_details
         * ---------------------------------------------------------- */

        // Cascade delete -> restrict
        Schema::table('payroll_details', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->dropForeign(['payroll_period_id']);

            $table->foreign('employee_id')->references('id')->on('employee_information')
                ->restrictOnDelete()->cascadeOnUpdate();
            $table->foreign('payroll_period_id')->references('id')->on('payroll_periods')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        // The old money columns had no default: a row can now exist before it is computed
        Schema::table('payroll_details', function (Blueprint $table) {
            $table->decimal('gross_pay', 12, 2)->default(0)->change();
            $table->decimal('sss', 12, 2)->default(0)->change();
            $table->decimal('philhealth', 12, 2)->default(0)->change();
            $table->decimal('pagibig', 12, 2)->default(0)->change();
            $table->decimal('tax_deduction', 12, 2)->default(0)->change();
            $table->decimal('net_pay', 12, 2)->default(0)->change();
        });

        Schema::table('payroll_details', function (Blueprint $table) {
            $table->enum('status', $this->detailStatuses)->default('Draft')->after('payroll_period_id');
            $table->boolean('held')->default(false)->after('status');
            $table->string('hold_reason', 255)->nullable()->after('held');

            // Snapshot of the rates and rules used, so later changes never alter this result
            $table->json('snapshot')->nullable()->after('hold_reason');

            $table->string('salary_type', 20)->nullable()->after('snapshot');
            $table->decimal('basic_pay', 12, 2)->default(0)->after('salary_type');
            $table->decimal('overtime_pay', 12, 2)->default(0)->after('basic_pay');
            $table->decimal('total_earnings', 12, 2)->default(0)->after('overtime_pay');
            $table->decimal('total_deductions', 12, 2)->default(0)->after('total_earnings');

            // Employer shares (not deducted from the employee)
            $table->decimal('employer_sss', 12, 2)->default(0)->after('total_deductions');
            $table->decimal('employer_philhealth', 12, 2)->default(0)->after('employer_sss');
            $table->decimal('employer_pagibig', 12, 2)->default(0)->after('employer_philhealth');

            // Deduction that could not be taken this period (net pay never below zero)
            $table->decimal('carried_over_deduction', 12, 2)->default(0)->after('employer_pagibig');

            $table->foreignId('computed_by')->nullable()->after('carried_over_deduction')
                ->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamp('computed_at')->nullable()->after('computed_by');

            // One payroll_details row per employee per period
            $table->unique(['employee_id', 'payroll_period_id'], 'payroll_details_employee_period_unique');
        });

        /* ------------------------------------------------------------
         * 3. deductions: cascade delete -> restrict
         * ---------------------------------------------------------- */
        Schema::table('deductions', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->foreign('employee_id')->references('id')->on('employee_information')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        // deductions: back to cascade
        Schema::table('deductions', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->foreign('employee_id')->references('id')->on('employee_information')
                ->cascadeOnDelete()->cascadeOnUpdate();
        });

        // payroll_details: remove the new columns
        Schema::table('payroll_details', function (Blueprint $table) {
            $table->dropUnique('payroll_details_employee_period_unique');
            $table->dropForeign(['computed_by']);
            $table->dropColumn([
                'status', 'held', 'hold_reason', 'snapshot', 'salary_type',
                'basic_pay', 'overtime_pay', 'total_earnings', 'total_deductions',
                'employer_sss', 'employer_philhealth', 'employer_pagibig',
                'carried_over_deduction', 'computed_by', 'computed_at',
            ]);
        });

        // payroll_details: money columns without defaults again
        Schema::table('payroll_details', function (Blueprint $table) {
            $table->decimal('gross_pay', 12, 2)->change();
            $table->decimal('sss', 12, 2)->change();
            $table->decimal('philhealth', 12, 2)->change();
            $table->decimal('pagibig', 12, 2)->change();
            $table->decimal('tax_deduction', 12, 2)->change();
            $table->decimal('net_pay', 12, 2)->change();
        });

        // payroll_details: back to cascade
        Schema::table('payroll_details', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->dropForeign(['payroll_period_id']);

            $table->foreign('employee_id')->references('id')->on('employee_information')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreign('payroll_period_id')->references('id')->on('payroll_periods')
                ->cascadeOnDelete()->cascadeOnUpdate();
        });

        // payroll_periods: remove the new columns
        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['period_start', 'period_end']);

            $table->dropForeign(['created_by']);
            $table->dropForeign(['submitted_by']);
            $table->dropForeign(['approved_by']);
            $table->dropForeign(['released_by']);
            $table->dropForeign(['reopened_by']);

            $table->dropColumn([
                'period_type',
                'created_by', 'submitted_by', 'submitted_at',
                'approved_by', 'approved_at', 'approval_remark', 'rejection_remark',
                'released_by', 'released_at',
                'closed_at', 'reopened_by', 'reopened_at', 'reopen_reason',
                'total_employees', 'total_gross', 'total_deductions', 'total_net', 'total_employer_share',
            ]);
        });

        DB::statement('ALTER TABLE payroll_periods MODIFY status VARCHAR(255) NOT NULL');
    }
};