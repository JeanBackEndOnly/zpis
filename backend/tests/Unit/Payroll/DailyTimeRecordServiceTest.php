<?php

namespace Tests\Unit\Payroll;

use App\Models\Attendance;
use App\Models\EmployeeInformation;
use App\Models\EmployeeSchedule;
use App\Models\Holiday;
use App\Models\LeaveCredit;
use App\Models\LeaveDate;
use App\Models\LeaveDetail;
use App\Models\OvertimeDetail;
use App\Models\ScheduleTemplate;
use App\Models\User;
use App\Services\Attendance\DailyTimeRecordService;
use App\Services\Payroll\HolidayCalendar;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * DailyTimeRecordService unit tests (step P3).
 * Tested purely in memory with no database dependencies.
 */
class DailyTimeRecordServiceTest extends TestCase
{
    private DailyTimeRecordService $dtr;

    protected function setUp(): void
    {
        parent::setUp();

        $calendar = new class extends HolidayCalendar {
            public array $mockHolidays = [];

            public function on(\Carbon\CarbonInterface|string $date, ?int $departmentId = null): ?Holiday
            {
                $d = is_string($date) ? $date : $date->toDateString();

                return $this->mockHolidays[$d] ?? null;
            }

            public function between(\Carbon\CarbonInterface|string $from, \Carbon\CarbonInterface|string $to, ?int $departmentId = null): array
            {
                return $this->mockHolidays;
            }
        };

        $this->dtr = new DailyTimeRecordService($calendar);
    }

    public function test_day_type_classification(): void
    {
        $regHoliday = (new Holiday())->forceFill(['type' => Holiday::TYPE_REGULAR, 'name' => 'Independence Day']);
        $specHoliday = (new Holiday())->forceFill(['type' => Holiday::TYPE_SPECIAL_NON_WORKING, 'name' => 'Ninoy Aquino Day']);
        $workHoliday = (new Holiday())->forceFill(['type' => Holiday::TYPE_SPECIAL_WORKING, 'name' => 'EDSA Revolution']);

        // Scheduled vs Unscheduled (Rest Day)
        $this->assertSame(DailyTimeRecordService::DAY_TYPE_ORDINARY, $this->dtr->classifyDayType(true, null));
        $this->assertSame(DailyTimeRecordService::DAY_TYPE_REST_DAY, $this->dtr->classifyDayType(false, null));

        // Regular Holiday
        $this->assertSame(DailyTimeRecordService::DAY_TYPE_REGULAR_HOLIDAY, $this->dtr->classifyDayType(true, $regHoliday));
        $this->assertSame(DailyTimeRecordService::DAY_TYPE_REGULAR_HOLIDAY_REST_DAY, $this->dtr->classifyDayType(false, $regHoliday));

        // Special Non-Working Holiday
        $this->assertSame(DailyTimeRecordService::DAY_TYPE_SPECIAL_HOLIDAY, $this->dtr->classifyDayType(true, $specHoliday));
        $this->assertSame(DailyTimeRecordService::DAY_TYPE_SPECIAL_HOLIDAY_REST_DAY, $this->dtr->classifyDayType(false, $specHoliday));

        // Special Working Holiday
        $this->assertSame(DailyTimeRecordService::DAY_TYPE_SPECIAL_WORKING, $this->dtr->classifyDayType(true, $workHoliday));
    }

    public function test_absence_rule_when_scheduled_without_punches_and_no_leave(): void
    {
        $emp = (new EmployeeInformation())->forceFill(['id' => 10, 'department_id' => 1]);
        $template = (new ScheduleTemplate())->forceFill(['schedule_from' => '08:00:00', 'schedule_to' => '17:00:00']);
        $sched = (new EmployeeSchedule())->forceFill([
            'employee_id'       => 10,
            'schedule_date'     => '2026-11-02',
            'schedule_template' => $template,
        ]);

        $res = $this->dtr->forEmployee($emp, '2026-11-02', '2026-11-02', [
            'logs'         => collect(),
            'shifts'       => collect(['2026-11-02' => $sched]),
            'leaveDays'    => collect(),
            'overtimes'    => collect(),
            'leaveCredits' => collect(),
            'holidays'     => [],
        ]);

        $this->assertSame(1, $res['totals']['scheduled_days']);
        $this->assertSame(0, $res['totals']['days_present']);
        $this->assertSame(1, $res['totals']['absent_days']);
        $this->assertSame('absent', $res['rows'][0]['status']);
        $this->assertTrue($res['rows'][0]['is_absent']);
    }

    public function test_paid_and_unpaid_leave_rules(): void
    {
        $leaveWithCredits = (new LeaveDetail())->forceFill([
            'id'            => 1,
            'leave_type'    => LeaveDetail::TYPE_VACATION,
            'pay_treatment' => null,
        ]);

        $leaveWithoutCredits = (new LeaveDetail())->forceFill([
            'id'            => 2,
            'leave_type'    => LeaveDetail::TYPE_SICK,
            'pay_treatment' => null,
        ]);

        $forcedUnpaid = (new LeaveDetail())->forceFill([
            'id'            => 3,
            'leave_type'    => LeaveDetail::TYPE_VACATION,
            'pay_treatment' => LeaveDetail::PAY_TREATMENT_UNPAID,
        ]);

        $credits = collect([
            'vacation' => (new LeaveCredit())->forceFill(['leave_type' => 'vacation', 'remaining' => 5.0]),
            'sick'     => (new LeaveCredit())->forceFill(['leave_type' => 'sick', 'remaining' => 0.0]),
        ]);

        $this->assertTrue($this->dtr->determineLeaveIsPaid($leaveWithCredits, $credits));
        $this->assertFalse($this->dtr->determineLeaveIsPaid($leaveWithoutCredits, $credits));
        $this->assertFalse($this->dtr->determineLeaveIsPaid($forcedUnpaid, $credits));
    }

    public function test_night_differential_calculation(): void
    {
        // 1. Shift from 20:00 to 04:00 (next day). Night window is 22:00 to 06:00.
        // Between 22:00 and 04:00 is 6 hours = 360 minutes of night work.
        $in  = Carbon::parse('2026-11-02 20:00:00');
        $out = Carbon::parse('2026-11-03 04:00:00');

        $nightMinutes = DailyTimeRecordService::calculateNightMinutesBetween($in, $out);
        $this->assertSame(360, $nightMinutes);

        // 2. Daytime shift from 08:00 to 17:00 has 0 night minutes
        $dayIn  = Carbon::parse('2026-11-02 08:00:00');
        $dayOut = Carbon::parse('2026-11-02 17:00:00');
        $this->assertSame(0, DailyTimeRecordService::calculateNightMinutesBetween($dayIn, $dayOut));

        // 3. Shift from 05:00 to 14:00: 05:00 to 06:00 is 1 hour = 60 minutes
        $earlyIn  = Carbon::parse('2026-11-02 05:00:00');
        $earlyOut = Carbon::parse('2026-11-02 14:00:00');
        $this->assertSame(60, DailyTimeRecordService::calculateNightMinutesBetween($earlyIn, $earlyOut));
    }
}