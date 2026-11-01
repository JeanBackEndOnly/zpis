<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A one-time earning, correction or deduction of one employee in one payroll period (step P4). */
class PayrollAdjustment extends Model
{
    public const KIND_EARNING   = 'earning';
    public const KIND_DEDUCTION = 'deduction';
    public const KINDS = [self::KIND_EARNING, self::KIND_DEDUCTION];

    public const STATUS_ACTIVE    = 'active';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REVERSED  = 'reversed';
    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_CANCELLED, self::STATUS_REVERSED];

    protected $table = 'payroll_adjustments';

    protected $attributes = ['status' => self::STATUS_ACTIVE];

    protected $fillable = [
        'employee_id',
        'payroll_period_id',
        'kind',
        'earning_type_id',
        'deduction_type_id',
        'amount',
        'reason',
        'status',
        'reverses_id',
        'created_by',
        'approved_by',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function earningType(): BelongsTo
    {
        return $this->belongsTo(EarningType::class, 'earning_type_id');
    }

    public function deductionType(): BelongsTo
    {
        return $this->belongsTo(DeductionType::class, 'deduction_type_id');
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    // A reversal is the row that undoes another one (opposite sign)
    public function isReversal(): bool
    {
        return $this->reverses_id !== null;
    }
}