<?php

namespace App\Services\Payroll;

use App\Models\EmployeeInformation;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Notifications\PayrollEvent;
use App\Support\Payroll\Money;
use App\Support\Payroll\PersonName;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Payroll alerts for the notification bell (steps A4 and X1).
 *
 *   readiness issues found        -> Payroll staff          (X1)
 *   submitted for approval        -> Admin                  (X1)
 *   approved or rejected          -> the people who prepared the run (A4)
 *   period released               -> the people who prepared the run (A4)
 *   payslip available             -> every employee that got a payslip (A4)
 *
 * Every alert is stored through the existing "notifications" table, so it shows up in the bell of
 * every role without any new table.
 */
class PayrollNotifier
{
    /** Readable names for the codes the readiness check writes. */
    public const ISSUE_LABELS = [
        'salary'           => 'No salary',
        'sss_no'           => 'Missing SSS number',
        'philhealth_no'    => 'Missing PhilHealth number',
        'pagibig_no'       => 'Missing Pag-IBIG number',
        'tin_no'           => 'Missing TIN',
        'schedule'         => 'No schedule',
        'bank_name'        => 'Missing bank name',
        'account_number'   => 'Missing bank account number',
        'pending_leave'    => 'Pending leave requests',
        'pending_overtime' => 'Pending overtime requests',
        'missing_time_out' => 'Days with no time out',
    ];

    /*
    |--------------------------------------------------------------------------
    | Pure helpers (tested without a database)
    |--------------------------------------------------------------------------
    */

    /** "Jun 1 - Jun 15, 2026" */
    public static function label(PayrollPeriod $period): string
    {
        return $period->period_start->format('M j') . ' - ' . $period->period_end->format('M j, Y');
    }

    /**
     * How many blocking problems of each kind the readiness check found.
     *
     * @param  array<string, mixed>  $readiness  the result of AttendanceProcessor::readiness()
     * @return array<string, int> code => count, biggest first
     */
    public static function blockingCounts(array $readiness): array
    {
        $counts = [];

        foreach ($readiness['employees'] ?? [] as $employee) {
            foreach ($employee['issues'] ?? [] as $issue) {
                if (($issue['severity'] ?? '') !== 'blocking') {
                    continue;
                }

                $code          = (string) ($issue['code'] ?? 'other');
                $counts[$code] = ($counts[$code] ?? 0) + 1;
            }
        }

        arsort($counts);

        return $counts;
    }

    /**
     * "Pending leave requests: 2, Missing TIN: 1"
     *
     * @param  array<string, int>  $counts
     */
    public static function summarize(array $counts): string
    {
        $parts = [];

        foreach ($counts as $code => $count) {
            $name    = self::ISSUE_LABELS[$code] ?? ucfirst(str_replace('_', ' ', (string) $code));
            $parts[] = $name . ': ' . $count;
        }

        return implode(', ', $parts);
    }

    /** The sentence the bell shows for a readiness alert. */
    public static function readinessMessage(string $periodLabel, int $blocking, string $summary): string
    {
        return $blocking . ' problem' . ($blocking === 1 ? '' : 's') . ' block payroll for ' . $periodLabel . '.'
            . ($summary !== '' ? ' ' . $summary . '.' : '')
            . ' Resolve them before computing or submitting the run.';
    }

    /**
     * Identifies "this period has this many problems". The same key is never sent twice to a person
     * while their earlier alert is still unread; when the number of problems changes, a new alert is sent.
     */
    public static function readinessKey(int $periodId, int $blocking, int $warnings): string
    {
        return "readiness:{$periodId}:{$blocking}:{$warnings}";
    }

    /**
     * The Admins who can approve a run: every active Admin except the people who prepared it.
     * (The preparer of a run can never approve it, so telling them to would be pointless.)
     *
     * @param  array<int, int|null>  $preparerIds
     * @return array<int, int>
     */
    public static function approverIds(iterable $admins, array $preparerIds): array
    {
        $skip = array_filter(array_map('intval', array_filter($preparerIds)));
        $ids  = [];

        foreach ($admins as $admin) {
            $id = (int) $admin->id;

            if (! in_array($id, $skip, true)) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /*
    |--------------------------------------------------------------------------
    | X1: readiness issues found (Payroll)
    |--------------------------------------------------------------------------
    */

    /**
     * Tell the Payroll staff that the readiness check found problems that block the run.
     * Only blocking problems raise an alert. A person who still has the same unread alert is not told again.
     *
     * @param  array<string, mixed>  $readiness  the result of AttendanceProcessor::readiness()
     * @return int how many people were notified
     */
    public function readinessIssues(PayrollPeriod $period, array $readiness): int
    {
        $blocking = (int) ($readiness['blocking'] ?? 0);

        if ($blocking < 1) {
            return 0;
        }

        $warnings = (int) ($readiness['warnings'] ?? 0);
        $counts   = self::blockingCounts($readiness);
        $key      = self::readinessKey($period->id, $blocking, $warnings);

        $users = User::query()->active()->where('user_role', User::ROLE_PAYROLL)->get();
        $users = $this->withoutUnread($users, $key);

        if ($users->isEmpty()) {
            return 0;
        }

        Notification::send($users, new PayrollEvent([
            'type'              => 'readiness_issues',
            'title'             => 'Payroll readiness issues',
            'message'           => self::readinessMessage(self::label($period), $blocking, self::summarize($counts)),
            'severity'          => 'warning',
            'alert_date'        => now()->toDateString(),
            'for_self'          => false,
            'payroll_period_id' => $period->id,
            'blocking'          => $blocking,
            'warnings'          => $warnings,
            'employees'         => count($readiness['employees'] ?? []),
            'dedupe_key'        => $key,
        ]));

        return $users->count();
    }

    /*
    |--------------------------------------------------------------------------
    | X1: submitted for approval (Admin)
    |--------------------------------------------------------------------------
    */

    /**
     * Tell every Admin who can approve it that a run is waiting for them.
     *
     * @return int how many people were notified
     */
    public function submittedForApproval(PayrollPeriod $period, ?User $submitter): int
    {
        $admins = User::query()->active()->where('user_role', User::ROLE_ADMIN)->get(['id']);

        $ids = self::approverIds($admins, [$period->created_by, $period->submitted_by, $submitter?->id]);

        if ($ids === []) {
            return 0;
        }

        $users = User::query()->whereIn('id', $ids)->get();

        Notification::send($users, new PayrollEvent([
            'type'              => 'payroll_submitted',
            'title'             => 'Payroll waiting for approval',
            'message'           => 'The run for ' . self::label($period) . ' was submitted by '
                . PersonName::user($submitter) . ': ' . (int) $period->total_employees . ' employee'
                . ((int) $period->total_employees === 1 ? '' : 's') . ', net pay ' . Money::format($period->total_net) . '.',
            'severity'          => 'info',
            'alert_date'        => now()->toDateString(),
            'for_self'          => false,
            'payroll_period_id' => $period->id,
        ]));

        return $users->count();
    }

    /*
    |--------------------------------------------------------------------------
    | A4: approved, rejected, released, payslip available
    |--------------------------------------------------------------------------
    */

    /** Every employee that got a payslip is told it is available. */
    public function payslipsReleased(PayrollPeriod $period, Collection $payslips): void
    {
        $userIds = EmployeeInformation::query()->withTrashed()
            ->whereIn('id', $payslips->pluck('employee_id')->unique())
            ->pluck('user_id')->filter()->unique();

        $users = User::query()->whereIn('id', $userIds)->get();

        if ($users->isEmpty()) {
            return;
        }

        Notification::send($users, new PayrollEvent([
            'type'              => 'payslip_available',
            'title'             => 'Payslip available',
            'message'           => 'Your payslip for ' . self::label($period) . ' is now available.',
            'severity'          => 'info',
            'alert_date'        => now()->toDateString(),
            'for_self'          => true,
            'payroll_period_id' => $period->id,
        ]));
    }

    /** The people who prepared the run hear that it was approved or rejected (with the remark). */
    public function runDecided(PayrollPeriod $period, bool $approved, ?string $remark): void
    {
        $this->toPreparers($period, new PayrollEvent([
            'type'              => $approved ? 'payroll_approved' : 'payroll_rejected',
            'title'             => $approved ? 'Payroll approved' : 'Payroll rejected',
            'message'           => 'The run for ' . self::label($period) . ($approved ? ' was approved.' : ' was rejected.')
                . ($remark ? ' Remark: ' . $remark : ''),
            'severity'          => $approved ? 'info' : 'warning',
            'alert_date'        => now()->toDateString(),
            'for_self'          => false,
            'payroll_period_id' => $period->id,
        ]));
    }

    public function periodReleased(PayrollPeriod $period): void
    {
        $this->toPreparers($period, new PayrollEvent([
            'type'              => 'payroll_released',
            'title'             => 'Payroll released',
            'message'           => 'The run for ' . self::label($period) . ' was released and the payslips were published.',
            'severity'          => 'info',
            'alert_date'        => now()->toDateString(),
            'for_self'          => false,
            'payroll_period_id' => $period->id,
        ]));
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    private function toPreparers(PayrollPeriod $period, PayrollEvent $notification): void
    {
        $users = User::query()
            ->whereIn('id', array_filter([$period->submitted_by, $period->created_by]))
            ->get();

        if ($users->isNotEmpty()) {
            Notification::send($users, $notification);
        }
    }

    /**
     * Leaves out the people who still have an unread alert with this key.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    private function withoutUnread(Collection $users, string $key): Collection
    {
        if ($users->isEmpty()) {
            return $users;
        }

        $already = DatabaseNotification::query()
            ->where('notifiable_type', (new User())->getMorphClass())
            ->whereIn('notifiable_id', $users->pluck('id')->all())
            ->where('type', PayrollEvent::class)
            ->whereNull('read_at')
            ->where('data', 'like', '%"dedupe_key":"' . $key . '"%')
            ->pluck('notifiable_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $users->reject(fn (User $u) => in_array((int) $u->id, $already, true))->values();
    }
}