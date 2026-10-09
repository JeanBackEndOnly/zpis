<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A schedule request for one department / unit section and period.
 * Flow: Draft -> Submitted -> Approved or Rejected (with a remark). Only Approved is official.
 */
class ScheduleBatch extends Model
{
    public const STATUS_DRAFT     = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_APPROVED  = 'approved';
    public const STATUS_REJECTED  = 'rejected';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
    ];

    protected $table = 'schedule_batches';

    protected $fillable = [
        'department_id',
        'unit_section_id',
        'period_start',
        'period_end',
        'status',
        'created_by',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'review_remark',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d',
            'period_end'   => 'date:Y-m-d',
            'submitted_at' => 'datetime',
            'reviewed_at'  => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function unit_section(): BelongsTo
    {
        return $this->belongsTo(UnitSection::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function employee_schedules(): HasMany
    {
        return $this->hasMany(EmployeeSchedule::class, 'schedule_batch_id');
    }
}