<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one employee's attendance means for pay in one payroll period (step P3). */
class PayrollAttendanceSummary extends Model
{
    protected $table = 'payroll_attendance_summaries';

    protected $fillable = [
        'employee_id',
        'payroll_period_id',
        'scheduled_days',
        'present_days',
        'absent_days',
        'paid_leave_days',
        'unpaid_leave_days',
        'regular_minutes',
        'late_minutes',
        'undertime_minutes',
        'regular_holiday_days',
        'special_holiday_days',
        'regular_holiday_minutes',
        'special_holiday_minutes',
        'rest_day_minutes',
        'night_minutes',
        'overtime_minutes',
        'computed_at',
        'computed_by',
    ];

    /** The number columns, in the order the screen shows them. */
    public const NUMBERS = [
        'scheduled_days', 'present_days', 'absent_days', 'paid_leave_days', 'unpaid_leave_days',
        'regular_minutes', 'late_minutes', 'undertime_minutes',
        'regular_holiday_days', 'special_holiday_days', 'regular_holiday_minutes', 'special_holiday_minutes',
        'rest_day_minutes', 'night_minutes', 'overtime_minutes',
    ];

    protected function casts(): array
    {
        return array_fill_keys(self::NUMBERS, 'integer') + ['computed_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }
}