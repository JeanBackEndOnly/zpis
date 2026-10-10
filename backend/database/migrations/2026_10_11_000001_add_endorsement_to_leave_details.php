<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional Head endorsement of a leave request (Role-Permission Matrix: Head > Leave Management >
 * "optional Endorse (own unit)").
 *
 * Endorsing does NOT change leave_status. HR still approves / disapproves. The endorsement is only
 * a recommendation from the department / unit head that HR can see while reviewing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_details', function (Blueprint $table) {
            $table->foreignId('endorsed_by')->nullable()->after('review_remark')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('endorsed_at')->nullable()->after('endorsed_by');
            $table->string('endorse_remark')->nullable()->after('endorsed_at');
        });
    }

    public function down(): void
    {
        Schema::table('leave_details', function (Blueprint $table) {
            $table->dropForeign(['endorsed_by']);
            $table->dropColumn(['endorsed_by', 'endorsed_at', 'endorse_remark']);
        });
    }
};