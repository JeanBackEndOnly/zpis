<?php

namespace App\Services\Payroll;

use App\Models\Attendance;
use App\Models\EmployeeInformation;
use App\Models\EmployeeSchedule;
use App\Models\Holiday;
use App\Models\LeaveDate;
use App\Models\LeaveDetail;
use App\Models\OvertimeDetail;
use App\Models\PayrollAttendanceSummary;
use App\Models\PayrollPeriod;
use App\Models\ScheduleBatch;
use App\Services\Attendance\DtrCalculator;
use App\Support\Payroll\PayrollAudit;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Attendance, leave and overtime processing (step P3).
 *
 * Turns the time logs of a payroll period into the numbers the computation needs, one summary row per
 * employee (payroll_attendance_summaries). It uses the same DtrCalculator as the DTR screen, so both show the
 * same hours.
 *
 * Rules for one scheduled day (a day with a schedule row):
 *  - the employee has a log (and it is not marked "absent")  -> present
 *  - no log, on approved leave                                -> paid leave (approving a leave already took the credits)
 *  - no log, no leave, not a paying holiday, before today     -> absent
 *  A day with no schedule row is a rest day: nothing is owed, hours worked are counted as rest-day minutes.
 *
 * Where the worked minutes go (the buckets are not exclusive on purpose, the computation (P5) combines them):
 *  - regular_minutes          worked on a scheduled day that is not a paying holiday
 *  - regular / special holiday minutes   worked on a holiday (regular, or special non-working and local)
 *  - rest_day_minutes         worked on a day with no schedule (a holiday that is also a rest day is in both)
 *  - night_minutes            worked between 22:00 and 06:00, on any day
 *  - overtime_minutes         approved overtime only
 * A "special working day" is an ordinary day, so it is not a holiday here.
 */
class AttendanceProcessor
{
    public const NIGHT_START = '22:00';
    public const NIGHT_END   = '06:00';

    public function __construct(
        private readonly DtrCalculator $dtr,
        private readonly HolidayCalendar $holidays,
        private readonly PayProfileService $profiles,
    ) {
    }

    /**
     * The employees paid in this period: they have an account, were hired by the period end and were not
     * separated before it started.
     *
     * @return Collection<int, EmployeeInformation>
     */
    public function employees(PayrollPeriod $period): Collection
    {
        $start = $period->period_start->toDateString();
        $end   = $period->period_end->toDateString();

        return EmployeeInformation::query()
            ->whereHas('user')
            ->with(['user:id,first_name,middle_name,last_name,suffix', 'employmentDetails', 'payProfile'])
            ->get()
            ->filter(function (EmployeeInformation $e) use ($start, $end) {
                $hired     = substr((string) $e->date_hired, 0, 10);
                $separated = $e->payProfile?->separation_date?->toDateString();

                return ($hired === '' || $hired <= $end) && ($separated === null || $separated >= $start);
            })
            ->values();
    }

    /**
     * Work out the attendance numbers of one employee for a date range. Nothing is saved.
     *
     * @return array<string, int>
     */
    public function summarize(
        int $employeeId,
        ?int $departmentId,
        Carbon $from,
        Carbon $to,
        ?Carbon $today = null,
        ?int $overtimeMinutes = null,
    ): array {
        $today    = ($today ?? Carbon::today())->toDateString();
        $dtr      = $this->dtr->calculate($employeeId, $from, $to);
        $holidays = $this->holidays->between($from, $to, $departmentId);

        $sum = array_fill_keys(PayrollAttendanceSummary::NUMBERS, 0);

        foreach ($dtr['rows'] as $row) {
            $date    = $row['date'];
            $holiday = $holidays[$date] ?? null;
            $payingHoliday = $holiday !== null && $holiday->type !== Holiday::TYPE_SPECIAL_WORKING;
            $regularHoliday = $payingHoliday && $holiday->type === Holiday::TYPE_REGULAR;
            $hasLog   = $row['time_in'] !== null;
            $absentLog = $hasLog && $row['status'] === 'absent';
            $worked   = (int) ($row['regular_minutes'] ?? 0);

            if ($row['scheduled']) {
                $sum['scheduled_days']++;
            }

            if ($payingHoliday) {
                $sum[$regularHoliday ? 'regular_holiday_days' : 'special_holiday_days']++;
            }

            if ($hasLog && ! $absentLog) {
                $sum['present_days']++;
            } elseif ($row['scheduled'] && ! $payingHoliday) {
                if ($absentLog || (! $hasLog && ! $row['on_leave'] && $date < $today)) {
                    $sum['absent_days']++;
                }
            }

            if (! $hasLog && $row['on_leave'] && $row['scheduled']) {
                $sum['paid_leave_days']++;
            }

            if ($hasLog && ! $absentLog) {
                $sum['late_minutes'] += (int) $row['late_minutes'];
                $sum['undertime_minutes'] += (int) $row['undertime_minutes'];

                if ($payingHoliday) {
                    $sum[$regularHoliday ? 'regular_holiday_minutes' : 'special_holiday_minutes'] += $worked;
                } elseif ($row['scheduled']) {
                    $sum['regular_minutes'] += $worked;
                }

                if (! $row['scheduled']) {
                    $sum['rest_day_minutes'] += $worked;
                }

                $sum['night_minutes'] += self::nightMinutes(
                    $date,
                    $row['time_in'],
                    $row['time_out'],
                    $row['time_out_am'],
                    $row['time_in_pm'],
                    $row['shift_from'],
                    $row['shift_to'],
                );
            }

            $sum['overtime_minutes'] += (int) $row['overtime_minutes'];
        }

        // Payroll passes the overtime this period pays (see payOvertime), which can include late requests
        if ($overtimeMinutes !== null) {
            $sum['overtime_minutes'] = $overtimeMinutes;
        }

        return $sum;
    }

    /**
     * Work out and save the summary of every employee of an Open or Computed period. Can be run again.
     *
     * @return array{processed: int}
     *
     * @throws DomainException when the period is no longer open for work
     */
    public function process(Request $request, PayrollPeriod $period): array
    {
        if (! $period->isComputable()) {
            throw new DomainException('Attendance can only be processed while the period is Open or Computed.');
        }

        $employees = $this->employees($period);
        $from      = $period->period_start->copy()->startOfDay();
        $to        = $period->period_end->copy()->startOfDay();

        return DB::transaction(function () use ($request, $period, $employees, $from, $to) {
            foreach ($employees as $employee) {
                PayrollAttendanceSummary::updateOrCreate(
                    ['employee_id' => $employee->id, 'payroll_period_id' => $period->id],
                    $this->summarize(
                        $employee->id,
                        $employee->department_id,
                        $from,
                        $to,
                        null,
                        $this->payOvertime($employee->id, $period),
                    ) + [
                        'computed_at' => now(),
                        'computed_by' => $request->user()?->id,
                    ]
                );
            }

            PayrollAudit::record(
                $request,
                PayrollAudit::ATTENDANCE_PROCESSED,
                $period,
                null,
                ['employees' => $employees->count()]
            );

            return ['processed' => $employees->count()];
        });
    }

    /**
     * Can payroll start? Lists, per employee, what is still unresolved in the period.
     * "blocking" problems must be fixed first; "warning" ones are only worth a look.
     *
     * @return array{ready: bool, employees_checked: int, blocking: int, warnings: int, employees: array<int, array<string, mixed>>}
     */
    public function readiness(PayrollPeriod $period, ?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today())->toDateString();
        $from  = $period->period_start->toDateString();
        $to    = $period->period_end->toDateString();

        $employees = $this->employees($period);
        $ids       = $employees->pluck('id')->all();

        $scheduled = $this->scheduledIn($ids, $from, $to);

        $pendingLeave = LeaveDate::query()
            ->whereBetween('leave_date', [$from, $to])
            ->whereHas('leave_detail', fn ($q) => $q
                ->whereIn('employee_id', $ids)
                ->whereIn('leave_status', [LeaveDetail::STATUS_PENDING, LeaveDetail::STATUS_CANCELLATION_REQUESTED]))
            ->with('leave_detail:id,employee_id')
            ->get()
            ->groupBy(fn (LeaveDate $d) => $d->leave_detail->employee_id)
            ->map(fn (Collection $dates) => $dates->pluck('leave_id')->unique()->count());

        $pendingOvertime = OvertimeDetail::query()
            ->without('endorser')
            ->whereIn('employee_id', $ids)
            ->where('overtime_status', OvertimeDetail::STATUS_PENDING)
            ->whereBetween('overtime_date', [$from, $to])
            ->get(['employee_id'])
            ->countBy('employee_id');

        $unfinished = Attendance::query()
            ->whereIn('employee_id', $ids)
            ->whereBetween('date', [$from, $to])
            ->where('date', '<', $today)
            ->whereNotNull('time_in')
            ->whereNull('time_out')
            ->get(['employee_id'])
            ->countBy('employee_id');

        $edited = Attendance::query()
            ->whereIn('employee_id', $ids)
            ->whereBetween('date', [$from, $to])
            ->where('is_edited', true)
            ->get(['employee_id'])
            ->countBy('employee_id');

        $blocking = 0;
        $warnings = 0;
        $result   = [];

        foreach ($employees as $employee) {
            $issues = [];

            foreach ($this->profiles->completeness(
                $employee,
                $this->profiles->profileOrDefault($employee),
                isset($scheduled[$employee->id]),
                $to,
            ) as $issue) {
                $issues[] = $issue + ['severity' => 'blocking'];
            }

            if ($n = $pendingLeave->get($employee->id)) {
                $issues[] = ['code' => 'pending_leave', 'severity' => 'blocking',
                    'message' => $n . ' leave request' . ($n > 1 ? 's' : '') . ' in this period still waiting for a decision.'];
            }

            if ($n = $pendingOvertime->get($employee->id)) {
                $issues[] = ['code' => 'pending_overtime', 'severity' => 'blocking',
                    'message' => $n . ' overtime request' . ($n > 1 ? 's' : '') . ' in this period still waiting for a decision.'];
            }

            if ($n = $unfinished->get($employee->id)) {
                $issues[] = ['code' => 'missing_time_out', 'severity' => 'blocking',
                    'message' => $n . ' day' . ($n > 1 ? 's' : '') . ' with a time in but no time out. HR has to fix the log.'];
            }

            if ($n = $edited->get($employee->id)) {
                $issues[] = ['code' => 'edited_logs', 'severity' => 'warning',
                    'message' => $n . ' log' . ($n > 1 ? 's were' : ' was') . ' edited by HR. Check the remark before payroll.'];
            }

            if ($issues === []) {
                continue;
            }

            foreach ($issues as $issue) {
                $issue['severity'] === 'blocking' ? $blocking++ : $warnings++;
            }

            $result[] = [
                'employee_id'   => $employee->id,
                'employment_id' => $employee->employment_id,
                'full_name'     => $this->fullName($employee),
                'issues'        => $issues,
            ];
        }

        return [
            'ready'             => $blocking === 0,
            'employees_checked' => $employees->count(),
            'blocking'          => $blocking,
            'warnings'          => $warnings,
            'employees'         => $result,
        ];
    }

        /**
     * The approved overtime this period pays, in minutes, and the requests are marked with this period.
     * It pays: requests already marked with this period, requests dated inside it that no period has paid, and
     * requests that were approved too late for their own period (dated before this period, in an approved
     * period, never paid). So late overtime moves to the next period that is processed.
     */
    private function payOvertime(int $employeeId, PayrollPeriod $period): int
    {
        $start = $period->period_start->toDateString();
        $end   = $period->period_end->toDateString();
        $lock  = app(AttendanceLock::class);

        $requests = OvertimeDetail::query()
            ->without('endorser')
            ->where('employee_id', $employeeId)
            ->where('overtime_status', OvertimeDetail::STATUS_APPROVED)
            ->where(function ($q) use ($period, $start, $end) {
                $q->where('payroll_period_id', $period->id)
                    ->orWhere(function ($w) use ($start, $end) {
                        $w->whereNull('payroll_period_id')->whereBetween('overtime_date', [$start, $end]);
                    })
                    ->orWhere(function ($w) use ($start) {
                        $w->whereNull('payroll_period_id')->whereDate('overtime_date', '<', $start);
                    });
            })
            ->get()
            ->filter(fn (OvertimeDetail $o) => $o->payroll_period_id !== null
                || $o->overtime_date->toDateString() >= $start
                || $lock->isLocked($o->overtime_date->toDateString()));

        foreach ($requests->whereNull('payroll_period_id') as $overtime) {
            $overtime->forceFill(['payroll_period_id' => $period->id])->save();
        }

        return (int) round($requests->sum('total_hours') * 60);
    }

    /** Is this date inside an approved, released or closed period? HR cannot edit attendance on such a date. */
    public function isDateLocked(string $date): bool
    {
        return app(AttendanceLock::class)->isLocked($date);
    }

    /**
     * Minutes worked between 22:00 and 06:00. The break between the lunch punches is not counted.
     * A night shift (the schedule ends at or before it starts) ends the next calendar day, the same way
     * WorkHours reads it. No framework code, so it is easy to unit test.
     */
    public static function nightMinutes(
        string $date,
        ?string $timeIn,
        ?string $timeOut,
        ?string $timeOutAm = null,
        ?string $timeInPm = null,
        ?string $shiftFrom = null,
        ?string $shiftTo = null,
    ): int {
        if (! $timeIn || ! $timeOut) {
            return 0;
        }

        $in  = Carbon::parse($date . ' ' . $timeIn);
        $out = Carbon::parse($date . ' ' . $timeOut);

        $overnight = $shiftFrom && $shiftTo
            && Carbon::parse($date . ' ' . $shiftTo)->lessThanOrEqualTo(Carbon::parse($date . ' ' . $shiftFrom));

        if ($overnight && $out->lessThanOrEqualTo($in)) {
            $out->addDay();
        }

        if ($out->lessThanOrEqualTo($in)) {
            return 0;
        }

        $segments = [[$in, $out]];

        if ($timeOutAm && $timeInPm) {
            $am = Carbon::parse($date . ' ' . $timeOutAm);
            $pm = Carbon::parse($date . ' ' . $timeInPm);

            if ($overnight) {
                if ($am->lessThanOrEqualTo($in)) {
                    $am->addDay();
                }
                if ($pm->lessThan($am)) {
                    $pm->addDay();
                }
            }

            if ($am->greaterThan($in) && $pm->greaterThanOrEqualTo($am) && $out->greaterThan($pm)) {
                $segments = [[$in, $am], [$pm, $out]];
            }
        }

        $day = Carbon::parse($date)->startOfDay();

        // The night windows around this date: 22:00 the day before to 06:00, and 22:00 to 06:00 the next day
        $windows = [];
        foreach ([-1, 0] as $offset) {
            $windows[] = [
                $day->copy()->addDays($offset)->setTimeFromTimeString(self::NIGHT_START),
                $day->copy()->addDays($offset + 1)->setTimeFromTimeString(self::NIGHT_END),
            ];
        }

        $minutes = 0;

        foreach ($segments as [$from, $to]) {
            foreach ($windows as [$nightFrom, $nightTo]) {
                $start = $from->greaterThan($nightFrom) ? $from : $nightFrom;
                $end   = $to->lessThan($nightTo) ? $to : $nightTo;

                if ($end->greaterThan($start)) {
                    $minutes += intdiv($end->getTimestamp() - $start->getTimestamp(), 60);
                }
            }
        }

        return $minutes;
    }

    /**
     * The ids (out of $ids) that have an official schedule row inside the period.
     *
     * @param  array<int, int>  $ids
     * @return array<int, int> employee_id => employee_id
     */
    private function scheduledIn(array $ids, string $from, string $to): array
    {
        if ($ids === []) {
            return [];
        }

        return EmployeeSchedule::query()
            ->whereIn('employee_schedule.employee_id', $ids)
            ->where(function ($q) {
                $q->whereNull('employee_schedule.schedule_batch_id')
                    ->orWhereHas('schedule_batch', fn ($b) => $b->where('status', ScheduleBatch::STATUS_APPROVED));
            })
            ->whereRaw('COALESCE(employee_schedule.schedule_date, employee_schedule.effective_date) between ? and ?', [$from, $to])
            ->distinct()
            ->pluck('employee_schedule.employee_id', 'employee_schedule.employee_id')
            ->all();
    }

    private function fullName(EmployeeInformation $employee): string
    {
        $user = $employee->user;

        return $user
            ? implode(' ', array_filter([$user->first_name, $user->middle_name, $user->last_name, $user->suffix]))
            : 'Unknown employee';
    }
}