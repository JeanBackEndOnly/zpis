<?php

namespace Tests\Unit\Attendance;

use App\Services\Attendance\InconsistencyRules;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class InconsistencyRulesTest extends TestCase
{
    private const DAY = '2026-10-12';

    private const LIMITS = ['missed_in_after' => 60, 'missed_out_after' => 60, 'early_threshold' => 1];

    /**
     * @param  array{missed_in_after:int, missed_out_after:int, early_threshold:int}  $limits
     * @return array{type:string, minutes:int}|null
     */
    private function check(
        string $now,
        ?string $in,
        ?string $out,
        ?string $status = null,
        string $from = '08:00:00',
        string $to = '17:00:00',
        array $limits = self::LIMITS,
    ): ?array {
        return InconsistencyRules::evaluate(self::DAY, $from, $to, $in, $out, $status, Carbon::parse($now), $limits);
    }

    // ---- Missed time-in ----

    public function test_no_time_in_is_not_reported_before_the_grace_time(): void
    {
        $this->assertNull($this->check(self::DAY . ' 08:59:00', null, null));
    }

    public function test_no_time_in_is_reported_one_hour_after_the_shift_starts(): void
    {
        $result = $this->check(self::DAY . ' 09:00:00', null, null);

        $this->assertSame(InconsistencyRules::MISSED_TIME_IN, $result['type']);
        $this->assertSame(60, $result['minutes']);
    }

    // ---- Missed time-out ----

    public function test_a_missing_time_out_is_not_reported_before_the_grace_time(): void
    {
        $this->assertNull($this->check(self::DAY . ' 17:59:00', '08:00:00', null));
    }

    public function test_a_missing_time_out_is_reported_one_hour_after_the_shift_ends(): void
    {
        $result = $this->check(self::DAY . ' 18:00:00', '08:00:00', null);

        $this->assertSame(InconsistencyRules::MISSED_TIME_OUT, $result['type']);
        $this->assertSame(60, $result['minutes']);
    }

    public function test_an_employee_still_on_shift_is_not_reported(): void
    {
        $this->assertNull($this->check(self::DAY . ' 12:00:00', '08:00:00', null));
    }

    // ---- Early logout ----

    public function test_leaving_45_minutes_early_is_reported(): void
    {
        $result = $this->check(self::DAY . ' 18:00:00', '08:00:00', '16:15:00');

        $this->assertSame(InconsistencyRules::EARLY_LOGOUT, $result['type']);
        $this->assertSame(45, $result['minutes']);
    }

    public function test_leaving_on_time_or_late_is_not_reported(): void
    {
        $this->assertNull($this->check(self::DAY . ' 18:00:00', '08:00:00', '17:00:00'));
        $this->assertNull($this->check(self::DAY . ' 18:00:00', '08:00:00', '17:30:00'));
    }

    public function test_less_than_a_minute_early_is_not_reported(): void
    {
        $this->assertNull($this->check(self::DAY . ' 18:00:00', '08:00:00', '16:59:30'));
    }

    public function test_the_early_logout_threshold_is_respected(): void
    {
        $limits = ['missed_in_after' => 60, 'missed_out_after' => 60, 'early_threshold' => 15];

        $this->assertNull($this->check(self::DAY . ' 18:00:00', '08:00:00', '16:50:00', null, '08:00:00', '17:00:00', $limits));

        $result = $this->check(self::DAY . ' 18:00:00', '08:00:00', '16:40:00', null, '08:00:00', '17:00:00', $limits);
        $this->assertSame(InconsistencyRules::EARLY_LOGOUT, $result['type']);
        $this->assertSame(20, $result['minutes']);
    }

    // ---- Already handled by HR ----

    public function test_rows_marked_leave_or_absent_are_never_reported(): void
    {
        $this->assertNull($this->check(self::DAY . ' 20:00:00', null, null, 'leave'));
        $this->assertNull($this->check(self::DAY . ' 20:00:00', '08:00:00', null, 'absent'));
    }

    // ---- Overnight shifts ----

    public function test_an_overnight_shift_only_reports_a_missed_time_in(): void
    {
        $this->assertNull($this->check(self::DAY . ' 22:59:00', null, null, null, '22:00:00', '06:00:00'));

        $missed = $this->check(self::DAY . ' 23:00:00', null, null, null, '22:00:00', '06:00:00');
        $this->assertSame(InconsistencyRules::MISSED_TIME_IN, $missed['type']);

        // Timed in, no time-out yet: the shift runs into the next day, so nothing is reported
        $this->assertNull($this->check('2026-10-13 12:00:00', '22:00:00', null, null, '22:00:00', '06:00:00'));
        $this->assertNull($this->check(self::DAY . ' 23:30:00', '22:00:00', '23:00:00', null, '22:00:00', '06:00:00'));
    }
}