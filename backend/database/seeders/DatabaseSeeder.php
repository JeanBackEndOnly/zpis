<?php

namespace Database\Seeders;

use App\Models\ContributionTable;
use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\EmployeePayProfile;
use App\Models\EmployeeSchedule;
use App\Models\EmploymentDetail;
use App\Models\Holiday;
use App\Models\LeaveCredit;
use App\Models\LeaveDetail;
use App\Models\Attendance;
use App\Models\PayrollPeriod;
use App\Models\ScheduleTemplate;
use App\Models\TaxTable;
use App\Models\Position;
use App\Models\UnitSection;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

        // Everything below is what a payroll run needs
        $this->seedPayrollTables();
        $this->seedHolidays();
        $this->seedPayProfiles();
        $this->seedSchedules();
        $this->seedAttendance();
        $this->seedPayrollPeriods();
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
            'first_name'   => $account['first_name'],
            'middle_name'  => $account['middle_name'] ?? null,
            'last_name'    => $account['last_name'],
            'contact'      => $account['contact'] ?? null,
            'sex'          => $account['sex'] ?? null,
            'civil_status' => $account['civil_status'] ?? null,
            'citizenship'  => 'Filipino',
            'religion'     => $account['religion'] ?? 'Roman Catholic',
            'birthday'     => $account['birthday'] ?? null,
            'birthPlace'   => $account['birthPlace'] ?? 'Muntinlupa City',
            'user_role'    => $account['user_role'],
            'status'       => $account['status'] ?? User::STATUS_ACTIVE,
        ]);

        if (! $user->exists) {
            $user->password = $this->seedPassword();
        }

        $user->save();
    }

    private function seedAccounts(): void
    {
        $accounts = [
            ['email' => 'admin@example.com',    'user_role' => User::ROLE_ADMIN,    'first_name' => 'System', 'middle_name' => 'Dela', 'last_name' => 'Admin',
             'contact' => '0917 100 0001', 'sex' => 'male',   'civil_status' => 'Married', 'birthday' => '1985-04-12'],
            ['email' => 'hr@example.com',       'user_role' => User::ROLE_HR,       'first_name' => 'Hannah', 'middle_name' => 'Villanueva', 'last_name' => 'Reyes',
             'contact' => '0917 100 0002', 'sex' => 'female', 'civil_status' => 'Single',  'birthday' => '1990-09-23'],
            ['email' => 'payroll@example.com',  'user_role' => User::ROLE_PAYROLL,  'first_name' => 'Paolo',  'middle_name' => 'Aquino', 'last_name' => 'Santos',
             'contact' => '0917 100 0003', 'sex' => 'male',   'civil_status' => 'Married', 'birthday' => '1988-01-30'],
            ['email' => 'head@example.com',     'user_role' => User::ROLE_HEAD,     'first_name' => 'Henry',  'middle_name' => 'Bautista', 'last_name' => 'Cruz',
             'contact' => '0917 100 0004', 'sex' => 'male',   'civil_status' => 'Married', 'birthday' => '1982-11-05'],
            ['email' => 'employee@example.com', 'user_role' => User::ROLE_EMPLOYEE, 'first_name' => 'Emma',   'middle_name' => 'Santiago', 'last_name' => 'Garcia',
             'contact' => '0917 100 0005', 'sex' => 'female', 'civil_status' => 'Single',  'birthday' => '1996-06-18'],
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

        // Sample (fake) government IDs, address and emergency contact: payroll needs every ID that applies
        $details = [
            'admin@example.com' => [
                'sss_no' => '34-1000001-1', 'philhealth_no' => '12-100000001-1', 'pagibig_no' => '1210-0000-0001', 'tin_no' => '100-000-001-000',
                'houseBlock' => 'Blk 1 Lot 1', 'street' => 'Mabini Street', 'subdivision' => 'Sunrise Homes', 'barangay' => 'Putatan',
                'emergency_contact_name' => 'Maria Admin', 'emergency_contact_relationship' => 'Spouse', 'emergency_contact_number' => '0917 200 0001',
            ],
            'hr@example.com' => [
                'sss_no' => '34-1000002-2', 'philhealth_no' => '12-100000002-2', 'pagibig_no' => '1210-0000-0002', 'tin_no' => '100-000-002-000',
                'houseBlock' => 'Blk 2 Lot 5', 'street' => 'Rizal Avenue', 'subdivision' => 'Villa Verde', 'barangay' => 'Tunasan',
                'emergency_contact_name' => 'Elena Reyes', 'emergency_contact_relationship' => 'Mother', 'emergency_contact_number' => '0917 200 0002',
            ],
            'payroll@example.com' => [
                'sss_no' => '34-1000003-3', 'philhealth_no' => '12-100000003-3', 'pagibig_no' => '1210-0000-0003', 'tin_no' => '100-000-003-000',
                'houseBlock' => 'Blk 7 Lot 3', 'street' => 'Bonifacio Street', 'subdivision' => 'Southville', 'barangay' => 'Poblacion',
                'emergency_contact_name' => 'Lara Santos', 'emergency_contact_relationship' => 'Spouse', 'emergency_contact_number' => '0917 200 0003',
            ],
            'head@example.com' => [
                'sss_no' => '34-1000004-4', 'philhealth_no' => '12-100000004-4', 'pagibig_no' => '1210-0000-0004', 'tin_no' => '100-000-004-000',
                'houseBlock' => 'Blk 4 Lot 9', 'street' => 'Quezon Avenue', 'subdivision' => 'Greenfields', 'barangay' => 'Alabang',
                'emergency_contact_name' => 'Grace Cruz', 'emergency_contact_relationship' => 'Spouse', 'emergency_contact_number' => '0917 200 0004',
            ],
            'employee@example.com' => [
                'sss_no' => '34-1000005-5', 'philhealth_no' => '12-100000005-5', 'pagibig_no' => '1210-0000-0005', 'tin_no' => '100-000-005-000',
                'houseBlock' => 'Blk 9 Lot 2', 'street' => 'Luna Street', 'subdivision' => 'Lakeview', 'barangay' => 'Bayanan',
                'emergency_contact_name' => 'Rosa Garcia', 'emergency_contact_relationship' => 'Mother', 'emergency_contact_number' => '0917 200 0005',
            ],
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
                    'city_muntinlupa'   => 'Muntinlupa City',
                    'province'          => 'Metro Manila',
                    'zip_code'          => '1770',
                ] + $details[$email]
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

    /* ------------------------------------------------------------------
     | Payroll data: tables, holidays, pay profiles, schedules, attendance
     | ------------------------------------------------------------------ */

    /** Tax and SSS / PhilHealth / Pag-IBIG brackets. Only filled when the table is empty, so Admin edits are never overwritten. */
    private function seedPayrollTables(): void
    {
        $from = '2025-01-01';
        $now  = now();

        if (! ContributionTable::query()->exists()) {
            $rows = [];
            $add = function (string $agency, $min, $max, string $type, $emp, $er) use (&$rows, $from, $now) {
                $rows[] = [
                    'agency' => $agency, 'bracket_min' => $min, 'bracket_max' => $max, 'calc_type' => $type,
                    'employee_share' => $emp, 'employer_share' => $er,
                    'effective_from' => $from, 'created_at' => $now, 'updated_at' => $now,
                ];
            };

            // SSS: 15% of the monthly salary credit (employee 5%, employer 10%), credit from 5,000 to 35,000 in steps of 500
            for ($msc = 5000; $msc <= 35000; $msc += 500) {
                $min = $msc === 5000 ? 0 : $msc - 250;
                $max = $msc === 35000 ? null : $msc + 250;
                $add(ContributionTable::AGENCY_SSS, $min, $max, ContributionTable::CALC_FIXED, $msc * 0.05, $msc * 0.10);
            }

            // PhilHealth: 5% premium split equally, salary floor 10,000 and ceiling 100,000
            $add(ContributionTable::AGENCY_PHILHEALTH, 0, 10000, ContributionTable::CALC_FIXED, 250, 250);
            $add(ContributionTable::AGENCY_PHILHEALTH, 10000, 100000, ContributionTable::CALC_RATE, 2.5, 2.5);
            $add(ContributionTable::AGENCY_PHILHEALTH, 100000, null, ContributionTable::CALC_FIXED, 2500, 2500);

            // Pag-IBIG: 1% / 2% up to 1,500, then 2% / 2% of the salary, capped at 10,000 (200 each)
            $add(ContributionTable::AGENCY_PAGIBIG, 0, 1500, ContributionTable::CALC_RATE, 1, 2);
            $add(ContributionTable::AGENCY_PAGIBIG, 1500, 10000, ContributionTable::CALC_RATE, 2, 2);
            $add(ContributionTable::AGENCY_PAGIBIG, 10000, null, ContributionTable::CALC_FIXED, 200, 200);

            DB::table('contribution_tables')->insert($rows);
        }

        if (! TaxTable::query()->exists()) {
            // BIR withholding tax on compensation (TRAIN law): [min, max, base tax, % on excess]
            $brackets = [
                'monthly' => [
                    [0, 20833, 0, 0], [20833, 33333, 0, 15], [33333, 66667, 1875, 20],
                    [66667, 166667, 8541.80, 25], [166667, 666667, 33541.80, 30], [666667, null, 183541.80, 35],
                ],
                'semi_monthly' => [
                    [0, 10417, 0, 0], [10417, 16667, 0, 15], [16667, 33333, 937.50, 20],
                    [33333, 83333, 4270.70, 25], [83333, 333333, 16770.70, 30], [333333, null, 91770.70, 35],
                ],
                'weekly' => [
                    [0, 4808, 0, 0], [4808, 7692, 0, 15], [7692, 15385, 432.69, 20],
                    [15385, 38462, 1971.15, 25], [38462, 153846, 7740.38, 30], [153846, null, 42355.77, 35],
                ],
            ];

            $rows = [];

            foreach ($brackets as $type => $list) {
                foreach ($list as [$min, $max, $base, $rate]) {
                    $rows[] = [
                        'period_type' => $type, 'bracket_min' => $min, 'bracket_max' => $max,
                        'base_tax' => $base, 'rate_on_excess' => $rate,
                        'effective_from' => $from, 'created_at' => $now, 'updated_at' => $now,
                    ];
                }
            }

            DB::table('tax_tables')->insert($rows);
        }
    }

    /** Philippine holidays of the current and previous year, so holiday pay can be tested. */
    private function seedHolidays(): void
    {
        $list = [
            ['01-01', "New Year's Day",       Holiday::TYPE_REGULAR],
            ['04-09', 'Araw ng Kagitingan',   Holiday::TYPE_REGULAR],
            ['05-01', 'Labor Day',            Holiday::TYPE_REGULAR],
            ['06-12', 'Independence Day',     Holiday::TYPE_REGULAR],
            ['08-31', 'National Heroes Day',  Holiday::TYPE_REGULAR],
            ['11-30', 'Bonifacio Day',        Holiday::TYPE_REGULAR],
            ['12-25', 'Christmas Day',        Holiday::TYPE_REGULAR],
            ['12-30', 'Rizal Day',            Holiday::TYPE_REGULAR],
            ['08-21', 'Ninoy Aquino Day',     Holiday::TYPE_SPECIAL_NON_WORKING],
            ['11-01', "All Saints' Day",      Holiday::TYPE_SPECIAL_NON_WORKING],
            ['12-08', 'Immaculate Conception', Holiday::TYPE_SPECIAL_NON_WORKING],
            ['12-24', 'Christmas Eve',        Holiday::TYPE_SPECIAL_NON_WORKING],
            ['12-31', "New Year's Eve",       Holiday::TYPE_SPECIAL_NON_WORKING],
        ];

        foreach ([today()->year - 1, today()->year] as $year) {
            foreach ($list as [$md, $name, $type]) {
                $date = "{$year}-{$md}";

                $exists = DB::table('holidays')->where('holiday_date', $date)->whereNull('department_id')->exists();

                if (! $exists) {
                    DB::table('holidays')->insert([
                        'holiday_date' => $date, 'name' => $name, 'type' => $type, 'year' => $year,
                        'scope' => Holiday::SCOPE_ALL, 'department_id' => null,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    /** How each of the five employees is paid: frequency, method, bank, tax and contributions. */
    private function seedPayProfiles(): void
    {
        $profiles = [
            'admin@example.com'    => [EmployeePayProfile::METHOD_BANK, 'BDO Unibank',   '0011-2233-0001'],
            'hr@example.com'       => [EmployeePayProfile::METHOD_BANK, 'BPI',           '1234-5678-02'],
            'payroll@example.com'  => [EmployeePayProfile::METHOD_BANK, 'Metrobank',     '3001-5500-0003'],
            'head@example.com'     => [EmployeePayProfile::METHOD_BANK, 'Landbank',      '0987-6543-04'],
            'employee@example.com' => [EmployeePayProfile::METHOD_CASH, null,            null],
        ];

        foreach ($profiles as $email => [$method, $bank, $account]) {
            $employee = EmployeeInformation::whereHas('user', fn ($q) => $q->where('email', $email))->firstOrFail();

            EmployeePayProfile::updateOrCreate(
                ['employee_id' => $employee->id],
                [
                    'pay_frequency'         => EmployeePayProfile::FREQUENCY_SEMI_MONTHLY,
                    'payment_method'        => $method,
                    'bank_name'             => $bank,
                    'account_number'        => $account,
                    'tax_setting'           => EmployeePayProfile::TAX_WITHHOLDING,
                    'sss_applicable'        => true,
                    'philhealth_applicable' => true,
                    'pagibig_applicable'    => true,
                    'separation_date'       => null,
                ]
            );
        }
    }

    /** First day of last month up to today: the window the sample schedules and attendance cover. */
    private function payrollWindow(): array
    {
        return [today()->copy()->subMonthNoOverflow()->startOfMonth(), today()->copy()];
    }

    /** Day shift 08:00-17:00, Monday to Friday, for every employee. Saturday and Sunday are rest days (no schedule row). */
    private function seedSchedules(): void
    {
        $template = ScheduleTemplate::firstOrCreate(
            ['schedule_name' => 'Regular Day Shift'],
            ['schedule_from' => '08:00:00', 'schedule_to' => '17:00:00', 'shift' => 'Day']
        );

        [$start, $end] = $this->payrollWindow();

        foreach (EmployeeInformation::all() as $employee) {
            for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
                if ($day->isWeekend()) {
                    continue;
                }

                EmployeeSchedule::firstOrCreate([
                    'employee_id'   => $employee->id,
                    'schedule_date' => $day->toDateString(),
                ], [
                    'schedule_id'    => $template->id,
                    'effective_date' => $day->toDateString(),
                ]);
            }
        }
    }

    /**
     * Daily time records for every scheduled workday before today, with a few late and undertime days
     * so the payroll deductions show. Days with approved leave and holidays are left empty.
     */
    private function seedAttendance(): void
    {
        [$start, $end] = $this->payrollWindow();

        $holidays = DB::table('holidays')->whereBetween('holiday_date', [$start->toDateString(), $end->toDateString()])
            ->pluck('holiday_date')->map(fn ($d) => substr((string) $d, 0, 10))->all();

        foreach (EmployeeInformation::all() as $employee) {
            $leaveDays = DB::table('leave_dates')
                ->join('leave_details', 'leave_details.id', '=', 'leave_dates.leave_id')
                ->where('leave_details.employee_id', $employee->id)
                ->where('leave_details.leave_status', LeaveDetail::STATUS_APPROVED)
                ->pluck('leave_dates.leave_date')->map(fn ($d) => substr((string) $d, 0, 10))->all();

            $n = 0;

            for ($day = $start->copy(); $day->lt($end); $day->addDay()) {
                $date = $day->toDateString();

                if ($day->isWeekend() || in_array($date, $holidays, true) || in_array($date, $leaveDays, true)) {
                    continue;
                }

                $n++;
                $in = '07:55:00'; $out = '17:02:00'; $status = 'present'; $late = 0; $under = 0;

                if ($n % 11 === 0) {            // late: 12 minutes
                    $in = '08:12:00'; $status = 'late'; $late = 12;
                } elseif ($n % 17 === 0) {      // undertime: left 30 minutes early
                    $out = '16:30:00'; $status = 'undertime'; $under = 30;
                }

                Attendance::updateOrCreate(
                    ['employee_id' => $employee->id, 'date' => $date],
                    [
                        'time_in' => $in, 'time_out_am' => '12:00:00', 'time_in_pm' => '13:00:00', 'time_out' => $out,
                        'attendance_status' => $status, 'late_minutes' => $late, 'undertime_minutes' => $under,
                    ]
                );
            }
        }
    }

    /** The semi-monthly cut-offs that have ended, ready to run (status Open). */
    private function seedPayrollPeriods(): void
    {
        [$start] = $this->payrollWindow();

        for ($month = $start->copy(); $month->lte(today()); $month->addMonthNoOverflow()) {
            $cutoffs = [
                [$month->copy()->day(1),  $month->copy()->day(15)],
                [$month->copy()->day(16), $month->copy()->endOfMonth()],
            ];

            foreach ($cutoffs as [$from, $to]) {
                if ($to->gte(today())) {
                    continue; // not finished yet
                }

                $period = PayrollPeriod::firstOrNew([
                    'period_start' => $from->toDateString(),
                    'period_end'   => $to->toDateString(),
                ]);

                if (! $period->exists) {
                    $period->pay_date    = $to->copy()->addDays(5)->toDateString();
                    $period->period_type = PayrollPeriod::TYPE_SEMI_MONTHLY;
                    $period->status      = PayrollPeriod::STATUS_OPEN;
                    $period->save();
                }
            }
        }
    }
}