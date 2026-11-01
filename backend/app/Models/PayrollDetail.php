<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One employee's pay result for one payroll period (one row per employee per period).
 * The line items (each earning, deduction, contribution, tax) are in payroll_detail_items (step P5).
 *
 * "snapshot" keeps the rates and rules used, so a later change to a rate,
 * a table or attendance never alters a result that was already computed.
 */
class PayrollDetail extends Model
{
    public const STATUS_DRAFT    = 'Draft';
    public const STATUS_COMPUTED = 'Computed';
    public const STATUS_APPROVED = 'Approved';
    public const STATUS_RELEASED = 'Released';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_COMPUTED,
        self::STATUS_APPROVED,
        self::STATUS_RELEASED,
    ];

    protected $table = 'payroll_details';

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
        'held'   => false,
    ];

    protected $fillable = [
        'employee_id',
        'payroll_period_id',
        'status',
        'held',
        'hold_reason',
        'snapshot',
        'salary_type',
        'basic_pay',
        'overtime_pay',
        'total_earnings',
        'total_deductions',
        'gross_pay',
        'sss',
        'philhealth',
        'pagibig',
        'tax_deduction',
        'net_pay',
        'employer_sss',
        'employer_philhealth',
        'employer_pagibig',
        'carried_over_deduction',
        'computed_by',
        'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'held'                   => 'boolean',
            'snapshot'               => 'array',
            'basic_pay'              => 'decimal:2',
            'overtime_pay'           => 'decimal:2',
            'total_earnings'         => 'decimal:2',
            'total_deductions'       => 'decimal:2',
            'gross_pay'              => 'decimal:2',
            'sss'                    => 'decimal:2',
            'philhealth'             => 'decimal:2',
            'pagibig'                => 'decimal:2',
            'tax_deduction'          => 'decimal:2',
            'net_pay'                => 'decimal:2',
            'employer_sss'           => 'decimal:2',
            'employer_philhealth'    => 'decimal:2',
            'employer_pagibig'       => 'decimal:2',
            'carried_over_deduction' => 'decimal:2',
            'computed_at'            => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function computedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'computed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollDetailItem::class, 'payroll_detail_id')->orderBy('sort');
    }

    // A held employee is left out of the release until Payroll lifts the hold
    public function isHeld(): bool
    {
        return (bool) $this->held;
    }

    // Net pay is never below zero: a deduction that does not fit is carried over instead
    public function hasNegativeNet(): bool
    {
        return (float) $this->net_pay < 0;
    }
}