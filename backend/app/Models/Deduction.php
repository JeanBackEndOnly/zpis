<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A deduction or loan of one employee (monthly amortization and what is still owed).
 * Step P4 adds the type, installments, status and the payment ledger.
 */
class Deduction extends Model
{
    protected $table = 'deductions';

    protected $fillable = [
        'employee_id',
        'monthly_amortization',
        'remaining_balance',
    ];

    protected function casts(): array
    {
        return [
            'monthly_amortization' => 'decimal:2',
            'remaining_balance'    => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id');
    }
}