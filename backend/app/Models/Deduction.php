<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A deduction or loan of one employee (step P4).
 *  - A type with a balance (loan, cash advance): total in installments, the balance runs down to zero.
 *  - A type without a balance: the same amount every period until cancelled.
 * Never deleted: the ledger (deduction_payments) must stay complete.
 */
class Deduction extends Model
{
    public const STATUS_ACTIVE    = 'active';
    public const STATUS_PAUSED    = 'paused';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_PAUSED,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'deductions';

    protected $attributes = ['status' => self::STATUS_ACTIVE];

    protected $fillable = [
        'employee_id',
        'deduction_type_id',
        'start_period_id',
        'total_amount',
        'installments',
        'monthly_amortization',
        'remaining_balance',
        'status',
        'reference_no',
        'created_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'total_amount'         => 'decimal:2',
            'installments'         => 'integer',
            'monthly_amortization' => 'decimal:2',
            'remaining_balance'    => 'decimal:2',
            'cancelled_at'         => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id');
    }

    public function deduction_type(): BelongsTo
    {
        return $this->belongsTo(DeductionType::class, 'deduction_type_id');
    }

    public function startPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'start_period_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DeductionPayment::class, 'deduction_id')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    // Loans and cash advances have a balance that runs down; other deductions repeat until cancelled
    public function hasBalance(): bool
    {
        return $this->deduction_type
            ? (bool) $this->deduction_type->has_balance
            : $this->total_amount !== null;
    }
}