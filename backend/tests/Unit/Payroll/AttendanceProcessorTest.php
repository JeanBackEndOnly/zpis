<?php

namespace Tests\Unit\Payroll;

use App\Models\Holiday;
use App\Services\Attendance\DtrCalculator;
use App\Services\Payroll\AttendanceProcessor;
use App\Services\Payroll\HolidayCalendar;
use App\Services\Payroll\PayProfileService;
use App\Services\Payroll\PayrollSettings;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Tests\TestCase;

/** Attendance processing (step P3): the day rules and the night-hours rule, with no database. */
class AttendanceProcessorTest extends TestCase
{
    /** A day of the Daily Time Record, as DtrCalculator returns it. */
    private function day(string $date, array $over = []): array
    {
        return $over + [
            'date' => $date, 'time_in' => null, 'time_out_am' => null, 'time_in_pm' => null, 'time_out' => null,
            'status' => null, 'late_minutes' => 0, 'undertime_minutes' => 0, 'regular_minutes' => null,
            'overtime_minutes' => 0, 'scheduled' => true, 'shift_from' => '08:00:00', 'shift_to' => '17:00:00',
            'on_leave' => false,
        ];
    }

    private function worked(string $date, int $minutes = 480, array $over = []): array
    {
        return $this->day($date, $over + [
            'time_in' => '08:00:00', 'time_out' => '17:00:00', 'status' => 'present', 'regular_minutes' => $minutes,
        ]);
    }

    /** @param array<int, array<string, mixed>> $rows  @param array<string, string> $holidays date => type */
    private function summarize(array $rows, array $holidays = []): array
    {
        $dtr = new class($rows) extends DtrCalculator {
            public function __construct(private array $rows) {}

            public function calculate(int $employeeId, Carbon $from, Carbon $to): array
            {
                return ['rows' => $this->rows, 'totals' => []];
            }
        };

        $calendar = new class($holidays) extends HolidayCalendar {
            public function __construct(private array $holidays) {}

            public function between(CarbonInterface|string $from, CarbonInterface|string $to, ?int $departmentId = null): array
            {
                return array_map(fn ($type) => (new Holiday())->forceFill(['type' => $type]), $this->holidays);
            }
        };

        $settings = new class extends PayrollSettings {
            public function allOn(CarbonInterface|string|null $date = null): array
            {
                return [];
            }
        };

        $processor = new AttendanceProcessor($dtr, $calendar, new PayProfileService($settings));

        return $processor->summarize(1, null, Carbon::parse('2026-11-02'), Carbon::parse('2026-11-04'), Carbon::parse('2026-11-10'));
    }

    public function test_present_absent_and_paid_leave_days(): void
    {
        $sum = $this->summarize([
            $this->worked('2026-11-02', 470, ['late_minutes' => 10, 'undertime_minutes' => 0]),
            $this->day('2026-11-03'),                         // scheduled, no log, no leave -> absent
            $this->day('2026-11-04', ['on_leave' => true]),   // scheduled, approved leave -> paid leave
        ]);

        $this->assertSame(3, $sum['scheduled_days']);
        $this->assertSame(1, $sum['present_days']);
        $this->assertSame(1, $sum['absent_days']);
        $this->assertSame(1, $sum['paid_leave_days']);
        $this->assertSame(0, $sum['unpaid_leave_days']);
        $this->assertSame(470, $sum['regular_minutes']);
        $this->assertSame(10, $sum['late_minutes']);
    }

    public function test_today_and_future_days_are_not_absences_yet(): void
    {
        $sum = (function () {
            $dtr = new class extends DtrCalculator {
                public function calculate(int $employeeId, Carbon $from, Carbon $to): array
                {
                    return ['rows' => [['date' => '2026-11-10'] + [
                        'time_in' => null, 'time_out_am' => null, 'time_in_pm' => null, 'time_out' => null, 'status' => null,
                        'late_minutes' => 0, 'undertime_minutes' => 0, 'regular_minutes' => null, 'overtime_minutes' => 0,
                        'scheduled' => true, 'shift_from' => null, 'shift_to' => null, 'on_leave' => false,
                    ]], 'totals' => []];
                }
            };

            $calendar = new class extends HolidayCalendar {
                public function between(CarbonInterface|string $from, CarbonInterface|string $to, ?int $departmentId = null): array
                {
                    return [];
                }
            };

            $settings = new class extends PayrollSettings {};

            return (new AttendanceProcessor($dtr, $calendar, new PayProfileService($settings)))
                ->summarize(1, null, Carbon::parse('2026-11-10'), Carbon::parse('2026-11-10'), Carbon::parse('2026-11-10'));
        })();

        $this->assertSame(1, $sum['scheduled_days']);
        $this->assertSame(0, $sum['absent_days']);
    }

    public function test_a_holiday_is_not_an_absence_and_its_work_goes_to_the_holiday_minutes(): void
    {
        $sum = $this->summarize(
            [
                $this->day('2026-11-02'),                  // regular holiday, not worked -> not absent
                $this->worked('2026-11-03', 480),          // special non-working day, worked
                $this->worked('2026-11-04', 480),          // special WORKING day = ordinary day
            ],
            [
                '2026-11-02' => Holiday::TYPE_REGULAR,
                '2026-11-03' => Holiday::TYPE_SPECIAL_NON_WORKING,
                '2026-11-04' => Holiday::TYPE_SPECIAL_WORKING,
            ]
        );

        $this->assertSame(0, $sum['absent_days']);
        $this->assertSame(1, $sum['regular_holiday_days']);
        $this->assertSame(1, $sum['special_holiday_days']);
        $this->assertSame(0, $sum['regular_holiday_minutes']);
        $this->assertSame(480, $sum['special_holiday_minutes']);
        $this->assertSame(480, $sum['regular_minutes']); // only the special working day
    }

    public function test_work_on_a_day_with_no_schedule_is_rest_day_work_and_is_not_an_absence(): void
    {
        $sum = $this->summarize([
            $this->worked('2026-11-02', 300, ['scheduled' => false]),
            $this->day('2026-11-03', ['scheduled' => false]),
        ]);

        $this->assertSame(0, $sum['scheduled_days']);
        $this->assertSame(0, $sum['absent_days']);
        $this->assertSame(1, $sum['present_days']);
        $this->assertSame(300, $sum['rest_day_minutes']);
        $this->assertSame(0, $sum['regular_minutes']);
    }

    public function test_a_log_marked_absent_is_an_absence_and_overtime_is_summed(): void
    {
        $sum = $this->summarize([
            $this->day('2026-11-02', ['time_in' => '08:00:00', 'status' => 'absent']),
            $this->worked('2026-11-03', 480, ['overtime_minutes' => 90]),
        ]);

        $this->assertSame(1, $sum['absent_days']);
        $this->assertSame(1, $sum['present_days']);
        $this->assertSame(90, $sum['overtime_minutes']);
    }

    public function test_a_day_shift_has_no_night_minutes(): void
    {
        $this->assertSame(0, AttendanceProcessor::nightMinutes('2026-11-02', '08:00:00', '17:00:00', null, null, '08:00:00', '17:00:00'));
    }

    public function test_work_after_ten_in_the_evening_counts(): void
    {
        // 14:00 to 23:30 -> 22:00 to 23:30 is night work
        $this->assertSame(90, AttendanceProcessor::nightMinutes('2026-11-02', '14:00:00', '23:30:00', null, null, '14:00:00', '23:30:00'));
    }

    public function test_early_morning_work_counts(): void
    {
        // 04:00 to 12:00 -> 04:00 to 06:00 is night work
        $this->assertSame(120, AttendanceProcessor::nightMinutes('2026-11-02', '04:00:00', '12:00:00'));
    }

    public function test_a_night_shift_crossing_midnight(): void
    {
        // 19:00 to 07:00 the next day -> 22:00 to 06:00 = 8 hours
        $this->assertSame(
            480,
            AttendanceProcessor::nightMinutes('2026-11-02', '19:00:00', '07:00:00', null, null, '19:00:00', '07:00:00')
        );
    }

    public function test_the_break_is_not_counted_as_night_work(): void
    {
        // 19:00 to 07:00, break 01:00 to 02:00 -> 8 hours minus the 1 hour break = 7 hours
        $this->assertSame(
            420,
            AttendanceProcessor::nightMinutes('2026-11-02', '19:00:00', '07:00:00', '01:00:00', '02:00:00', '19:00:00', '07:00:00')
        );
    }

    public function test_no_time_out_means_no_night_minutes(): void
    {
        $this->assertSame(0, AttendanceProcessor::nightMinutes('2026-11-02', '22:00:00', null));
    }
}