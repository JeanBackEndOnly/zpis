<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of the deduction ledger: what was taken in a payroll period and the balance after (step P4). */
class DeductionPayment extends Model
{
    protected $table = 'deduction_payments';

    protected $attributes = ['reversed' => false];

    protected $fillable = [
        'deduction_id',
        'payroll_period_id',
        'amount',
        'balance_after',
        'reversed',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount'        => 'decimal:2',
            'balance_after' => 'decimal:2',
            'reversed'      => 'boolean',
            'reversed_at'   => 'datetime',
        ];
    }

    public function deduction(): BelongsTo
    {
        return $this->belongsTo(Deduction::class, 'deduction_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }
}