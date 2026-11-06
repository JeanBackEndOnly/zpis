<?php

namespace App\Models;

use App\Support\SensitiveData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeInformation extends Model
{
    use SoftDeletes;
    // Edit this list to match your HR policy
    public const EMPLOYMENT_STATUSES = ['Regular', 'Probationary', 'Contractual', 'Casual', 'Part-time'];

    protected $table = 'employee_information';

    protected $fillable = [
        'user_id',
        'department_id',
        'unit_section_id',
        'position_id',
        'employment_id',
        'employment_status',
        'date_hired',
        'sss_no',
        'philhealth_no',
        'pagibig_no',
        'tin_no',
        'houseBlock',
        'street',
        'subdivision',
        'barangay',
        'city_muntinlupa',
        'province',
        'zip_code',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_number',
    ];

    /**
     * Step X3: the government ID numbers are encrypted in the database and never leave in a JSON response by
     * accident. A controller that really needs one (the signed-in person's OWN employment screen, or a payroll
     * report that must print it) reads the attribute by name; every other screen shows maskedGovernmentId().
     */
    protected $hidden = ['sss_no', 'philhealth_no', 'pagibig_no', 'tin_no'];

    protected function casts(): array
    {
        return [
            'sss_no'        => 'encrypted',
            'philhealth_no' => 'encrypted',
            'pagibig_no'    => 'encrypted',
            'tin_no'        => 'encrypted',
        ];
    }

    /** "33-1234567-8" -> "••••••••67-8". Only the last four characters are shown. */
    public function maskedGovernmentId(string $column): ?string
    {
        return in_array($column, SensitiveData::GOVERNMENT_ID_COLUMNS, true)
            ? SensitiveData::mask($this->getAttribute($column))
            : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function unit_section(): BelongsTo
    {
        return $this->belongsTo(UnitSection::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    // Full salary history
    public function employmentDetails(): HasMany
    {
        return $this->hasMany(EmploymentDetail::class, 'employee_id');
    }

    // The salary record that is active right now
    public function currentEmploymentDetail(): HasOne
    {
        return $this->hasOne(EmploymentDetail::class, 'employee_id')->where('is_current', true);
    }

    // How this employee is paid: pay frequency, payment method, bank, tax setting (payroll step P1)
    public function payProfile(): HasOne
    {
        return $this->hasOne(EmployeePayProfile::class, 'employee_id');
    }

    public function leaveCredits(): HasMany
    {
        return $this->hasMany(LeaveCredit::class, 'employee_id');
    }

        // 201 file documents kept for this employee
    public function personnel_files(): HasMany
    {
        return $this->hasMany(Personnel201File::class, 'employee_id');
    }

    // Leave requests filed by this employee
    public function leaveDetails(): HasMany
    {
        return $this->hasMany(LeaveDetail::class, 'employee_id');
    }
}