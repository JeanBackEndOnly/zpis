<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One attendance row per employee per day, enforced by the database.
     * Two scans at the same moment can no longer both insert a time-in:
     * the second one is refused by the index (the kiosk handles that case).
     */
    public function up(): void
    {
        // Existing duplicates would make the index fail. Never delete attendance automatically:
        // stop here and let HR / IT decide which row to keep.
        $duplicates = DB::table('attendance')
            ->select('employee_id', 'date', DB::raw('COUNT(*) as total'))
            ->groupBy('employee_id', 'date')
            ->havingRaw('COUNT(*) > 1')
            ->limit(10)
            ->get();

        if ($duplicates->isNotEmpty()) {
            $examples = $duplicates
                ->map(fn ($d) => "employee_id {$d->employee_id} on {$d->date} ({$d->total} rows)")
                ->implode('; ');

            throw new RuntimeException(
                'Cannot add the unique attendance index: some employees have more than one attendance row on the same date. '
                . 'Fix or merge these rows first, then run "php artisan migrate" again. Examples: ' . $examples
                . '. To list them all: SELECT employee_id, date, COUNT(*) FROM attendance GROUP BY employee_id, date HAVING COUNT(*) > 1;'
            );
        }

        Schema::table('attendance', function (Blueprint $table) {
            $table->unique(['employee_id', 'date'], 'attendance_employee_date_unique');
        });
    }

    public function down(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->dropUnique('attendance_employee_date_unique');
        });
    }
};