<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'overtime_details';

    /**
     * Turns the overtime_details table into a request / approval workflow.
     *
     * Safe to run again after a failed run (MySQL does not roll back ALTER TABLE), and safe on a
     * database where 2026_10_04_000001 already added reason, review_remark and the cancel columns:
     * every column is only added when it is missing.
     *
     *  - approved_by / approved_at are replaced by reviewed_by / reviewed_at / review_remark
     *  - start / end time, the reason and the request date are stored
     *  - total_hours is a decimal (1.5 hours is possible)
     *  - statuses are pending, approved, disapproved, cancelled (requests are cancelled, never deleted)
     */
    public function up(): void
    {
        // 1. approved_by (FK to employee_information) is replaced by reviewed_by (FK to users)
        if (Schema::hasColumn(self::TABLE, 'approved_by')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropForeign(['approved_by']);
            });
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropColumn('approved_by');
            });
        }

        if (Schema::hasColumn(self::TABLE, 'approved_at')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropColumn('approved_at');
            });
        }

        // 2. New columns, each one only when it is missing
        $this->addColumn('start_time', fn (Blueprint $t) => $t->time('start_time')->nullable()->after('overtime_date'));
        $this->addColumn('end_time', fn (Blueprint $t) => $t->time('end_time')->nullable()->after('start_time'));
        $this->addColumn('request_date', fn (Blueprint $t) => $t->date('request_date')->nullable());
        $this->addColumn('reviewed_by', fn (Blueprint $t) => $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete());
        $this->addColumn('reviewed_at', fn (Blueprint $t) => $t->timestamp('reviewed_at')->nullable());
        $this->addColumn('review_remark', fn (Blueprint $t) => $t->string('review_remark')->nullable());
        $this->addColumn('cancelled_by', fn (Blueprint $t) => $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete());
        $this->addColumn('cancelled_at', fn (Blueprint $t) => $t->timestamp('cancelled_at')->nullable());
        $this->addColumn('cancel_reason', fn (Blueprint $t) => $t->string('cancel_reason')->nullable());

        // reason already exists from the role-permission migration (varchar 255): widen it to 500
        if (Schema::hasColumn(self::TABLE, 'reason')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->string('reason', 500)->nullable()->change();
            });
        } else {
            $this->addColumn('reason', fn (Blueprint $t) => $t->string('reason', 500)->nullable()->after('total_hours'));
        }

        // 3. "cancellation_requested" is no longer used: treat those rows as cancelled
        DB::table(self::TABLE)
            ->where('overtime_status', 'cancellation_requested')
            ->update(['overtime_status' => 'cancelled']);

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->decimal('total_hours', 5, 2)->change();
            $table->enum('overtime_status', ['pending', 'approved', 'disapproved', 'cancelled'])
                ->default('pending')
                ->change();
        });
    }

    public function down(): void
    {
        foreach (['reviewed_by', 'cancelled_by'] as $column) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, function (Blueprint $table) use ($column) {
                    $table->dropForeign([$column]);
                });
            }
        }

        $drop = array_values(array_filter([
            'start_time', 'end_time', 'request_date',
            'reviewed_by', 'reviewed_at', 'review_remark',
            'cancelled_by', 'cancelled_at', 'cancel_reason',
        ], fn ($column) => Schema::hasColumn(self::TABLE, $column)));

        if ($drop) {
            Schema::table(self::TABLE, function (Blueprint $table) use ($drop) {
                $table->dropColumn($drop);
            });
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->enum('overtime_status', ['pending', 'approved', 'disapproved', 'cancellation_requested', 'cancelled'])
                ->default('pending')
                ->change();
        });

        if (! Schema::hasColumn(self::TABLE, 'approved_by')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->foreignId('approved_by')->nullable()
                    ->constrained('employee_information')
                    ->nullOnDelete()
                    ->cascadeOnUpdate();
            });
        }
    }

    /** Adds a column only when the table does not have it yet (keeps the migration re-runnable). */
    private function addColumn(string $name, callable $definition): void
    {
        if (Schema::hasColumn(self::TABLE, $name)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) use ($definition) {
            $definition($table);
        });
    }
};