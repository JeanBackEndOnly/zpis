<?php

namespace App\Models;

use App\Models\Concerns\HasEffectiveDates;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of deduction (SSS loan, cash advance ...).
 * priority: lower number is taken first when net pay is not enough.
 * is_loan / has_balance: whether it is a loan, and whether it runs down a balance until paid.
 */
class DeductionType extends Model
{
    use HasEffectiveDates;

    protected $table = 'deduction_types';

    protected $fillable = [
        'name',
        'priority',
        'is_loan',
        'has_balance',
        'effective_from',
        'effective_to',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'priority'       => 'integer',
            'is_loan'        => 'boolean',
            'has_balance'    => 'boolean',
            'effective_from' => 'date:Y-m-d',
            'effective_to'   => 'date:Y-m-d',
        ];
    }
}