<?php

namespace App\Services\Payroll;

use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\LeaveDetail;
use App\Models\OvertimeDetail;
use App\Models\PayrollPeriod;
use App\Models\UnitSection;
use App\Models\User;
use App\Notifications\PayrollEvent;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * The reminders of step X2, sent through the notification bell:
 *
 *  - cut-off reminder: the last day of an Open or Computed payroll period is near (or today).
 *      Payroll is told to process attendance and run the readiness check.
 *      A Head is told how many leave and overtime requests of their team still wait for an endorsement.
 *  - table reminder: a contribution, tax or pay-rate table has nothing effective for the coming period
 *      (the check of step A3). Admin maintains the tables and Payroll needs them, so both are told.
 *
 * Running a reminder again never sends it twice: every alert carries a key and a person who already got it is skipped
 * (the table reminder is repeated after "table_resend_days" while the problem lasts).
 */
class PayrollReminderService
{
    public const STAGE_SOON  = 'soon';
    public const STAGE_TODAY = 'today';

    private const TABLE_NAMES = [
        'contribution-tables' => 'Contribution tables',
        'tax-tables'          => 'Tax table',
        'rate-tables'         => 'Pay multipliers',
    ];

    public function __construct(private readonly PayrollTableCoverage $coverage)
    {
    }

    /*
    |--------------------------------------------------------------------------
    | Pure helpers (tested without a database)
    |--------------------------------------------------------------------------
    */

    /**
     * Is a reminder due for a period that ends on $periodEnd?
     *
     * @param  string  $today  Y-m-d
     * @param  string  $periodEnd  Y-m-d
     * @return string|null "today" on the last day, "soon" within $daysBefore days before it, otherwise null
     */
    public static function cutoffStage(string $today, string $periodEnd, int $daysBefore): ?string
    {
        $days = self::daysUntil($today, $periodEnd);

        if ($days < 0) {
            return null;
        }

        if ($days === 0) {
            return self::STAGE_TODAY;
        }

        return $days <= max(0, $daysBefore) ? self::STAGE_SOON : null;
    }

    /** Whole days from $from to $to (both Y-m-d); negative when $to is earlier. */
    public static function daysUntil(string $from, string $to): int
    {
        return intdiv(strtotime($to . ' 00:00:00 UTC') - strtotime($from . ' 00:00:00 UTC'), 86400);
    }

    public static function cutoffKey(int $periodId, string $stage): string
    {
        return "cutoff:{$periodId}:{$stage}";
    }

    /** @param  array<int, array{table: string, message: string}>  $warnings */
    public static function tablesKey(string $from, string $to, array $warnings): string
    {
        $tables = array_values(array_unique(array_column($warnings, 'table')));
        sort($tables);

        return "tables:{$from}:{$to}:" . substr(md5(implode(',', $tables)), 0, 10);
    }

    /** "today", "tomorrow" or "in 2 days" */
    public static function cutoffWhen(string $stage, int $daysLeft): string
    {
        if ($stage === self::STAGE_TODAY || $daysLeft <= 0) {
            return 'today';
        }

        return $daysLeft === 1 ? 'tomorrow' : "in {$daysLeft} days";
    }

    /**
     * The sentence of a cut-off reminder.
     *
     * @param  string  $audience  payroll | head
     */
    public static function cutoffMessage(
        string $periodLabel,
        string $stage,
        int $daysLeft,
        string $audience,
        int $pendingLeave = 0,
        int $pendingOvertime = 0,
    ): string {
        $text = 'The cut-off of the ' . $periodLabel . ' payroll period is ' . self::cutoffWhen($stage, $daysLeft) . '.';

        if ($audience !== 'head') {
            return $text . ' Process attendance, clear pending leave and overtime, then run the readiness check.';
        }

        $parts = [];

        if ($pendingLeave > 0) {
            $parts[] = $pendingLeave . ' leave request' . ($pendingLeave === 1 ? '' : 's');
        }

        if ($pendingOvertime > 0) {
            $parts[] = $pendingOvertime . ' overtime request' . ($pendingOvertime === 1 ? '' : 's');
        }

        return $parts === []
            ? $text
            : $text . ' Your team still has ' . implode(' and ', $parts) . ' waiting for your endorsement.';
    }

    /** @param  array<int, array{table: string, message: string}>  $warnings */
    public static function tablesMessage(string $periodLabel, array $warnings): string
    {
        $names = [];

        foreach ($warnings as $warning) {
            $names[] = self::TABLE_NAMES[$warning['table']] ?? $warning['table'];
        }

        return 'Payroll tables are not ready for ' . $periodLabel . ': ' . implode(', ', array_values(array_unique($names)))
            . '. Load the schedules that are in force before the payroll run.';
    }

    /*
    |--------------------------------------------------------------------------
    | Cut-off reminder (Payroll and Heads)
    |--------------------------------------------------------------------------
    */

    /**
     * @return array{periods: int, notifications: int} periods that are due, and how many people were told
     */
    public function cutoffReminders(?Carbon $now = null): array
    {
        $today      = ($now ?? Carbon::now())->toDateString();
        $daysBefore = (int) config('payroll_reminders.cutoff_days_before', 2);

        $periods = PayrollPeriod::query()
            ->whereIn('status', [PayrollPeriod::STATUS_OPEN, PayrollPeriod::STATUS_COMPUTED])
            ->whereDate('period_end', '>=', $today)
            ->orderBy('period_start')
            ->get();

        $due  = 0;
        $sent = 0;

        foreach ($periods as $period) {
            $stage = self::cutoffStage($today, $period->period_end->toDateString(), $daysBefore);

            if ($stage === null) {
                continue;
            }

            $due++;

            $daysLeft = self::daysUntil($today, $period->period_end->toDateString());
            $key      = self::cutoffKey($period->id, $stage);

            $sent += $this->remindPayroll($period, $stage, $daysLeft, $key);
            $sent += $this->remindHeads($period, $stage, $daysLeft, $key);
        }

        return ['periods' => $due, 'notifications' => $sent];
    }

    private function remindPayroll(PayrollPeriod $period, string $stage, int $daysLeft, string $key): int
    {
        $users = User::query()->active()->where('user_role', User::ROLE_PAYROLL)->get();
        $users = $this->withoutKey($users, $key);

        if ($users->isEmpty()) {
            return 0;
        }

        Notification::send($users, new PayrollEvent([
            'type'              => 'cutoff_reminder',
            'title'             => 'Payroll cut-off reminder',
            'message'           => self::cutoffMessage(PayrollNotifier::label($period), $stage, $daysLeft, 'payroll'),
            'severity'          => $stage === self::STAGE_TODAY ? 'warning' : 'info',
            'alert_date'        => now()->toDateString(),
            'for_self'          => false,
            'payroll_period_id' => $period->id,
            'dedupe_key'        => $key,
        ]));

        return $users->count();
    }

    /** A Head is reminded only when their team has requests waiting for an endorsement in the period. */
    private function remindHeads(PayrollPeriod $period, string $stage, int $daysLeft, string $key): int
    {
        $departments = Department::query()->whereNotNull('head_employee_id')->get(['id', 'head_employee_id'])->groupBy('head_employee_id');
        $units       = UnitSection::query()->whereNotNull('head_employee_id')->get(['id', 'head_employee_id'])->groupBy('head_employee_id');

        $headEmployeeIds = $departments->keys()->merge($units->keys())->unique()->values()->all();

        if ($headEmployeeIds === []) {
            return 0;
        }

        $headEmployees = EmployeeInformation::query()->whereIn('id', $headEmployeeIds)->get(['id', 'user_id'])->keyBy('id');

        $users = User::query()->active()
            ->where('user_role', User::ROLE_HEAD)
            ->whereIn('id', $headEmployees->pluck('user_id')->filter()->all())
            ->get()
            ->keyBy('id');

        $already = $this->alreadySent($users->keys()->map(fn ($id) => (int) $id)->all(), $key);

        $from = $period->period_start->toDateString();
        $to   = $period->period_end->toDateString();
        $sent = 0;

        foreach ($headEmployees as $headEmployeeId => $headEmployee) {
            $user = $users->get($headEmployee->user_id);

            if ($user === null || in_array((int) $user->id, $already, true)) {
                continue;
            }

            $deptIds = $departments->get($headEmployeeId, collect())->pluck('id')->all();
            $unitIds = $units->get($headEmployeeId, collect())->pluck('id')->all();

            // The team: the people of the department or unit they head, never the Head themselves
            $team = EmployeeInformation::query()
                ->where('user_id', '!=', $user->id)
                ->where(function ($q) use ($deptIds, $unitIds) {
                    $q->whereIn('department_id', $deptIds)->orWhereIn('unit_section_id', $unitIds);
                })
                ->pluck('id')
                ->all();

            if ($team === []) {
                continue;
            }

            $leave = LeaveDetail::query()
                ->whereIn('employee_id', $team)
                ->where('leave_status', LeaveDetail::STATUS_PENDING)
                ->whereNull('endorsed_by')
                ->whereHas('leave_dates', fn ($d) => $d->whereBetween('leave_date', [$from, $to]))
                ->count();

            $overtime = OvertimeDetail::query()
                ->without('endorser')
                ->whereIn('employee_id', $team)
                ->where('overtime_status', OvertimeDetail::STATUS_PENDING)
                ->whereNull('endorsed_by')
                ->whereBetween('overtime_date', [$from, $to])
                ->count();

            if ($leave + $overtime === 0) {
                continue;
            }

            $user->notify(new PayrollEvent([
                'type'              => 'cutoff_reminder',
                'title'             => 'Payroll cut-off reminder',
                'message'           => self::cutoffMessage(PayrollNotifier::label($period), $stage, $daysLeft, 'head', $leave, $overtime),
                'severity'          => 'warning',
                'alert_date'        => now()->toDateString(),
                'for_self'          => false,
                'payroll_period_id' => $period->id,
                'dedupe_key'        => $key,
            ]));

            $sent++;
        }

        return $sent;
    }

    /*
    |--------------------------------------------------------------------------
    | Table reminder (Admin and Payroll)
    |--------------------------------------------------------------------------
    */

    /**
     * @return array{warnings: int, notifications: int}
     */
    public function tableReminders(?Carbon $now = null): array
    {
        $check = $this->coverage->check();

        if ($check['warnings'] === []) {
            return ['warnings' => 0, 'notifications' => 0];
        }

        $key   = self::tablesKey($check['from'], $check['to'], $check['warnings']);
        $since = ($now ?? Carbon::now())->copy()->subDays(max(1, (int) config('payroll_reminders.table_resend_days', 7)));

        $users = User::query()->active()->whereIn('user_role', [User::ROLE_ADMIN, User::ROLE_PAYROLL])->get();
        $users = $this->withoutKey($users, $key, $since);

        if ($users->isNotEmpty()) {
            Notification::send($users, new PayrollEvent([
                'type'       => 'table_expiry',
                'title'      => 'Payroll tables need updating',
                'message'    => self::tablesMessage((string) $check['period'], $check['warnings']),
                'severity'   => 'warning',
                'alert_date' => now()->toDateString(),
                'for_self'   => false,
                'dedupe_key' => $key,
            ]));
        }

        return ['warnings' => count($check['warnings']), 'notifications' => $users->count()];
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $users
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function withoutKey($users, string $key, ?Carbon $since = null)
    {
        if ($users->isEmpty()) {
            return $users;
        }

        $already = $this->alreadySent($users->pluck('id')->map(fn ($id) => (int) $id)->all(), $key, $since);

        return $users->reject(fn (User $u) => in_array((int) $u->id, $already, true))->values();
    }

    /**
     * The people (of $userIds) who already got an alert with this key, read or not.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, int>
     */
    private function alreadySent(array $userIds, string $key, ?Carbon $since = null): array
    {
        if ($userIds === []) {
            return [];
        }

        $query = DatabaseNotification::query()
            ->where('notifiable_type', (new User())->getMorphClass())
            ->whereIn('notifiable_id', $userIds)
            ->where('type', PayrollEvent::class)
            ->where('data', 'like', '%"dedupe_key":"' . $key . '"%');

        if ($since !== null) {
            $query->where('created_at', '>=', $since);
        }

        return $query->pluck('notifiable_id')->map(fn ($id) => (int) $id)->all();
    }
}