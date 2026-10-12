<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\EmployeeSchedule;
use App\Models\LeaveDetail;
use App\Models\ScheduleBatch;
use App\Models\UnitSection;
use App\Models\User;
use App\Notifications\AttendanceInconsistency;
use Carbon\Carbon;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Finds attendance inconsistencies (missed time-in, missed time-out, early logout)
 * and notifies the right people:
 *
 *  - the employee themselves (every role)
 *  - the head of their department / unit section
 *  - every HR user (except for HR and Admin accounts: HR does not oversee those)
 *  - every Admin
 *
 * Running it again never sends the same alert twice to the same person.
 */
class AttendanceInconsistencyDetector
{
    /**
     * @return array{incidents:int, notifications:int}
     */
    public function run(?Carbon $now = null, ?int $lookbackDays = null): array
    {
        $now = $now ? $now->copy() : now();
        $lookback = max(0, $lookbackDays ?? (int) config('attendance_alerts.lookback_days', 2));
        $from = $now->copy()->subDays($lookback)->toDateString();
        $to = $now->toDateString();

        $limits = [
            'missed_in_after'  => (int) config('attendance_alerts.missed_time_in_after_minutes', 60),
            'missed_out_after' => (int) config('attendance_alerts.missed_time_out_after_minutes', 60),
            'early_threshold'  => (int) config('attendance_alerts.early_logout_threshold_minutes', 1),
        ];

        $schedules = $this->officialSchedules($from, $to);

        if ($schedules->isEmpty()) {
            return ['incidents' => 0, 'notifications' => 0];
        }

        $employeeIds = $schedules
            ->map(fn (array $entry) => $entry['schedule']->employee_id)
            ->unique()
            ->values()
            ->all();

        $attendance = $this->attendanceRows($employeeIds, $from, $to);
        $onLeave = $this->leaveDays($employeeIds, $from, $to);

        // 1) Find the incidents
        $incidents = [];

        foreach ($schedules as $entry) {
            /** @var EmployeeSchedule $schedule */
            $schedule = $entry['schedule'];
            $day = $entry['day'];

            $employee = $schedule->employee_information;
            $subject = $employee?->user;
            $template = $schedule->schedule_template;

            if ($employee === null || $subject === null || $template === null || ! $subject->isActive()) {
                continue;
            }

            if (isset($onLeave[$employee->id . '|' . $day])) {
                continue;
            }

            $row = $attendance[$employee->id . '|' . $day] ?? null;

            $result = InconsistencyRules::evaluate(
                $day,
                (string) $template->schedule_from,
                (string) $template->schedule_to,
                $row?->time_in,
                $row?->time_out,
                $row?->attendance_status,
                $now,
                $limits,
            );

            if ($result === null) {
                continue;
            }

            $incidents[] = [
                'subject'  => $subject,
                'employee' => $employee,
                'day'      => $day,
                'type'     => $result['type'],
                'minutes'  => $result['minutes'],
                'from'     => (string) $template->schedule_from,
                'to'       => (string) $template->schedule_to,
                'time_in'  => $row?->time_in,
                'time_out' => $row?->time_out,
            ];
        }

        if ($incidents === []) {
            return ['incidents' => 0, 'notifications' => 0];
        }

        // 2) Work out who must be told about each incident
        $staff = User::query()
            ->active()
            ->whereIn('user_role', [User::ROLE_ADMIN, User::ROLE_HR])
            ->get(['id', 'user_role']);

        $deptHeadEmployee = Department::query()->whereNotNull('head_employee_id')->pluck('head_employee_id', 'id');
        $unitHeadEmployee = UnitSection::query()->whereNotNull('head_employee_id')->pluck('head_employee_id', 'id');

        $headEmployeeIds = collect([...$deptHeadEmployee->values()->all(), ...$unitHeadEmployee->values()->all()])
            ->unique()
            ->values()
            ->all();

        $headUserIds = $headEmployeeIds === []
            ? collect()
            : EmployeeInformation::query()->whereIn('id', $headEmployeeIds)->pluck('user_id', 'id');

        $allRecipientIds = [];

        foreach ($incidents as $index => $incident) {
            /** @var User $subject */
            $subject = $incident['subject'];
            /** @var EmployeeInformation $employee */
            $employee = $incident['employee'];

            $ids = [$subject->id];

            foreach ([
                [$employee->department_id, $deptHeadEmployee],
                [$employee->unit_section_id, $unitHeadEmployee],
            ] as [$groupId, $heads]) {
                if ($groupId && isset($heads[$groupId])) {
                    $headUserId = $headUserIds[$heads[$groupId]] ?? null;

                    if ($headUserId) {
                        $ids[] = (int) $headUserId;
                    }
                }
            }

            $subjectIsStaff = in_array($subject->user_role, [User::ROLE_HR, User::ROLE_ADMIN], true);

            foreach ($staff as $person) {
                if ($person->user_role === User::ROLE_ADMIN) {
                    $ids[] = $person->id;
                } elseif ($person->user_role === User::ROLE_HR && ! $subjectIsStaff) {
                    $ids[] = $person->id;
                }
            }

            $incidents[$index]['recipient_ids'] = array_values(array_unique($ids));
            $allRecipientIds = array_merge($allRecipientIds, $incidents[$index]['recipient_ids']);
        }

        $recipients = User::query()
            ->active()
            ->whereIn('id', array_values(array_unique($allRecipientIds)))
            ->get()
            ->keyBy('id');

        // 3) Alerts that were already sent (so nothing is sent twice)
        $already = $this->alreadySent($now, $lookback);

        // 4) Send
        $sent = 0;

        foreach ($incidents as $incident) {
            $dedupeKey = $incident['type'] . ':' . $incident['employee']->id . ':' . $incident['day'];

            foreach ($incident['recipient_ids'] as $recipientId) {
                $recipient = $recipients[$recipientId] ?? null;

                if ($recipient === null) {
                    continue;
                }

                $mark = $recipientId . '|' . $dedupeKey;

                if (isset($already[$mark])) {
                    continue;
                }

                try {
                    $recipient->notify(new AttendanceInconsistency(
                        $this->payload($incident, $recipient, $dedupeKey, $now)
                    ));

                    $already[$mark] = true;
                    $sent++;
                } catch (Throwable $e) {
                    Log::error('Attendance alert could not be saved: ' . $e->getMessage(), ['exception' => $e]);
                }
            }
        }

        return ['incidents' => count($incidents), 'notifications' => $sent];
    }

    /**
     * Official schedules whose day is in the range: rows assigned directly, or rows that belong
     * to an Approved schedule request. One shift per employee per day (the newest row wins).
     * A schedule applies to one day only: its schedule_date, else its effective_date.
     *
     * @return Collection<string, array{day:string, schedule:EmployeeSchedule}>
     */
    private function officialSchedules(string $from, string $to): Collection
    {
        $rows = EmployeeSchedule::query()
            ->with(['schedule_template', 'employee_information.user'])
            ->where(function ($q) {
                $q->whereNull('schedule_batch_id')
                    ->orWhereHas('schedule_batch', fn ($b) => $b->where('status', ScheduleBatch::STATUS_APPROVED));
            })
            ->whereRaw('COALESCE(employee_schedule.schedule_date, employee_schedule.effective_date) between ? and ?', [$from, $to])
            ->orderBy('employee_schedule.id')
            ->get();

        $byDay = [];

        foreach ($rows as $row) {
            $day = ($row->schedule_date ?? $row->effective_date)?->format('Y-m-d');

            if ($day === null) {
                continue;
            }

            $byDay[$row->employee_id . '|' . $day] = ['day' => $day, 'schedule' => $row];
        }

        return collect($byDay);
    }

    /**
     * @param  array<int, int>  $employeeIds
     * @return array<string, Attendance>
     */
    private function attendanceRows(array $employeeIds, string $from, string $to): array
    {
        $rows = Attendance::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('date', [$from, $to])
            ->orderBy('id')
            ->get();

        $byDay = [];

        foreach ($rows as $row) {
            $byDay[$row->employee_id . '|' . substr((string) $row->date, 0, 10)] = $row;
        }

        return $byDay;
    }

    /**
     * Days covered by an approved leave (or one waiting to be cancelled).
     *
     * @param  array<int, int>  $employeeIds
     * @return array<string, true>
     */
    private function leaveDays(array $employeeIds, string $from, string $to): array
    {
        $rows = DB::table('leave_dates')
            ->join('leave_details', 'leave_details.id', '=', 'leave_dates.leave_id')
            ->whereNull('leave_details.deleted_at')
            ->whereIn('leave_details.leave_status', [
                LeaveDetail::STATUS_APPROVED,
                LeaveDetail::STATUS_CANCELLATION_REQUESTED,
            ])
            ->whereIn('leave_details.employee_id', $employeeIds)
            ->whereBetween('leave_dates.leave_date', [$from, $to])
            ->get(['leave_details.employee_id', 'leave_dates.leave_date']);

        $days = [];

        foreach ($rows as $row) {
            $days[$row->employee_id . '|' . substr((string) $row->leave_date, 0, 10)] = true;
        }

        return $days;
    }

    /**
     * @return array<string, true>  "recipientId|dedupeKey" => true
     */
    private function alreadySent(Carbon $now, int $lookback): array
    {
        $sent = [];

        $rows = DatabaseNotification::query()
            ->where('type', AttendanceInconsistency::class)
            ->where('notifiable_type', (new User())->getMorphClass())
            ->where('created_at', '>=', $now->copy()->subDays($lookback + 2)->startOfDay())
            ->get(['notifiable_id', 'data']);

        foreach ($rows as $row) {
            $key = (array) $row->data;

            if (! empty($key['dedupe_key'])) {
                $sent[$row->notifiable_id . '|' . $key['dedupe_key']] = true;
            }
        }

        return $sent;
    }

    /**
     * @param  array<string, mixed>  $incident
     * @return array<string, mixed>
     */
    private function payload(array $incident, User $recipient, string $dedupeKey, Carbon $now): array
    {
        /** @var User $subject */
        $subject = $incident['subject'];
        $forSelf = $recipient->id === $subject->id;
        $name = $subject->full_name;

        $when = $now->toDateString() === $incident['day']
            ? 'today'
            : 'on ' . Carbon::parse($incident['day'])->format('D, M j');

        $time = fn (?string $value) => $value === null ? null : Carbon::parse($value)->format('g:i A');
        $shift = $time($incident['from']) . ' - ' . $time($incident['to']);
        $minutes = (int) $incident['minutes'];
        $minutesLabel = $minutes . ' minute' . ($minutes === 1 ? '' : 's');

        switch ($incident['type']) {
            case InconsistencyRules::MISSED_TIME_IN:
                $title = $forSelf ? 'Missed time-in' : 'Missed time-in: ' . $name;
                $message = $forSelf
                    ? "You have no time-in {$when} for your {$shift} shift."
                    : "{$name} has no time-in {$when} for the {$shift} shift.";
                $severity = 'warning';
                break;

            case InconsistencyRules::MISSED_TIME_OUT:
                $title = $forSelf ? 'Missed time-out' : 'Missed time-out: ' . $name;
                $message = $forSelf
                    ? "You timed in at {$time($incident['time_in'])} {$when} but have no time-out. Your shift ended at {$time($incident['to'])}."
                    : "{$name} timed in at {$time($incident['time_in'])} {$when} but has no time-out. The shift ended at {$time($incident['to'])}.";
                $severity = 'warning';
                break;

            default: // early logout
                $title = $forSelf ? 'Early logout' : 'Early logout: ' . $name;
                $message = $forSelf
                    ? "You timed out at {$time($incident['time_out'])} {$when}, {$minutesLabel} before your shift ended at {$time($incident['to'])}."
                    : "{$name} timed out at {$time($incident['time_out'])} {$when}, {$minutesLabel} before the shift ended at {$time($incident['to'])}.";
                $severity = 'info';
                break;
        }

        return [
            'type'           => $incident['type'],
            'title'          => $title,
            'message'        => $message,
            'severity'       => $severity,
            'employee_id'    => $incident['employee']->id,
            'employee_name'  => $name,
            'alert_date'     => $incident['day'],
            'for_self'       => $forSelf,
            'scheduled_from' => $incident['from'],
            'scheduled_to'   => $incident['to'],
            'time_in'        => $incident['time_in'],
            'time_out'       => $incident['time_out'],
            'minutes'        => $minutes,
            'dedupe_key'     => $dedupeKey,
        ];
    }
}