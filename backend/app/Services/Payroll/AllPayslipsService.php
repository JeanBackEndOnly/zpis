<?php

namespace App\Services\Payroll;

use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\User;
use App\Support\Payroll\PayrollAudit;
use App\Support\Payroll\PersonName;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * "All Payslips" for HR (step H2), Admin (step A6) and Payroll (step P9). One service, three screens.
 *
 *  - HR sees RELEASED payslips only. Admin and Payroll also see drafts (includesDrafts).
 *  - Search by employee name or employment ID, department, period and (Admin / Payroll) released or draft.
 *  - Payroll also gets the periods that are ready for draft payslips (canGenerate), so the batch generate
 *    on the Payroll screen can start from a period that has no payslip yet.
 *  - Opening a payslip on screen is logged with who opened whose payslip. The PDF (view / download) is logged
 *    by PayslipService::open, which also records the owner flag and the employee.
 *  - Opening somebody else's payslip never marks it as "first viewed" by the employee.
 */
class AllPayslipsService
{
    /** Same rule as PayslipService::generateDraft: draft payslips only exist for a run that has been computed. */
    public const GENERATABLE_STATUSES = [
        PayrollPeriod::STATUS_COMPUTED,
        PayrollPeriod::STATUS_UNDER_REVIEW,
        PayrollPeriod::STATUS_APPROVED,
    ];

    public function __construct(private readonly PayslipService $payslips)
    {
    }

    /** Draft (unreleased) payslips are only for Admin and Payroll. */
    public static function includesDrafts(User $user): bool
    {
        return $user->hasRole(User::ROLE_ADMIN, User::ROLE_PAYROLL);
    }

    /** Only Payroll generates payslips (PayslipPolicy::generate). Admin reads them, drafts included. */
    public static function canGenerate(User $user): bool
    {
        return $user->isPayroll();
    }

    /** Every payslip this user is allowed to list. */
    private function visible(User $user)
    {
        return Payslip::query()
            ->when(! self::includesDrafts($user), fn ($q) => $q->whereNotNull('released_at'));
    }

    /**
     * Periods that have a payslip this user can see, and the departments for the filter.
     * Payroll also gets the periods that are ready for draft payslips (can_generate = true).
     *
     * @return array{periods: array<int, array<string, mixed>>, departments: array<int, array<string, mixed>>}
     */
    public function options(User $user): array
    {
        $canGenerate = self::canGenerate($user);

        $periods = PayrollPeriod::query()
            ->where(function ($q) use ($user, $canGenerate) {
                $q->whereIn('id', $this->visible($user)->select('payroll_period_id'));

                if ($canGenerate) {
                    $q->orWhereIn('status', self::GENERATABLE_STATUSES);
                }
            })
            ->orderByDesc('period_end')
            ->get(['id', 'period_start', 'period_end', 'status'])
            ->map(fn (PayrollPeriod $p) => [
                'id'           => $p->id,
                'period_start' => $p->period_start->toDateString(),
                'period_end'   => $p->period_end->toDateString(),
                'status'       => $p->status,
                'can_generate' => $canGenerate && in_array($p->status, self::GENERATABLE_STATUSES, true),
            ])
            ->values()
            ->all();

        $departments = Department::query()
            ->orderBy('department_name')
            ->get(['id', 'department_name'])
            ->map(fn (Department $d) => ['id' => $d->id, 'department_name' => $d->department_name])
            ->values()
            ->all();

        return ['periods' => $periods, 'departments' => $departments];
    }

    /**
     * @param  array{search?: ?string, department_id?: ?int, period_id?: ?int, state?: ?string, per_page?: ?int}  $filters
     */
    public function list(User $user, array $filters): LengthAwarePaginator
    {
        $search     = trim((string) ($filters['search'] ?? ''));
        $department = $filters['department_id'] ?? null;
        $period     = $filters['period_id'] ?? null;
        $state      = $filters['state'] ?? null;
        $perPage    = max(1, min(100, (int) ($filters['per_page'] ?? 15)));

        $query = $this->visible($user)
            ->with(['period', 'employee.user:id,first_name,middle_name,last_name,suffix', 'employee.department:id,department_name'])
            ->when($period, fn ($q) => $q->where('payroll_period_id', $period))
            ->when($state === 'released', fn ($q) => $q->whereNotNull('released_at'))
            ->when($state === 'draft', fn ($q) => $q->whereNull('released_at'))
            ->when($department, fn ($q) => $q->whereIn(
                'employee_id',
                EmployeeInformation::query()->withTrashed()->where('department_id', $department)->select('id')
            ))
            ->when($search !== '', fn ($q) => $this->applySearch($q, $search));

        return $query
            ->orderByDesc(PayrollPeriod::query()->select('period_end')->whereColumn('payroll_periods.id', 'payslips.payroll_period_id'))
            ->orderBy(EmployeeInformation::query()->withTrashed()->select('employment_id')->whereColumn('employee_information.id', 'payslips.employee_id'))
            ->orderBy('payslips.id')
            ->paginate($perPage)
            ->through(fn (Payslip $s) => $this->row($s));
    }

    /** Name (every word must match the first, middle or last name) or employment ID. */
    private function applySearch($query, string $search): void
    {
        $like = fn (string $text) => '%' . addcslashes($text, '%_\\') . '%';

        $users = User::query()->withTrashed()->select('id');

        foreach (preg_split('/\s+/', $search) ?: [] as $term) {
            $users->where(fn ($w) => $w
                ->where('first_name', 'like', $like($term))
                ->orWhere('middle_name', 'like', $like($term))
                ->orWhere('last_name', 'like', $like($term)));
        }

        $query->where(fn ($w) => $w
            ->whereIn('employee_id', EmployeeInformation::query()->withTrashed()
                ->where('employment_id', 'like', $like($search))->select('id'))
            ->orWhereIn('employee_id', EmployeeInformation::query()->withTrashed()
                ->whereIn('user_id', $users)->select('id')));
    }

    /** @return array<string, mixed> */
    private function row(Payslip $s): array
    {
        $data = $s->data ?? [];

        return [
            'id'            => $s->id,
            'employee_id'   => $s->employee_id,
            'employment_id' => $data['employee']['employment_id'] ?? $s->employee?->employment_id,
            'full_name'     => $data['employee']['name'] ?? PersonName::employee($s->employee),
            'department'    => $data['employee']['department'] ?? $s->employee?->department?->department_name,
            'period_id'     => $s->payroll_period_id,
            'period_start'  => $s->period->period_start->toDateString(),
            'period_end'    => $s->period->period_end->toDateString(),
            'pay_date'      => $s->period->pay_date?->toDateString(),
            'gross'         => $data['totals']['gross'] ?? null,
            'net'           => $data['totals']['net'] ?? null,
            'state'         => $s->isReleased() ? 'released' : 'draft',
            'released_at'   => $s->released_at?->toIso8601String(),
            'reissue_count' => $s->reissue_count,
        ];
    }

    /**
     * The payslip contents for the screen (the saved copy). The view is logged: who opened whose payslip.
     *
     * @return array<string, mixed>
     */
    public function show(Request $request, Payslip $payslip): array
    {
        $payslip->loadMissing('employee.user:id,first_name,middle_name,last_name,suffix');

        $user  = $request->user();
        $owner = $payslip->employee?->user_id === $user->id;
        $data  = $payslip->data ?? [];

        if ($owner && $payslip->isReleased() && $payslip->first_viewed_at === null) {
            $payslip->forceFill(['first_viewed_at' => now()])->save();
        }

        PayrollAudit::record($request, PayrollAudit::PAYSLIP_VIEWED, $payslip, null, [
            'employee_id'   => $payslip->employee_id,
            'employee_name' => $data['employee']['name'] ?? PersonName::employee($payslip->employee),
            'employment_id' => $data['employee']['employment_id'] ?? $payslip->employee?->employment_id,
            'owner'         => $owner,
            'released'      => $payslip->isReleased(),
            'on_screen'     => true,
        ]);

        return [
            'id'              => $payslip->id,
            'state'           => $payslip->isReleased() ? 'released' : 'draft',
            'released_at'     => $payslip->released_at?->toIso8601String(),
            'first_viewed_at' => $payslip->first_viewed_at?->toIso8601String(),
            'data'            => $data,
        ];
    }

    /**
     * The PDF for opening, printing (inline) or downloading. The view or download is logged by PayslipService.
     *
     * @return array{content: string, filename: string}
     */
    public function file(Request $request, Payslip $payslip, bool $download): array
    {
        return $this->payslips->open($request, $payslip, $download ? 'download' : 'view');
    }
}