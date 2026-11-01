<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a payroll result (step P5). The payslip is built from these lines. */
class PayrollDetailItem extends Model
{
    public const TYPE_EARNING      = 'earning';
    public const TYPE_OVERTIME     = 'overtime';
    public const TYPE_DEDUCTION    = 'deduction';
    public const TYPE_CONTRIBUTION = 'contribution';
    public const TYPE_TAX          = 'tax';
    public const TYPE_ADJUSTMENT   = 'adjustment';

    public const DIR_EARNING   = 'earning';
    public const DIR_DEDUCTION = 'deduction';
    public const DIR_EMPLOYER  = 'employer';

    protected $table = 'payroll_detail_items';

    protected $fillable = [
        'payroll_detail_id',
        'sort',
        'line_type',
        'direction',
        'code',
        'description',
        'quantity',
        'rate',
        'amount',
        'taxable',
        'deduction_id',
        'adjustment_id',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'rate'     => 'decimal:4',
            'amount'   => 'decimal:2',
            'taxable'  => 'boolean',
            'meta'     => 'array',
        ];
    }

    public function detail(): BelongsTo
    {
        return $this->belongsTo(PayrollDetail::class, 'payroll_detail_id');
    }
}