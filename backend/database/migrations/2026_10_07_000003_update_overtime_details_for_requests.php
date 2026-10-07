<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Turns the bare overtime_details table into a request / approval workflow:
     *  - approved_by (NOT NULL, so a pending request could not be saved) is replaced by
     *    reviewed_by / reviewed_at / review_remark, the same way leave_details works
     *  - start / end time, the reason and the request date are stored
     *  - total_hours becomes a decimal (1.5 hours is possible)
     *  - a "cancelled" status is added (requests are cancelled / voided, never deleted)
     */
    public function up(): void
    {
        Schema::table('overtime_details', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
        });

        Schema::table('overtime_details', function (Blueprint $table) {
            $table->dropColumn('approved_by');
        });

        Schema::table('overtime_details', function (Blueprint $table) {
            $table->time('start_time')->nullable()->after('overtime_date');
            $table->time('end_time')->nullable()->after('start_time');
            $table->string('reason', 500)->nullable()->after('total_hours');
            $table->date('request_date')->nullable()->after('reason');

            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_remark')->nullable();

            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
        });

        Schema::table('overtime_details', function (Blueprint $table) {
            $table->decimal('total_hours', 5, 2)->change();
            $table->enum('overtime_status', ['pending', 'approved', 'disapproved', 'cancelled'])
                ->default('pending')
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('overtime_details', function (Blueprint $table) {
            $table->dropForeign(['reviewed_by']);
            $table->dropForeign(['cancelled_by']);
        });

        Schema::table('overtime_details', function (Blueprint $table) {
            $table->dropColumn([
                'start_time', 'end_time', 'reason', 'request_date',
                'reviewed_by', 'reviewed_at', 'review_remark',
                'cancelled_by', 'cancelled_at', 'cancel_reason',
            ]);
        });

        Schema::table('overtime_details', function (Blueprint $table) {
            $table->integer('total_hours')->change();
            $table->enum('overtime_status', ['pending', 'approved', 'disapproved'])->change();
            $table->foreignId('approved_by')->nullable()
                ->constrained('employee_information')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
        });
    }
};