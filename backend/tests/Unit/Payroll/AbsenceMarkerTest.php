<?php

namespace Tests\Unit\Payroll;

use App\Models\PayrollAttendanceSummary;
use App\Services\Payroll\AbsenceMarker;
use Tests\TestCase;

/** Payroll step X2: what the daily absence marker keeps up to date. No database. */
class AbsenceMarkerTest extends TestCase
{
    public function test_every_summary_number_is_tracked_except_overtime(): void
    {
        $tracked = AbsenceMarker::trackedKeys();

        $this->assertNotContains('overtime_minutes', $tracked);
        $this->assertContains('absent_days', $tracked);
        $this->assertContains('present_days', $tracked);
        $this->assertCount(count(PayrollAttendanceSummary::NUMBERS) - 1, $tracked);
    }

    public function test_nothing_changed_means_no_changes(): void
    {
        $same = array_fill_keys(PayrollAttendanceSummary::NUMBERS, 3);

        $this->assertSame([], AbsenceMarker::changes($same, $same));
    }

    public function test_a_new_absence_is_found(): void
    {
        $old = ['absent_days' => 0, 'present_days' => 4];
        $new = ['absent_days' => 1, 'present_days' => 4];

        $this->assertSame(['absent_days' => [0, 1]], AbsenceMarker::changes($old, $new));
    }

    public function test_overtime_is_never_part_of_a_change(): void
    {
        $this->assertSame([], AbsenceMarker::changes(['overtime_minutes' => 0], ['overtime_minutes' => 120]));
    }

    public function test_a_missing_number_counts_as_zero(): void
    {
        $this->assertSame([], AbsenceMarker::changes([], ['absent_days' => 0]));
        $this->assertSame(['late_minutes' => [0, 15]], AbsenceMarker::changes([], ['late_minutes' => 15]));
    }
}