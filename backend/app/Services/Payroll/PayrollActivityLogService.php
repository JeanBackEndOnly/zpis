<?php

namespace App\Services\Payroll;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ContributionTable;
use App\Models\Deduction;
use App\Models\DeductionType;
use App\Models\EarningType;
use App\Models\EmployeeInformation;
use App\Models\EmployeePayProfile;
use App\Models\Holiday;
use App\Models\PayrollAdjustment;
use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use App\Models\RateTable;
use App\Models\TaxTable;
use App\Models\User;
use App\Support\Payroll\Money;
use App\Support\Payroll\PayrollAudit;
use App\Support\Payroll\PayrollSettingDefinitions;
use App\Support\Payroll\PersonName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Payroll step P12: the Payroll Activity Log.
 *
 * Reads audit_logs where module = "payroll" (written by PayrollAudit) and filters it by period, employee,
 * user, action and date. Payroll sees payroll events only; Admin sees everything on the existing audit
 * log page, which also lists these rows. Nothing is written here and the rows are never edited.
 *
 * A log row points at one record (a period, a result, a payslip, an adjustment, a deduction, ...).
 * "By period" and "by employee" follow that record back to its period or employee.
 */
class PayrollActivityLogService
{
    /** What a log row is about, in words. */
    private const SUBJECT_TYPES = [
        PayrollPeriod::class      => 'Payroll period',
        PayrollDetail::class      => 'Payroll result',
        Payslip::class            => 'Payslip',
        PayrollAdjustment::class  => 'Adjustment',
        Deduction::class          => 'Deduction',
        EmployeePayProfile::class => 'Pay profile',
        Attendance::class         => 'Attendance',
        Holiday::class            => 'Holiday',
        PayrollSetting::class     => 'Payroll setting',
        ContributionTable::class  => 'Contribution bracket',
        TaxTable::class           => 'Tax bracket',
        RateTable::class          => 'Pay multiplier',
        DeductionType::class      => 'Deduction type',
        EarningType::class        => 'Earning type',
    ];

    /** Records that belong to one employee through an employee_id column. */
    private const EMPLOYEE_SUBJECTS = [
        PayrollDetail::class,
        Payslip::class,
        PayrollAdjustment::class,
        Deduction::class,
        EmployeePayProfile::class,
        Attendance::class,
    ];

    /** Relations to load so a record can be named. */
    private const NAME_RELATIONS = [
        PayrollDetail::class      => ['employee.user', 'period'],
        Payslip::class            => ['employee.user', 'period'],
        PayrollAdjustment::class  => ['employee.user'],
        Deduction::class          => ['employee.user'],
        EmployeePayProfile::class => ['employee.user'],
        Attendance::class         => ['employee_information.user'],
    ];

    /**
     * @param  array<string, mixed>  $f  period_id, employee_id, user_id, action, override, date_from, date_to, search
     * @return array<string, mixed>  a Laravel-style page: data, current_page, last_page, per_page, total
     */
    public function list(array $f, int $page = 1, int $perPage = 15): array
    {
        $query = AuditLog::query()
            ->where('module', PayrollAudit::MODULE)
            // withTrashed: the name still shows if the account was archived later
            ->with(['user' => fn ($q) => $q->withTrashed()->select('id', 'first_name', 'middle_name', 'last_name', 'suffix')]);

        if (! empty($f['period_id'])) {
            $this->forPeriod($query, (int) $f['period_id']);
        }

        if (! empty($f['employee_id'])) {
            $this->forEmployee($query, (int) $f['employee_id']);
        }

        if (! empty($f['user_id'])) {
            $query->where('user_id', (int) $f['user_id']);
        }

        if (! empty($f['action'])) {
            $query->where('action', $f['action']);
        }

        if (! empty($f['override'])) {
            $query->where('is_override', true);
        }

        if (! empty($f['date_from'])) {
            $query->whereDate('created_at', '>=', $f['date_from']);
        }

        if (! empty($f['date_to'])) {
            $query->whereDate('created_at', '<=', $f['date_to']);
        }

        if (! empty($f['search'])) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $f['search'])) . '%';

            $query->where(function ($q) use ($like) {
                $q->where('reason', 'like', $like)
                    ->orWhere('action', 'like', $like)
                    ->orWhereHas('user', function ($u) use ($like) {
                        $u->withTrashed()->where(function ($w) use ($like) {
                            $w->where('first_name', 'like', $like)
                                ->orWhere('middle_name', 'like', $like)
                                ->orWhere('last_name', 'like', $like);
                        });
                    });
            });
        }

        $paginator = $query->latest('id')->paginate(min(100, max(1, $perPage)), ['*'], 'page', max(1, $page));
        $subjects  = $this->subjectNames($paginator->getCollection());

        $rows = $paginator->getCollection()->map(function (AuditLog $log) use ($subjects) {
            return [
                'id'           => $log->id,
                'module'       => $log->module,
                'action'       => $log->action,
                'actor_name'   => $log->user ? PersonName::user($log->user) : 'Unknown user',
                'actor_role'   => $log->user_role,
                'subject_type' => self::SUBJECT_TYPES[$log->auditable_type]
                    ?? ($log->auditable_type ? class_basename($log->auditable_type) : null),
                'subject_id'   => $log->auditable_id,
                'subject_name' => $subjects[$log->auditable_type . '|' . $log->auditable_id] ?? null,
                'old_values'   => $log->old_values ?? [],
                'new_values'   => $log->new_values ?? [],
                'reason'       => $log->reason,
                'is_override'  => $log->is_override,
                'ip_address'   => $log->ip_address,
                'created_at'   => $log->created_at?->toIso8601String(),
            ];
        })->values()->all();

        return [
            'data'         => $rows,
            'current_page' => $paginator->currentPage(),
            'last_page'    => $paginator->lastPage(),
            'per_page'     => $paginator->perPage(),
            'total'        => $paginator->total(),
        ];
    }

    /**
     * Options for the filter boxes.
     *
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        $periods = PayrollPeriod::query()
            ->orderByDesc('period_start')
            ->limit(100)
            ->get(['id', 'period_start', 'period_end', 'status'])
            ->map(fn (PayrollPeriod $p) => [
                'id'           => $p->id,
                'period_start' => $p->period_start->toDateString(),
                'period_end'   => $p->period_end->toDateString(),
                'status'       => $p->status,
            ])->values()->all();

        $userIds = AuditLog::query()
            ->where('module', PayrollAudit::MODULE)
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id');

        $users = User::query()->withTrashed()
            ->whereIn('id', $userIds)
            ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'user_role'])
            ->map(fn (User $u) => [
                'id'   => $u->id,
                'name' => PersonName::user($u),
                'role' => $u->user_role,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        return [
            'periods' => $periods,
            'actions' => PayrollAudit::ACTIONS,
            'users'   => $users,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Filters that follow a record back to its period or employee
    |--------------------------------------------------------------------------
    */

    /** @param Builder<AuditLog> $query */
    private function forPeriod(Builder $query, int $periodId): void
    {
        $query->where(function ($q) use ($periodId) {
            $q->where(fn ($w) => $w->where('auditable_type', PayrollPeriod::class)->where('auditable_id', $periodId));

            foreach ([PayrollDetail::class, Payslip::class, PayrollAdjustment::class] as $model) {
                $q->orWhere(fn ($w) => $w
                    ->where('auditable_type', $model)
                    ->whereIn('auditable_id', $model::query()->withoutGlobalScopes()
                        ->where('payroll_period_id', $periodId)->select('id')));
            }
        });
    }

    /** @param Builder<AuditLog> $query */
    private function forEmployee(Builder $query, int $employeeId): void
    {
        $query->where(function ($q) use ($employeeId) {
            foreach (self::EMPLOYEE_SUBJECTS as $model) {
                $q->orWhere(fn ($w) => $w
                    ->where('auditable_type', $model)
                    ->whereIn('auditable_id', $model::query()->withoutGlobalScopes()
                        ->where('employee_id', $employeeId)->select('id')));
            }

            $q->orWhere(fn ($w) => $w->where('auditable_type', EmployeeInformation::class)->where('auditable_id', $employeeId));
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Naming the records
    |--------------------------------------------------------------------------
    */

    /**
     * Names of the records of the page's rows, looked up once per type (archived records included).
     * Keyed by "type|id".
     *
     * @param  Collection<int, AuditLog>  $logs
     * @return array<string, string>
     */
    private function subjectNames(Collection $logs): array
    {
        $names = [];

        foreach ($logs->whereNotNull('auditable_type')->groupBy('auditable_type') as $type => $rows) {
            if (! is_subclass_of($type, Model::class)) {
                continue;
            }

            $ids   = $rows->pluck('auditable_id')->unique()->filter()->values()->all();
            $query = method_exists($type, 'withTrashed') ? $type::withTrashed() : $type::query();

            if (isset(self::NAME_RELATIONS[$type])) {
                $query->with(self::NAME_RELATIONS[$type]);
            }

            foreach ($query->whereKey($ids)->get() as $record) {
                $names[$type . '|' . $record->getKey()] = $this->recordName($record);
            }
        }

        return $names;
    }

    private function recordName(Model $r): string
    {
        return match (true) {
            $r instanceof PayrollPeriod      => $this->periodName($r),
            $r instanceof PayrollDetail,
            $r instanceof Payslip            => PersonName::employee($r->employee)
                . ($r->period ? ' · ' . $this->periodName($r->period) : ''),
            $r instanceof PayrollAdjustment,
            $r instanceof Deduction,
            $r instanceof EmployeePayProfile => PersonName::employee($r->employee),
            $r instanceof Attendance         => PersonName::employee($r->employee_information),
            $r instanceof Holiday            => $r->name . ' (' . $r->holiday_date->format('M j, Y') . ')',
            $r instanceof PayrollSetting     => (PayrollSettingDefinitions::has($r->key)
                    ? PayrollSettingDefinitions::get($r->key)['label']
                    : $r->key) . ' (from ' . $r->effective_from->format('M j, Y') . ')',
            $r instanceof ContributionTable  => $this->bracketName(ContributionTable::AGENCIES[$r->agency] ?? $r->agency, $r),
            $r instanceof TaxTable           => $this->bracketName(TaxTable::PERIOD_TYPES[$r->period_type] ?? $r->period_type, $r),
            $r instanceof RateTable          => (RateTable::DAY_TYPES[$r->day_type] ?? $r->day_type) . ' / '
                . strtolower(RateTable::COMPONENTS[$r->component] ?? $r->component)
                . ' (from ' . $r->effective_from->format('M j, Y') . ')',
            $r instanceof DeductionType,
            $r instanceof EarningType        => (string) $r->name,
            default                          => '#' . $r->getKey(),
        };
    }

    // "Jun 1 - Jun 15, 2026"
    private function periodName(PayrollPeriod $period): string
    {
        return $period->period_start->format('M j') . ' - ' . $period->period_end->format('M j, Y');
    }

    // "SSS 5,000.00 to 5,249.99 (from Jan 1, 2026)"
    private function bracketName(string $label, ContributionTable|TaxTable $row): string
    {
        $max = $row->bracket_max === null ? 'no limit' : Money::format($row->bracket_max);

        return $label . ' ' . Money::format($row->bracket_min) . ' to ' . $max
            . ' (from ' . $row->effective_from->format('M j, Y') . ')';
    }
}