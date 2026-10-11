<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\EmploymentDetail;
use App\Models\LeaveCredit;
use App\Models\LeaveDetail;
use App\Models\Position;
use App\Models\UnitSection;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    // Yearly leave days given to every sample employee ("others" leave has no credits)
    private const LEAVE_ALLOWANCE = [
        'vacation' => 15,
        'sick'     => 15,
        'special'  => 5,
        'others'   => 0,
    ];

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // This seeder creates SAMPLE accounts and data. Never put them on a live system.
        if (app()->environment('production') && ! env('SEED_ALLOW_PRODUCTION', false)) {
            $this->command?->error('Refusing to seed sample accounts in production. Set SEED_ALLOW_PRODUCTION=true only if you really mean it.');

            return;
        }

        $this->seedAccounts();
        $this->seedOrganization();
        $this->seedEmployees();
        $this->seedLeaveRequests();
        $this->seedLeaveCredits();
    }

    /**
     * Password for the sample accounts: SEED_DEFAULT_PASSWORD from .env if set,
     * otherwise a random one that is printed once in the console.
     * It is only applied when an account is first created, so re-running the
     * seeder never resets a password that someone has already changed.
     */
    private function seedPassword(): string
    {
        static $password = null;

        if ($password === null) {
            $password = (string) env('SEED_DEFAULT_PASSWORD', '');

            if (strlen($password) < 12) {
                $password = Str::random(20);
                $this->command?->warn('Sample account password (shown once, change it after first login): ' . $password);
            }
        }

        return $password;
    }

    /** Create the account if it is missing; update everything except the password if it exists. */
    private function seedUser(array $account): void
    {
        $user = User::firstOrNew(['email' => $account['email']]);

        $user->fill([
            'first_name' => $account['first_name'],
            'last_name'  => $account['last_name'],
            'user_role'  => $account['user_role'],
            'status'     => $account['status'] ?? User::STATUS_ACTIVE,
        ]);

        if (! $user->exists) {
            $user->password = $this->seedPassword();
        }

        $user->save();
    }

    private function seedAccounts(): void
    {
        $accounts = [
            ['email' => 'admin@example.com',    'user_role' => User::ROLE_ADMIN,    'first_name' => 'System',  'last_name' => 'Admin'],
            ['email' => 'hr@example.com',       'user_role' => User::ROLE_HR,       'first_name' => 'Hannah',  'last_name' => 'Reyes'],
            ['email' => 'payroll@example.com',  'user_role' => User::ROLE_PAYROLL,  'first_name' => 'Paolo',   'last_name' => 'Santos'],
            ['email' => 'head@example.com',     'user_role' => User::ROLE_HEAD,     'first_name' => 'Henry',   'last_name' => 'Cruz'],
            ['email' => 'employee@example.com', 'user_role' => User::ROLE_EMPLOYEE, 'first_name' => 'Emma',    'last_name' => 'Garcia'],

            // Optional: accounts to test the login status check
            ['email' => 'deactivated@example.com', 'user_role' => User::ROLE_EMPLOYEE, 'first_name' => 'Dina', 'last_name' => 'Lopez',
             'status' => User::STATUS_DEACTIVATED],
            ['email' => 'inactive@example.com',    'user_role' => User::ROLE_EMPLOYEE, 'first_name' => 'Ian',  'last_name' => 'Mendoza',
             'status' => User::STATUS_INACTIVE],
        ];

        foreach ($accounts as $account) {
            $this->seedUser($account);
        }
    }

    /**
     * Departments, unit sections and positions that the sample employees belong to.
     */
    private function seedOrganization(): void
    {
        $organization = [
            [
                'code'      => 'HR',
                'name'      => 'Human Resources',
                // The HR department has no unit sections
                'units'     => [],
                // Units from earlier seeds that must not exist for this department
                'remove_units' => ['HR-REC', 'HR-BEN', 'HR-MIS'],
                'positions' => ['HR Officer', 'System Administrator'],
            ],
            [
                'code'      => 'FIN',
                'name'      => 'Finance',
                'units'     => [['FIN-PAY', 'Payroll Unit']],
                'positions' => ['Payroll Officer', 'Accountant'],
            ],
            [
                'code'      => 'HOS',
                'name'      => 'Hospital',
                'units'     => [['HOS-PED', 'Pediatrics Ward'], ['HOS-ER', 'Emergency Unit']],
                'positions' => ['Department Head', 'Staff Nurse', 'Midwife'],
            ],
        ];

        foreach ($organization as $item) {
            $department = Department::firstOrCreate(
                ['department_code' => $item['code']],
                ['department_name' => $item['name']]
            );

            foreach ($item['units'] as [$code, $name]) {
                // withTrashed: if a unit was archived, bring it back instead of creating a duplicate
                $unit = UnitSection::withTrashed()->firstOrCreate(
                    ['department_id' => $department->id, 'unit_section_code' => $code],
                    ['unit_section_name' => $name]
                );

                if ($unit->trashed()) {
                    $unit->restore();
                }
            }

            // Archive leftover units (employees are set to no unit in seedEmployees)
            foreach ($item['remove_units'] ?? [] as $code) {
                UnitSection::where('department_id', $department->id)
                    ->where('unit_section_code', $code)
                    ->get()
                    ->each(function (UnitSection $unit) {
                        EmployeeInformation::where('unit_section_id', $unit->id)->update(['unit_section_id' => null]);
                        $unit->delete();
                    });
            }

            foreach ($item['positions'] as $title) {
                Position::firstOrCreate([
                    'department_id'  => $department->id,
                    'position_title' => $title,
                ]);
            }
        }
    }

    /**
     * Employment Details (employee_information + current salary) for the five role accounts.
     * Leave requests need this, because they belong to an employee record.
     */
    private function seedEmployees(): void
    {
        $staff = [
            'admin@example.com'    => ['EMP-0001', 'HR',  null,      'System Administrator', '2022-01-10', 45000],
            'hr@example.com'       => ['EMP-0002', 'HR',  null,      'HR Officer',           '2022-03-14', 38000],
            'payroll@example.com'  => ['EMP-0003', 'FIN', 'FIN-PAY', 'Payroll Officer',      '2022-06-01', 36000],
            'head@example.com'     => ['EMP-0004', 'HOS', 'HOS-PED', 'Department Head',      '2021-08-23', 65000],
            'employee@example.com' => ['EMP-0005', 'HOS', 'HOS-PED', 'Staff Nurse',          '2023-02-06', 28000],
        ];

        foreach ($staff as $email => [$employmentId, $deptCode, $unitCode, $positionTitle, $hired, $salary]) {
            $user = User::where('email', $email)->firstOrFail();
            $department = Department::where('department_code', $deptCode)->firstOrFail();
            // A department without unit sections (like HR) leaves the unit empty
            $unit = $unitCode
                ? UnitSection::where('department_id', $department->id)->where('unit_section_code', $unitCode)->firstOrFail()
                : null;
            $position = Position::where('department_id', $department->id)->where('position_title', $positionTitle)->firstOrFail();

            $employee = EmployeeInformation::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'department_id'     => $department->id,
                    'unit_section_id'   => $unit?->id,
                    'position_id'       => $position->id,
                    'employment_id'     => $employmentId,
                    'employment_status' => 'Regular',
                    'date_hired'        => $hired,
                ]
            );

            EmploymentDetail::updateOrCreate(
                ['employee_id' => $employee->id, 'is_current' => true],
                [
                    'basic_salary'   => $salary,
                    'salary_type'    => 'Monthly',
                    'date_effective' => $hired,
                ]
            );
        }
    }

    /**
     * Sample leave requests in every status (pending, approved, disapproved)
     * and every type. Dates are relative to today, so they always look current.
     * Skipped when leave requests already exist, so re-running the seeder does not duplicate them.
     */
    private function seedLeaveRequests(): void
    {
        if (LeaveDetail::query()->exists()) {
            return;
        }

        // 'from' / 'to' = days from today (negative = in the past), 'requested' = when it was filed
        $samples = [
            // Emma Garcia (Staff Nurse)
            [
                'email' => 'employee@example.com', 'type' => LeaveDetail::TYPE_VACATION, 'others' => null,
                'purpose' => 'Family trip to Dapitan', 'from' => 14, 'to' => 16, 'requested' => -1,
                'contact' => '0917 123 4567', 'section_head' => 'Nurse Supervisor Lim', 'department_head' => 'Henry Cruz',
                'status' => LeaveDetail::STATUS_PENDING,
            ],
            [
                'email' => 'employee@example.com', 'type' => LeaveDetail::TYPE_SICK, 'others' => null,
                'purpose' => 'Flu and fever', 'from' => -20, 'to' => -19, 'requested' => -21,
                'contact' => '0917 123 4567', 'section_head' => 'Nurse Supervisor Lim', 'department_head' => 'Henry Cruz',
                'status' => LeaveDetail::STATUS_APPROVED,
            ],
            [
                'email' => 'employee@example.com', 'type' => LeaveDetail::TYPE_SPECIAL, 'others' => null,
                'purpose' => 'Birthday celebration', 'from' => 30, 'to' => 30, 'requested' => -3,
                'contact' => '0917 123 4567', 'section_head' => null, 'department_head' => null,
                'status' => LeaveDetail::STATUS_DISAPPROVED,
            ],

            // Henry Cruz (Department Head)
            [
                'email' => 'head@example.com', 'type' => LeaveDetail::TYPE_VACATION, 'others' => null,
                'purpose' => 'Annual vacation', 'from' => -45, 'to' => -41, 'requested' => -60,
                'contact' => '0918 222 3344', 'section_head' => null, 'department_head' => null,
                'status' => LeaveDetail::STATUS_APPROVED,
            ],
            [
                'email' => 'head@example.com', 'type' => LeaveDetail::TYPE_OTHERS, 'others' => 'Paternity Leave',
                'purpose' => 'Birth of my child', 'from' => 7, 'to' => 13, 'requested' => -2,
                'contact' => '0918 222 3344', 'section_head' => null, 'department_head' => null,
                'status' => LeaveDetail::STATUS_PENDING,
            ],

            // Paolo Santos (Payroll Officer)
            [
                'email' => 'payroll@example.com', 'type' => LeaveDetail::TYPE_SICK, 'others' => null,
                'purpose' => 'Medical check-up', 'from' => 3, 'to' => 3, 'requested' => 0,
                'contact' => '0919 555 6677', 'section_head' => 'Finance Supervisor Tan', 'department_head' => null,
                'status' => LeaveDetail::STATUS_PENDING,
            ],
            [
                'email' => 'payroll@example.com', 'type' => LeaveDetail::TYPE_VACATION, 'others' => null,
                'purpose' => 'Fiesta break', 'from' => -10, 'to' => -9, 'requested' => -18,
                'contact' => '0919 555 6677', 'section_head' => 'Finance Supervisor Tan', 'department_head' => null,
                'status' => LeaveDetail::STATUS_APPROVED,
            ],

            // Hannah Reyes (HR Officer)
            [
                'email' => 'hr@example.com', 'type' => LeaveDetail::TYPE_SPECIAL, 'others' => null,
                'purpose' => 'Graduation of my sister', 'from' => -5, 'to' => -5, 'requested' => -12,
                'contact' => '0920 888 9900', 'section_head' => null, 'department_head' => null,
                'status' => LeaveDetail::STATUS_APPROVED,
            ],
            [
                'email' => 'hr@example.com', 'type' => LeaveDetail::TYPE_VACATION, 'others' => null,
                'purpose' => 'Out of town trip', 'from' => 20, 'to' => 21, 'requested' => -4,
                'contact' => '0920 888 9900', 'section_head' => null, 'department_head' => null,
                'status' => LeaveDetail::STATUS_DISAPPROVED,
            ],

            // System Admin
            [
                'email' => 'admin@example.com', 'type' => LeaveDetail::TYPE_VACATION, 'others' => null,
                'purpose' => 'Rest and recreation', 'from' => 25, 'to' => 26, 'requested' => -1,
                'contact' => '0921 100 2000', 'section_head' => null, 'department_head' => null,
                'status' => LeaveDetail::STATUS_PENDING,
            ],
        ];

        foreach ($samples as $sample) {
            $employee = EmployeeInformation::whereHas('user', function ($query) use ($sample) {
                $query->where('email', $sample['email']);
            })->firstOrFail();

            // One date for each day from "from" to "to"
            $dates = [];
            for ($offset = $sample['from']; $offset <= $sample['to']; $offset++) {
                $dates[] = ['leave_date' => today()->addDays($offset)->toDateString()];
            }

            $leave = LeaveDetail::create([
                'employee_id'     => $employee->id,
                'leave_type'      => $sample['type'],
                'others_specify'  => $sample['others'],
                'purpose'         => $sample['purpose'],
                'number_of_days'  => count($dates),
                'contact'         => $sample['contact'],
                'section_head'    => $sample['section_head'],
                'department_head' => $sample['department_head'],
                'request_date'    => today()->addDays($sample['requested'])->toDateString(),
                'leave_status'    => $sample['status'],
            ]);

            $leave->leave_dates()->createMany($dates);
        }
    }

    /**
     * Leave credits for every employee: the yearly allowance minus the days of
     * approved leave requests, so the numbers match the sample requests.
     */
    private function seedLeaveCredits(): void
    {
        foreach (EmployeeInformation::all() as $employee) {
            $approved = LeaveDetail::query()
                ->where('employee_id', $employee->id)
                ->where('leave_status', LeaveDetail::STATUS_APPROVED)
                ->get()
                ->groupBy(fn ($leave) => $leave->creditType() ?? 'none'); // "others" leave has no credit type

            foreach (LeaveCredit::TYPES as $type) {
                $used = (float) $approved->get($type, collect())->sum('number_of_days');

                LeaveCredit::updateOrCreate(
                    ['employee_id' => $employee->id, 'leave_type' => $type],
                    [
                        'used'      => $used,
                        'remaining' => max(0, self::LEAVE_ALLOWANCE[$type] - $used),
                    ]
                );
            }
        }
    }
}