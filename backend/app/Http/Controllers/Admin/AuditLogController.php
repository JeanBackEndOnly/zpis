<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ContributionTable;
use App\Models\Deduction;
use App\Models\DeductionType;
use App\Models\Department;
use App\Models\EarningType;
use App\Models\EmployeeInformation;
use App\Models\Holiday;
use App\Models\LeaveDetail;
use App\Models\OvertimeDetail;
use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\Personnel201File;
use App\Models\Position;
use App\Models\RateTable;
use App\Models\TaxTable;
use App\Models\UnitSection;
use App\Models\User;
use App\Support\Payroll\Money;
use App\Support\Payroll\PayrollSettingDefinitions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * GET /admin/audit-logs   (admin only, see the "admin" middleware on the route group)
 * Every user's activity log, including admin activity.
 * Payroll actions are logged under the module "payroll" (filter: ?module=payroll).
 */
class AuditLogController extends Controller
{
    // Friendly name of what a log row is about
    private const SUBJECT_TYPES = [
        User::class               => 'Account',
        Department::class         => 'Department',
        UnitSection::class        => 'Unit section',
        Position::class           => 'Position',
        Announcement::class       => 'Announcement',
        Personnel201File::class   => '201 document',
        EmployeeInformation::class => 'Employee record',
        LeaveDetail::class        => 'Leave request',
        OvertimeDetail::class     => 'Overtime request',
        Attendance::class         => 'Attendance',
        PayrollPeriod::class      => 'Payroll period',
        PayrollDetail::class      => 'Payroll result',
        Deduction::class          => 'Deduction',
        Holiday::class            => 'Holiday',
        PayrollSetting::class     => 'Payroll setting',
        ContributionTable::class  => 'Contribution bracket',
        TaxTable::class           => 'Tax bracket',
        RateTable::class          => 'Pay multiplier',
        DeductionType::class      => 'Deduction type',
        EarningType::class        => 'Earning type',
    ];

    /**
     * GET /admin/audit-logs
     *     ?search=&module=&action=&user_role=&user_id=&override=1&date_from=&date_to=&page=&per_page=
     */
    public function index(Request $request): JsonResponse
    {
        try {
            if (! $request->user()?->isAdmin()) {
                return response()->json([
                    'status'  => 0,
                    'message' => 'You are not authorized to perform this action.',
                ], 403);
            }

            $validator = Validator::make($request->all(), [
                'date_from' => ['nullable', 'date_format:Y-m-d'],
                'date_to'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            ], [
                'date_from.date_format'  => 'The start date must use the format YYYY-MM-DD.',
                'date_to.date_format'    => 'The end date must use the format YYYY-MM-DD.',
                'date_to.after_or_equal' => 'The end date must be on or after the start date.',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status'  => 0,
                    'message' => $validator->errors()->first(),
                    'errors'  => $validator->errors(),
                ], 422);
            }

            $logs = AuditLog::query()
                // withTrashed: the actor's name still shows if their account was archived later
                ->with(['user' => fn ($q) => $q->withTrashed()->select('id', 'first_name', 'middle_name', 'last_name', 'suffix')])
                ->when($request->filled('module'), fn ($q) => $q->where('module', $request->module))
                ->when($request->filled('action'), fn ($q) => $q->where('action', $request->action))
                ->when($request->filled('user_role'), fn ($q) => $q->where('user_role', $request->user_role))
                ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
                ->when($request->boolean('override'), fn ($q) => $q->where('is_override', true))
                ->when($request->filled('date_from'), fn ($q) => $q->whereDate('created_at', '>=', $request->date_from))
                ->when($request->filled('date_to'), fn ($q) => $q->whereDate('created_at', '<=', $request->date_to))
                ->when($request->filled('search'), function ($query) use ($request) {
                    $search = '%' . $request->search . '%';
                    $query->where(function ($q) use ($search) {
                        $q->where('reason', 'like', $search)
                            ->orWhere('action', 'like', $search)
                            ->orWhere('module', 'like', $search)
                            ->orWhereHas('user', function ($u) use ($search) {
                                $u->withTrashed()
                                    ->where('first_name', 'like', $search)
                                    ->orWhere('middle_name', 'like', $search)
                                    ->orWhere('last_name', 'like', $search);
                            });
                    });
                })
                ->latest('id')
                ->paginate(max(1, min(100, $request->integer('per_page', 15))));

            $subjects = $this->subjectNames($logs->getCollection());

            $logs->getCollection()->transform(function (AuditLog $log) use ($subjects) {
                $key = $log->auditable_type . '|' . $log->auditable_id;

                return [
                    'id'           => $log->id,
                    'module'       => $log->module,
                    'action'       => $log->action,
                    'actor_name'   => $log->user ? $this->fullName($log->user) : 'Unknown user',
                    'actor_role'   => $log->user_role,
                    'subject_type' => self::SUBJECT_TYPES[$log->auditable_type] ?? ($log->auditable_type ? class_basename($log->auditable_type) : null),
                    'subject_id'   => $log->auditable_id,
                    'subject_name' => $subjects[$key] ?? null,
                    'old_values'   => $log->old_values ?? [],
                    'new_values'   => $log->new_values ?? [],
                    'reason'       => $log->reason,
                    'is_override'  => $log->is_override,
                    'ip_address'   => $log->ip_address,
                    'created_at'   => $log->created_at?->toIso8601String(),
                ];
            });

            return response()->json([
                'status'  => 1,
                'message' => 'Audit logs retrieved successfully.',
                'data'    => $logs,
                // Options for the filter dropdowns
                'filters' => [
                    'modules' => AuditLog::query()->distinct()->orderBy('module')->pluck('module'),
                    'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error($e->getMessage(), ['exception' => $e]);

            return response()->json([
                'status'  => 0,
                'message' => 'server error',
            ], 500);
        }
    }

    /**
     * Names of the records the page's log rows are about, looked up once per type
     * (archived records are included). Keyed by "type|id".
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

            $ids = $rows->pluck('auditable_id')->unique()->filter()->values()->all();
            $query = method_exists($type, 'withTrashed') ? $type::withTrashed() : $type::query();

            // Rows that are about someone's request are named after the employee
            if (in_array($type, [LeaveDetail::class, OvertimeDetail::class, Attendance::class], true)) {
                $query->with('employee_information.user');
            } elseif ($type === EmployeeInformation::class) {
                $query->with('user');
            } elseif ($type === PayrollDetail::class) {
                $query->with(['employee.user', 'period']);
            } elseif ($type === Deduction::class) {
                $query->with('employee.user');
            }

            foreach ($query->whereKey($ids)->get() as $record) {
                $names[$type . '|' . $record->getKey()] = $this->recordName($record);
            }
        }

        return $names;
    }

    private function recordName(Model $record): string
    {
        return match (true) {
            $record instanceof User               => $this->fullName($record),
            $record instanceof Department         => (string) $record->department_name,
            $record instanceof UnitSection        => (string) $record->unit_section_name,
            $record instanceof Position           => (string) $record->position_title,
            $record instanceof Announcement       => (string) $record->announcement_title,
            $record instanceof Personnel201File   => (string) $record->file_name,
            $record instanceof EmployeeInformation => $this->employeeName($record),
            $record instanceof LeaveDetail,
            $record instanceof OvertimeDetail,
            $record instanceof Attendance         => $this->employeeName($record->employee_information),
            $record instanceof PayrollPeriod      => $this->periodName($record),
            $record instanceof PayrollDetail      => $this->employeeName($record->employee)
                . ($record->period ? ' · ' . $this->periodName($record->period) : ''),
            $record instanceof Deduction          => $this->employeeName($record->employee),
            $record instanceof Holiday            => $record->name . ' (' . $record->holiday_date->format('M j, Y') . ')',
            $record instanceof PayrollSetting     => $this->settingName($record),
            $record instanceof ContributionTable  => $this->bracketName(ContributionTable::AGENCIES[$record->agency] ?? $record->agency, $record),
            $record instanceof TaxTable           => $this->bracketName(TaxTable::PERIOD_TYPES[$record->period_type] ?? $record->period_type, $record),
            $record instanceof RateTable          => (RateTable::DAY_TYPES[$record->day_type] ?? $record->day_type) . ' / '
                . strtolower(RateTable::COMPONENTS[$record->component] ?? $record->component)
                . ' (from ' . $record->effective_from->format('M j, Y') . ')',
            $record instanceof DeductionType,
            $record instanceof EarningType        => (string) $record->name,
            default                               => '#' . $record->getKey(),
        };
    }

    // "Hours per day (from Nov 1, 2026)"
    private function settingName(PayrollSetting $setting): string
    {
        $label = PayrollSettingDefinitions::has($setting->key)
            ? PayrollSettingDefinitions::get($setting->key)['label']
            : $setting->key;

        return $label . ' (from ' . $setting->effective_from->format('M j, Y') . ')';
    }

    // "SSS 5,000.00 to 5,249.99 (from Jan 1, 2026)"
    private function bracketName(string $label, ContributionTable|TaxTable $row): string
    {
        $max = $row->bracket_max === null ? 'no limit' : Money::format($row->bracket_max);

        return $label . ' ' . Money::format($row->bracket_min) . ' to ' . $max
            . ' (from ' . $row->effective_from->format('M j, Y') . ')';
    }

    // "Jun 1 - Jun 15, 2026"
    private function periodName(PayrollPeriod $period): string
    {
        return $period->period_start->format('M j') . ' - ' . $period->period_end->format('M j, Y');
    }

    private function employeeName(?EmployeeInformation $employee): string
    {
        if (! $employee) {
            return 'Unknown employee';
        }

        $name = $employee->user ? $this->fullName($employee->user) : 'Unknown employee';

        return $employee->employment_id ? $name . ' (' . $employee->employment_id . ')' : $name;
    }

    private function fullName(User $user): string
    {
        return implode(' ', array_filter([
            $user->first_name,
            $user->middle_name,
            $user->last_name,
            $user->suffix,
        ]));
    }
}