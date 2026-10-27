<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One day on the holiday calendar. Payroll reads it (through App\Services\Payroll\HolidayCalendar)
 * to decide the day type of an attendance date: regular, special or local holiday pay.
 *
 * "scope" is "all" (department_id is empty) or "department" (only that department).
 * "year" always follows the date: it is filled in when the row is saved.
 */
class Holiday extends Model
{
    public const TYPE_REGULAR             = 'regular';
    public const TYPE_SPECIAL_NON_WORKING = 'special_non_working';
    public const TYPE_SPECIAL_WORKING     = 'special_working';
    public const TYPE_LOCAL               = 'local';

    public const TYPES = [
        self::TYPE_REGULAR,
        self::TYPE_SPECIAL_NON_WORKING,
        self::TYPE_SPECIAL_WORKING,
        self::TYPE_LOCAL,
    ];

    public const TYPE_LABELS = [
        self::TYPE_REGULAR             => 'Regular holiday',
        self::TYPE_SPECIAL_NON_WORKING => 'Special non-working day',
        self::TYPE_SPECIAL_WORKING     => 'Special working day',
        self::TYPE_LOCAL               => 'Local holiday',
    ];

    public const SCOPE_ALL        = 'all';
    public const SCOPE_DEPARTMENT = 'department';

    protected $table = 'holidays';

    protected $fillable = [
        'holiday_date',
        'name',
        'type',
        'scope',
        'department_id',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'holiday_date' => 'date:Y-m-d',
            'year'         => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // The year always follows the date
        static::saving(function (Holiday $holiday) {
            $holiday->year = (int) $holiday->holiday_date->format('Y');

            if ($holiday->scope === self::SCOPE_ALL) {
                $holiday->department_id = null;
            }
        });
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    public function scopeInYear(Builder $query, int $year): Builder
    {
        return $query->where('year', $year);
    }

    // Holidays that count for a department: the ones for everyone and the ones for that department
    public function scopeForDepartment(Builder $query, ?int $departmentId): Builder
    {
        return $query->where(function (Builder $q) use ($departmentId) {
            $q->whereNull('department_id');

            if ($departmentId !== null) {
                $q->orWhere('department_id', $departmentId);
            }
        });
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }
}