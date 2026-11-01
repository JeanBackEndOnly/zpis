<?php

namespace App\Services\Payroll;

use App\Models\EmployeeInformation;
use App\Models\EmployeePayProfile;
use App\Models\EmployeeSchedule;
use App\Models\EmploymentDetail;
use App\Support\Payroll\Money;
use App\Support\Payroll\PayrollAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pay profiles and rates (step P1).
 *
 *   profileOrDefault($employee)         the saved profile, or an unsaved one with the starting values
 *   update($request, $employee, $data)  change the profile (never the salary) and audit it
 *   rateInForce($employee, $date)       the salary row that applies on a date (from employment_details)
 *   rates($detail, $date)               daily and hourly rate worked out from that salary and the A1 settings
 *   completeness(...)                   what is still missing before payroll can run for this employee
 *
 * The salary is read-only here. Admin and HR change it from the employee profile.
 * Daily and hourly rates follow the A1 settings in force on the date asked:
 *   Monthly     daily = monthly x 12 / working days divisor      hourly = daily / hours per day
 *   Daily       daily = the salary                               hourly = daily / hours per day
 *   Hour        hourly = the salary                              daily  = hourly x hours per day
 *   Commission  no fixed rate (paid by commission)
 */
class PayProfileService
{
    /** @var array<string, array<string, mixed>> A1 settings by date, read once per date */
    private array $settingsByDate = [];

    public function __construct(private readonly PayrollSettings $settings)
    {
    }

    /*
    |--------------------------------------------------------------------------
    | Profile
    |--------------------------------------------------------------------------
    */

    /** The saved profile, or an unsaved one with the starting values (reading never writes anything). */
    public function profileOrDefault(EmployeeInformation $employee): EmployeePayProfile
    {
        $profile = $employee->relationLoaded('payProfile')
            ? $employee->payProfile
            : $employee->payProfile()->first();

        return $profile ?? $this->newDefault($employee);
    }

    /** The saved profile; created with the starting values the first time. */
    public function ensure(EmployeeInformation $employee): EmployeePayProfile
    {
        $profile = EmployeePayProfile::query()->where('employee_id', $employee->id)->first();

        if ($profile) {
            return $profile;
        }

        $profile = $this->newDefault($employee);
        $profile->save();

        return $profile;
    }

    /**
     * Save the profile and write the audit row. Nothing is saved or logged when nothing changed.
     * With cash, the bank name and account number are cleared. With a bank, a blank account number
     * keeps the one already saved.
     *
     * @param  array<string, mixed>  $data  validated by UpdatePayProfileRequest
     */
    public function update(Request $request, EmployeeInformation $employee, array $data): EmployeePayProfile
    {
        return DB::transaction(function () use ($request, $employee, $data) {
            $this->ensure($employee);

            // Lock the row so two people cannot save at the same moment
            $profile = EmployeePayProfile::query()
                ->where('employee_id', $employee->id)
                ->lockForUpdate()
                ->firstOrFail();

            $old = $this->auditable($profile);

            $profile->fill([
                'pay_frequency'         => $data['pay_frequency'],
                'payment_method'        => $data['payment_method'],
                'tax_setting'           => $data['tax_setting'],
                'sss_applicable'        => (bool) $data['sss_applicable'],
                'philhealth_applicable' => (bool) $data['philhealth_applicable'],
                'pagibig_applicable'    => (bool) $data['pagibig_applicable'],
                'separation_date'       => $data['separation_date'] ?? null,
            ]);

            if ($data['payment_method'] === EmployeePayProfile::METHOD_BANK) {
                $profile->bank_name = $this->clean($data['bank_name'] ?? null);

                $account = $this->clean($data['account_number'] ?? null);

                if ($account !== null) {
                    $profile->account_number = $account;
                }
            } else {
                $profile->bank_name      = null;
                $profile->account_number = null;
            }

            $accountChanged = $profile->isDirty('account_number');

            // The account number is encrypted, so the dirty check above is what tells us it changed
            $dirty = array_keys($profile->getDirty());
            $dirty = array_values(array_diff($dirty, ['account_number', 'updated_at']));

            if ($dirty === [] && ! $accountChanged) {
                return $profile;
            }

            $profile->updated_by = $request->user()?->id;
            $profile->save();

            $new = $this->auditable($profile);

            // Log only what changed (the account number is hidden by PayrollAudit::mask)
            $oldChanged = [];
            $newChanged = [];

            foreach ($new as $field => $value) {
                if (($old[$field] ?? null) !== $value || ($field === 'account_number' && $accountChanged)) {
                    $oldChanged[$field] = $old[$field] ?? null;
                    $newChanged[$field] = $value;
                }
            }

            PayrollAudit::record($request, PayrollAudit::PROFILE_UPDATED, $profile, $oldChanged, $newChanged);

            return $profile->fresh();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Salary and rates
    |--------------------------------------------------------------------------
    */

    /**
     * The salary row that applies on a date: the latest one that started on or before it.
     * Uses employment_details, so load it first for many employees (->with('employmentDetails')).
     */
    public function rateInForce(EmployeeInformation $employee, string $date): ?EmploymentDetail
    {
        $rows = $employee->relationLoaded('employmentDetails')
            ? $employee->employmentDetails
            : $employee->employmentDetails()->get();

        return $rows
            ->filter(fn (EmploymentDetail $row) => $row->date_effective->toDateString() <= $date)
            ->sort(fn (EmploymentDetail $a, EmploymentDetail $b) => [$b->date_effective->toDateString(), $b->id]
                <=> [$a->date_effective->toDateString(), $a->id])
            ->first();
    }

    /**
     * Every salary the employee has had, newest first, each with its daily and hourly rate.
     * status: "current" (in force on $asOf), "upcoming" (starts later) or "past".
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function history(EmployeeInformation $employee, string $asOf): Collection
    {
        $rows = $employee->relationLoaded('employmentDetails')
            ? $employee->employmentDetails
            : $employee->employmentDetails()->get();

        $inForce = $this->rateInForce($employee, $asOf);

        return $rows
            ->sort(fn (EmploymentDetail $a, EmploymentDetail $b) => [$b->date_effective->toDateString(), $b->id]
                <=> [$a->date_effective->toDateString(), $a->id])
            ->map(function (EmploymentDetail $row) use ($asOf, $inForce) {
                $date = $row->date_effective->toDateString();

                return [
                    'id'             => $row->id,
                    'salary_type'    => $row->salary_type,
                    'basic_salary'   => Money::round($row->basic_salary),
                    'date_effective' => $date,
                    'status'         => $inForce && $inForce->id === $row->id
                        ? 'current'
                        : ($date > $asOf ? 'upcoming' : 'past'),
                ] + $this->rates($row, $date);
            })
            ->values();
    }

    /**
     * Daily and hourly rate of a salary row, from the A1 settings in force on $date.
     * Commission has no fixed rate, so both are null.
     *
     * @return array{daily_rate: ?string, hourly_rate: ?string}
     */
    public function rates(?EmploymentDetail $detail, string $date): array
    {
        if ($detail === null) {
            return ['daily_rate' => null, 'hourly_rate' => null];
        }

        $settings = $this->settingsOn($date);
        $days     = $settings['working_days_divisor'];
        $hours    = $settings['hours_per_day'];
        $salary   = Money::round($detail->basic_salary);

        switch ($detail->salary_type) {
            case 'Monthly':
                $daily  = Money::div(Money::mul($salary, 12), $days);
                $hourly = Money::div($daily, $hours);
                break;

            case 'Daily':
                $daily  = $salary;
                $hourly = Money::div($daily, $hours);
                break;

            case 'Hour':
                $hourly = $salary;
                $daily  = Money::mul($hourly, $hours);
                break;

            default: // Commission
                return ['daily_rate' => null, 'hourly_rate' => null];
        }

        return ['daily_rate' => $daily, 'hourly_rate' => $hourly];
    }

    /** The A1 settings the rates were worked out with, for showing next to them. */
    public function ratesBasis(string $date): array
    {
        $settings = $this->settingsOn($date);

        return [
            'working_days_divisor' => $settings['working_days_divisor'],
            'hours_per_day'        => $settings['hours_per_day'],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Completeness check
    |--------------------------------------------------------------------------
    */

    /**
     * What is still missing before payroll can run for this employee.
     * The employee should be loaded with employmentDetails (see rateInForce).
     *
     * @return array<int, array{code: string, message: string}>
     */
    public function completeness(
        EmployeeInformation $employee,
        EmployeePayProfile $profile,
        bool $hasSchedule,
        string $asOf,
    ): array {
        $issues = [];
        $add    = function (string $code, string $message) use (&$issues) {
            $issues[] = ['code' => $code, 'message' => $message];
        };

        $rate = $this->rateInForce($employee, $asOf);

        if ($rate === null) {
            $add('salary', 'No salary is set. Ask HR or Admin to enter it in the employee profile.');
        } elseif ($rate->salary_type !== 'Commission' && Money::isZero($rate->basic_salary)) {
            $add('salary', 'The basic salary is zero. Ask HR or Admin to correct it in the employee profile.');
        }

        if ($profile->sss_applicable && $this->blank($employee->sss_no)) {
            $add('sss_no', 'SSS number is missing.');
        }

        if ($profile->philhealth_applicable && $this->blank($employee->philhealth_no)) {
            $add('philhealth_no', 'PhilHealth number is missing.');
        }

        if ($profile->pagibig_applicable && $this->blank($employee->pagibig_no)) {
            $add('pagibig_no', 'Pag-IBIG number is missing.');
        }

        if ($profile->tax_setting === EmployeePayProfile::TAX_WITHHOLDING && $this->blank($employee->tin_no)) {
            $add('tin_no', 'TIN is missing.');
        }

        if (! $hasSchedule) {
            $add('schedule', 'No work schedule is assigned. Assign one in Scheduling.');
        }

        if ($profile->isBank()) {
            if ($this->blank($profile->bank_name)) {
                $add('bank_name', 'Bank name is missing.');
            }

            if (! $profile->hasAccountNumber()) {
                $add('account_number', 'Bank account number is missing.');
            }
        }

        return $issues;
    }

    /**
     * The ids of the employees (out of $employeeIds) that have at least one schedule row.
     *
     * @param  array<int, int>  $employeeIds
     * @return array<int, int> employee_id => employee_id
     */
    public function scheduledEmployeeIds(array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }

        return EmployeeSchedule::query()
            ->whereIn('employee_id', $employeeIds)
            ->distinct()
            ->pluck('employee_id', 'employee_id')
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    private function newDefault(EmployeeInformation $employee): EmployeePayProfile
    {
        $profile = new EmployeePayProfile(['employee_id' => $employee->id]);

        // Start from the company pay frequency in force today (Payroll Settings, A1)
        $profile->pay_frequency = (string) $this->settings->valueOn('pay_frequency', Carbon::today());

        return $profile;
    }

    /** @return array<string, mixed> */
    private function settingsOn(string $date): array
    {
        return $this->settingsByDate[$date] ??= $this->settings->allOn($date);
    }

    /**
     * The profile fields that are written to the audit log.
     *
     * @return array<string, mixed>
     */
    private function auditable(EmployeePayProfile $profile): array
    {
        return [
            'pay_frequency'         => $profile->pay_frequency,
            'payment_method'        => $profile->payment_method,
            'bank_name'             => $profile->bank_name,
            'account_number'        => $profile->hasAccountNumber() ? 'set' : null,
            'tax_setting'           => $profile->tax_setting,
            'sss_applicable'        => (bool) $profile->sss_applicable,
            'philhealth_applicable' => (bool) $profile->philhealth_applicable,
            'pagibig_applicable'    => (bool) $profile->pagibig_applicable,
            'separation_date'       => $profile->separation_date?->toDateString(),
        ];
    }

    private function clean(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function blank(mixed $value): bool
    {
        return trim((string) $value) === '';
    }
}