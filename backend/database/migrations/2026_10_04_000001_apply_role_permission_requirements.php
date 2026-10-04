<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the ZPIS database in line with the Role-Permission Matrix.
 * Payroll tables are intentionally untouched (pending payroll group).
 *
 * Assumes MySQL/MariaDB (uses ALTER ... ENUM statements).
 * Run on a fresh/dev database first: php artisan migrate:fresh --seed
 */
return new class extends Migration
{
    /** Tables that get soft delete (archive instead of delete) */
    private array $softDeleteTables = [
        'users', 'employee_information', 'departments', 'unit_section', 'positions',
        'leave_details', 'overtime_details', 'attendance',
        'personnel_201_files', 'announcement',
    ];

    /** Tables whose employee_id FK must stop cascading deletes (history must survive) */
    private array $employeeFkTables = [
        'employee_schedule', 'attendance', 'leave_details', 'leave_credits',
        'employment_details', 'personnel_201_files', 'overtime_details', 'announcement',
    ];

    public function up(): void
    {
        /* ------------------------------------------------------------
         * 1. SOFT DELETE / ARCHIVE everywhere
         *    (archived accounts cannot log in: check users.deleted_at at login)
         * ---------------------------------------------------------- */
        foreach ($this->softDeleteTables as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->softDeletes();
            });
        }

        /* ------------------------------------------------------------
         * 2. STOP CASCADE DELETES (records must be archived, never wiped)
         * ---------------------------------------------------------- */
        Schema::table('employee_information', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
        Schema::table('unit_section', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->foreign('department_id')->references('id')->on('departments')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
        Schema::table('positions', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->foreign('department_id')->references('id')->on('departments')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
        foreach ($this->employeeFkTables as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropForeign(['employee_id']);
                $table->foreign('employee_id')->references('id')->on('employee_information')
                    ->restrictOnDelete()->cascadeOnUpdate();
            });
        }

        /* ------------------------------------------------------------
         * 3. ORGANIZATION level + HEAD ASSIGNMENT (head is an assignment, not a role-only)
         * ---------------------------------------------------------- */
        Schema::table('departments', function (Blueprint $table) {
            $table->string('organization')->nullable()->after('department_code'); // ZPC / Hospital / School
            $table->foreignId('head_employee_id')->nullable()->after('organization')
                ->constrained('employee_information')->nullOnDelete()->cascadeOnUpdate();
        });
        Schema::table('unit_section', function (Blueprint $table) {
            $table->foreignId('head_employee_id')->nullable()->after('unit_section_code')
                ->constrained('employee_information')->nullOnDelete()->cascadeOnUpdate();
        });

        /* ------------------------------------------------------------
         * 4. SCHEDULING: head submits -> HR approves/rejects
         * ---------------------------------------------------------- */
        Schema::create('schedule_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('unit_section_id')->nullable()->constrained('unit_section')->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->enum('status', ['draft', 'submitted', 'approved', 'rejected'])->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();   // the head
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete(); // HR (never same as created_by)
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_remark')->nullable();
            $table->timestamps();
            $table->index(['department_id', 'unit_section_id', 'period_start'], 'sched_batch_dept_unit_period_idx');
        });

        Schema::table('employee_schedule', function (Blueprint $table) {
            $table->foreignId('schedule_batch_id')->nullable()->after('schedule_id')
                ->constrained('schedule_batches')->restrictOnDelete();
            $table->date('schedule_date')->nullable()->after('effective_date');          // per-day shifts
            $table->foreignId('unit_section_id')->nullable()->after('schedule_date')     // reliever / cross-unit
                ->constrained('unit_section')->nullOnDelete();
        });

        /* ------------------------------------------------------------
         * 5. LEAVE: review info, cancel/void flow (no delete)
         * ---------------------------------------------------------- */
        DB::statement("ALTER TABLE leave_details MODIFY leave_status
            ENUM('pending','approve','disapproved','cancellation_requested','cancelled')
            NOT NULL DEFAULT 'pending'");
        Schema::table('leave_details', function (Blueprint $table) {
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete(); // must differ from owner
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_remark')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
        });

        /* ------------------------------------------------------------
         * 6. OVERTIME: approved_by must be NULLABLE (pending has no approver), + cancel flow
         * ---------------------------------------------------------- */
        Schema::table('overtime_details', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
        });
        Schema::table('overtime_details', function (Blueprint $table) {
            $table->unsignedBigInteger('approved_by')->nullable()->change();
            $table->decimal('total_hours', 5, 2)->change();
            $table->string('reason')->nullable()->after('overtime_date');
            $table->timestamp('approved_at')->nullable();
            $table->string('review_remark')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
        });
        Schema::table('overtime_details', function (Blueprint $table) {
            $table->foreign('approved_by')->references('id')->on('employee_information')
                ->nullOnDelete()->cascadeOnUpdate();
        });
        DB::statement("ALTER TABLE overtime_details MODIFY overtime_status
            ENUM('pending','approved','disapproved','cancellation_requested','cancelled')
            NOT NULL DEFAULT 'pending'");

        /* ------------------------------------------------------------
         * 7. ATTENDANCE: HR edit tracking (remark required) + auto late/undertime
         * ---------------------------------------------------------- */
        Schema::table('attendance', function (Blueprint $table) {
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('undertime_minutes')->default(0);
            $table->boolean('is_edited')->default(false);
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('edited_at')->nullable();
            $table->string('edit_remark')->nullable(); // biometric bug / personal reason
        });

        /* ------------------------------------------------------------
         * 8. 201 DOCUMENTS: upload tracking, protected docs, removal reason, versioning
         * ---------------------------------------------------------- */
        Schema::table('personnel_201_files', function (Blueprint $table) {
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_protected')->default(false);   // contract, TOR, NBI, medical -> admin only to remove
            $table->foreignId('replaced_by_id')->nullable()->constrained('personnel_201_files')->nullOnDelete(); // version history
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('delete_reason')->nullable();
        });

        /* ------------------------------------------------------------
         * 9. AUDIT LOG (admin: view all, HR: view all except admin actions)
         * ---------------------------------------------------------- */
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // who
            $table->string('user_role', 20)->nullable();   // role at time of action (HR filters out 'admin')
            $table->string('action', 50);                  // created, updated, archived, approved, voided, override...
            $table->string('module', 50);                  // accounts, leave, overtime, attendance, 201_files, schedule...
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason')->nullable();          // remark / override reason
            $table->boolean('is_override')->default(false);// admin override flag
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['auditable_type', 'auditable_id']);
            $table->index(['module', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::table('employee_schedule', function (Blueprint $table) {
            $table->dropConstrainedForeignId('schedule_batch_id');
            $table->dropConstrainedForeignId('unit_section_id');
            $table->dropColumn('schedule_date');
        });
        Schema::dropIfExists('schedule_batches');
        // Other column/enum/FK changes: use migrate:fresh in development.
    }
};
