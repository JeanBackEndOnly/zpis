<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\UpdatePayProfileRequest;
use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\EmployeePayProfile;
use App\Services\Payroll\PayProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Pay Profiles and Rates (step P1, Payroll role). The salary is shown, never changed here:
 * Admin and HR change it from the employee profile.
 *
 *   GET /payroll/pay-profiles              every employee with pay setup, current rate and what is missing
 *   GET /payroll/pay-profiles/{employee}   one employee: profile, current rate, salary history, completeness
 *   PUT /payroll/pay-profiles/{employee}   change how the employee is paid (audited)
 *
 * {employee} is the employee_information id.
 */
class PayProfilesController extends Controller
{
    public function __construct(private readonly PayProfileService $profiles)
    {
    }

    public function index(Request $request): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', EmployeePayProfile::class) !== true) {
                return $this->forbidden();
            }

            $today   = Carbon::today()->toDateString();
            $perPage = min(max($request->integer('per_page', 15), 1), 100);
            $page    = max($request->integer('page', 1), 1);
            $search  = trim((string) $request->input('search', ''));

            $employees = EmployeeInformation::query()
                ->whereHas('user') // an archived account is not paid
                ->with([
                    'user:id,first_name,middle_name,last_name,suffix,status',
                    'department' => fn ($q) => $q->withTrashed()->select('id', 'department_name'),
                    'unit_section' => fn ($q) => $q->withTrashed()->select('id', 'unit_section_name'),
                    'position' => fn ($q) => $q->withTrashed()->select('id', 'position_title'),
                    'employmentDetails',
                    'payProfile',
                ])
                ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->integer('department_id')))
                ->when($search !== '', function ($q) use ($search) {
                    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';

                    $q->where(function ($w) use ($like) {
                        $w->where('employment_id', 'like', $like)
                            ->orWhereHas('user', function ($u) use ($like) {
                                $u->where('first_name', 'like', $like)
                                    ->orWhere('middle_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like);
                            });
                    });
                })
                ->get();

            $scheduled = $this->profiles->scheduledEmployeeIds($employees->pluck('id')->all());

            $rows = $employees
                ->map(fn (EmployeeInformation $e) => $this->listRow($e, $today, isset($scheduled[$e->id])))
                ->when(
                    $request->filled('payment_method'),
                    fn ($c) => $c->where('payment_method', $request->input('payment_method'))
                )
                ->sortBy(fn (array $row) => mb_strtolower($row['last_name'] . ' ' . $row['first_name']))
                ->values();

            // Counts for the header cards: before the "complete / incomplete" filter is applied
            $summary = [
                'total'      => $rows->count(),
                'complete'   => $rows->where('status', 'complete')->count(),
                'incomplete' => $rows->where('status', 'incomplete')->count(),
            ];

            if (in_array($request->input('status'), ['complete', 'incomplete'], true)) {
                $rows = $rows->where('status', $request->input('status'))->values();
            }

            $paginator = new LengthAwarePaginator(
                $rows->forPage($page, $perPage)->values(),
                $rows->count(),
                $perPage,
                $page,
            );

            return response()->json([
                'status'  => 1,
                'message' => 'Pay profiles retrieved successfully.',
                'data'    => [
                    'as_of'        => $today,
                    'summary'      => $summary,
                    'profiles'     => [
                        'current_page' => $paginator->currentPage(),
                        'data'         => $paginator->items(),
                        'last_page'    => $paginator->lastPage(),
                        'per_page'     => $paginator->perPage(),
                        'total'        => $paginator->total(),
                    ],
                    'departments'  => Department::query()->orderBy('department_name')->get(['id', 'department_name']),
                    'options'      => $this->options(),
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function show(Request $request, EmployeeInformation $employee): JsonResponse
    {
        try {
            if ($request->user()?->can('viewAny', EmployeePayProfile::class) !== true) {
                return $this->forbidden();
            }

            return $this->detailResponse($employee, 'Pay profile retrieved successfully.');
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    public function update(UpdatePayProfileRequest $request, EmployeeInformation $employee): JsonResponse
    {
        try {
            $this->profiles->update($request, $employee, $request->validated());

            return $this->detailResponse($employee->fresh(), 'The pay profile was saved.');
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Payloads
    |--------------------------------------------------------------------------
    */

    private function detailResponse(EmployeeInformation $employee, string $message): JsonResponse
    {
        $today = Carbon::today()->toDateString();

        $employee->load([
            'user:id,first_name,middle_name,last_name,suffix,status',
            'department' => fn ($q) => $q->withTrashed()->select('id', 'department_name'),
            'unit_section' => fn ($q) => $q->withTrashed()->select('id', 'unit_section_name'),
            'position' => fn ($q) => $q->withTrashed()->select('id', 'position_title'),
            'employmentDetails',
            'payProfile.updater:id,first_name,middle_name,last_name,suffix',
        ]);

        $profile   = $this->profiles->profileOrDefault($employee);
        $scheduled = $this->profiles->scheduledEmployeeIds([$employee->id]);
        $issues    = $this->profiles->completeness($employee, $profile, isset($scheduled[$employee->id]), $today);
        $inForce   = $this->profiles->rateInForce($employee, $today);

        return response()->json([
            'status'  => 1,
            'message' => $message,
            'data'    => [
                'as_of'    => $today,
                'employee' => $this->employeeBlock($employee),
                'profile'  => $this->profileBlock($profile),
                'rate'     => $inForce
                    ? [
                        'salary_type'    => $inForce->salary_type,
                        'basic_salary'   => number_format((float) $inForce->basic_salary, 2, '.', ''),
                        'date_effective' => $inForce->date_effective->toDateString(),
                    ] + $this->profiles->rates($inForce, $today)
                    : null,
                'rates_basis'    => $this->profiles->ratesBasis($today),
                'salary_history' => $this->profiles->history($employee, $today),
                'completeness'   => [
                    'status' => $issues === [] ? 'complete' : 'incomplete',
                    'issues' => $issues,
                ],
                // Payroll sees the salary but does not change it (role matrix)
                'can_change_salary' => false,
                'salary_note'       => 'Salary changes are made by HR or Admin in the employee profile. Every change is kept here as history.',
                'options'           => $this->options(),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function listRow(EmployeeInformation $employee, string $today, bool $hasSchedule): array
    {
        $profile = $this->profiles->profileOrDefault($employee);
        $issues  = $this->profiles->completeness($employee, $profile, $hasSchedule, $today);
        $rate    = $this->profiles->rateInForce($employee, $today);
        $rates   = $this->profiles->rates($rate, $today);

        return [
            'employee_id'       => $employee->id,
            'employment_id'     => $employee->employment_id,
            'first_name'        => (string) $employee->user?->first_name,
            'last_name'         => (string) $employee->user?->last_name,
            'full_name'         => $this->fullName($employee),
            'account_status'    => $employee->user?->status,
            'employment_status' => $employee->employment_status,
            'department'        => $employee->department?->department_name,
            'unit_section'      => $employee->unit_section?->unit_section_name,
            'position'          => $employee->position?->position_title,
            'pay_frequency'     => $profile->pay_frequency,
            'payment_method'    => $profile->payment_method,
            'tax_setting'       => $profile->tax_setting,
            'separation_date'   => $profile->separation_date?->toDateString(),
            'salary_type'       => $rate?->salary_type,
            'basic_salary'      => $rate ? number_format((float) $rate->basic_salary, 2, '.', '') : null,
            'daily_rate'        => $rates['daily_rate'],
            'hourly_rate'       => $rates['hourly_rate'],
            'rate_effective'    => $rate?->date_effective->toDateString(),
            'status'            => $issues === [] ? 'complete' : 'incomplete',
            'issues'            => array_column($issues, 'message'),
        ];
    }

    /** @return array<string, mixed> */
    private function employeeBlock(EmployeeInformation $employee): array
    {
        return [
            'employee_id'       => $employee->id,
            'employment_id'     => $employee->employment_id,
            'full_name'         => $this->fullName($employee),
            'account_status'    => $employee->user?->status,
            'employment_status' => $employee->employment_status,
            'date_hired'        => substr((string) $employee->date_hired, 0, 10),
            'department'        => $employee->department?->department_name,
            'unit_section'      => $employee->unit_section?->unit_section_name,
            'position'          => $employee->position?->position_title,
            // Government IDs: only the last four characters are shown (full protection comes in step X3)
            'sss_no'            => EmployeePayProfile::mask($employee->sss_no),
            'philhealth_no'     => EmployeePayProfile::mask($employee->philhealth_no),
            'pagibig_no'        => EmployeePayProfile::mask($employee->pagibig_no),
            'tin_no'            => EmployeePayProfile::mask($employee->tin_no),
        ];
    }

    /** @return array<string, mixed> */
    private function profileBlock(EmployeePayProfile $profile): array
    {
        return [
            'is_saved'              => $profile->exists,
            'pay_frequency'         => $profile->pay_frequency,
            'payment_method'        => $profile->payment_method,
            'bank_name'             => $profile->bank_name,
            'account_number'        => $profile->maskedAccountNumber(),
            'has_account_number'    => $profile->hasAccountNumber(),
            'tax_setting'           => $profile->tax_setting,
            'sss_applicable'        => (bool) $profile->sss_applicable,
            'philhealth_applicable' => (bool) $profile->philhealth_applicable,
            'pagibig_applicable'    => (bool) $profile->pagibig_applicable,
            'separation_date'       => $profile->separation_date?->toDateString(),
            'updated_by'            => $profile->updater ? $this->userName($profile->updater) : null,
            'updated_at'            => $profile->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, array<int, array{value: string, label: string}>> */
    private function options(): array
    {
        $list = fn (array $map) => collect($map)
            ->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])
            ->values()
            ->all();

        return [
            'pay_frequencies' => $list(EmployeePayProfile::FREQUENCIES),
            'payment_methods' => $list(EmployeePayProfile::METHODS),
            'tax_settings'    => $list(EmployeePayProfile::TAX_SETTINGS),
        ];
    }

    private function fullName(EmployeeInformation $employee): string
    {
        return $employee->user ? $this->userName($employee->user) : '';
    }

    private function userName(object $user): string
    {
        return implode(' ', array_filter([$user->first_name, $user->middle_name, $user->last_name, $user->suffix]));
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => 'You are not authorized to perform this action.',
        ], 403);
    }

    private function serverError(\Throwable $e): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e]);

        return response()->json([
            'status'  => 0,
            'message' => 'server error',
        ], 500);
    }
}