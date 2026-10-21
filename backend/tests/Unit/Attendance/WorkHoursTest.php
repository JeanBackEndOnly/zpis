<?php

namespace Tests\Unit\Attendance;

use App\Services\Attendance\WorkHours;
use PHPUnit\Framework\TestCase;

class WorkHoursTest extends TestCase
{
    private const DAY = '2026-10-12';

    // ---- Without lunch punches: the standard break is deducted ----

    public function test_a_normal_day_deducts_the_break(): void
    {
        $r = WorkHours::calculate(self::DAY, '08:00:00', '17:00:00', '08:00:00', '17:00:00', 60, 300);

        $this->assertSame(540, $r['raw_minutes']);
        $this->assertSame(0, $r['beyond_shift_minutes']);
        $this->assertSame(60, $r['break_minutes']);
        $this->assertSame(480, $r['regular_minutes']);
    }

    public function test_early_arrival_and_late_stay_are_not_counted_as_regular_hours(): void
    {
        $r = WorkHours::calculate(self::DAY, '07:50:00', '17:30:00', '08:00:00', '17:00:00', 60, 300);

        $this->assertSame(580, $r['raw_minutes']);
        $this->assertSame(540, $r['within_shift_minutes']);
        $this->assertSame(40, $r['beyond_shift_minutes']);
        $this->assertSame(480, $r['regular_minutes']);
    }

    public function test_a_late_arrival_only_counts_the_time_inside_the_shift(): void
    {
        // 08:02:11 to 17:00:00 is 8h 57m 49s; the seconds are dropped, so 537 minutes
        $r = WorkHours::calculate(self::DAY, '08:02:11', '17:05:00', '08:00:00', '17:00:00', 60, 300);

        $this->assertSame(537, $r['within_shift_minutes']);
        $this->assertSame(477, $r['regular_minutes']);
    }

    public function test_a_half_day_has_no_break_deducted(): void
    {
        $r = WorkHours::calculate(self::DAY, '08:00:00', '12:00:00', '08:00:00', '17:00:00', 60, 300);

        $this->assertSame(0, $r['break_minutes']);
        $this->assertSame(240, $r['regular_minutes']);
    }

    public function test_without_a_schedule_the_hours_are_not_capped_but_the_break_is_deducted(): void
    {
        $r = WorkHours::calculate(self::DAY, '08:00:00', '18:00:00', null, null, 60, 300);

        $this->assertSame(600, $r['raw_minutes']);
        $this->assertSame(0, $r['beyond_shift_minutes']);
        $this->assertSame(540, $r['regular_minutes']);
    }

    public function test_break_can_be_turned_off(): void
    {
        $r = WorkHours::calculate(self::DAY, '08:00:00', '17:00:00', '08:00:00', '17:00:00', 0, 300);

        $this->assertSame(0, $r['break_minutes']);
        $this->assertSame(540, $r['regular_minutes']);
    }

    public function test_a_time_out_before_the_time_in_gives_zero_hours(): void
    {
        $r = WorkHours::calculate(self::DAY, '17:00:00', '08:00:00', '08:00:00', '17:00:00', 60, 300);

        $this->assertSame(0, $r['raw_minutes']);
        $this->assertSame(0, $r['regular_minutes']);
    }

    public function test_no_time_out_gives_null(): void
    {
        $this->assertNull(WorkHours::calculate(self::DAY, '08:00:00', null, '08:00:00', '17:00:00', 60, 300));
        $this->assertNull(WorkHours::calculate(self::DAY, null, null));
    }

    public function test_a_shift_that_ends_after_midnight_is_not_capped(): void
    {
        $r = WorkHours::calculate(self::DAY, '22:00:00', '23:30:00', '22:00:00', '06:00:00', 60, 300);

        $this->assertSame(90, $r['raw_minutes']);
        $this->assertSame(0, $r['beyond_shift_minutes']);
        $this->assertSame(90, $r['regular_minutes']);
    }

    // ---- With the lunch punches: AM in, AM out, PM in, PM out ----

    public function test_four_punches_count_the_two_segments_and_leave_out_the_lunch(): void
    {
        // 08:00-12:00 and 13:00-17:00
        $r = WorkHours::calculate(self::DAY, '08:00:00', '17:00:00', '08:00:00', '17:00:00', 60, 300, '12:00:00', '13:00:00');

        $this->assertSame(480, $r['raw_minutes']);
        $this->assertSame(480, $r['within_shift_minutes']);
        $this->assertSame(0, $r['beyond_shift_minutes']);
        $this->assertSame(60, $r['break_minutes']);
        $this->assertSame(480, $r['regular_minutes']);
    }

    public function test_a_long_lunch_reduces_the_hours(): void
    {
        // 08:00-12:00 and 14:00-17:00
        $r = WorkHours::calculate(self::DAY, '08:00:00', '17:00:00', '08:00:00', '17:00:00', 60, 300, '12:00:00', '14:00:00');

        $this->assertSame(120, $r['break_minutes']);
        $this->assertSame(420, $r['regular_minutes']);
    }

    public function test_four_punches_are_still_capped_to_the_shift(): void
    {
        // 07:50-12:00 (250) and 13:00-17:30 (270): raw 520, inside the shift 240 + 240
        $r = WorkHours::calculate(self::DAY, '07:50:00', '17:30:00', '08:00:00', '17:00:00', 60, 300, '12:00:00', '13:00:00');

        $this->assertSame(520, $r['raw_minutes']);
        $this->assertSame(480, $r['within_shift_minutes']);
        $this->assertSame(40, $r['beyond_shift_minutes']);
        $this->assertSame(480, $r['regular_minutes']);
    }

    public function test_only_the_time_out_am_falls_back_to_the_standard_break(): void
    {
        // went to lunch but never scanned back in: one segment, standard break deducted
        $r = WorkHours::calculate(self::DAY, '08:00:00', '17:00:00', '08:00:00', '17:00:00', 60, 300, '12:00:00', null);

        $this->assertSame(540, $r['raw_minutes']);
        $this->assertSame(60, $r['break_minutes']);
        $this->assertSame(480, $r['regular_minutes']);
    }

    public function test_lunch_punches_in_the_wrong_order_fall_back_to_the_standard_break(): void
    {
        // time in (PM) earlier than time out (AM): not trusted
        $r = WorkHours::calculate(self::DAY, '08:00:00', '17:00:00', '08:00:00', '17:00:00', 60, 300, '13:00:00', '12:00:00');

        $this->assertSame(540, $r['raw_minutes']);
        $this->assertSame(480, $r['regular_minutes']);
    }
}