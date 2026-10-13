<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveCredit extends Model
{
    public const TYPES = ['vacation', 'sick', 'special', 'others'];

    /**
     * Leave days every employee (every role) earns EACH year.
     * Vacation, sick and others: 10 days each. Special leave: only 1 day.
     * The days add up: unused credits stay and the new year's days are added on top.
     * Change the numbers here and the whole system follows (new employees and the yearly job).
     */
    public const YEARLY_ALLOWANCE = [
        'vacation' => 10,
        'sick'     => 10,
        'special'  => 1,
        'others'   => 10,
    ];

    protected $table = 'leave_credits';

    protected $fillable = [
        'employee_id',
        'leave_type',
        'used',
        'remaining',
        'credit_year',
    ];

    protected function casts(): array
    {
        return [
            'used' => 'decimal:2',
            'remaining' => 'decimal:2',
            'credit_year' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // A credit row created by hand (for example by HR in the Leave Details tab) counts as
        // "this year's allowance already given", so the yearly job does not add it again.
        static::creating(function (LeaveCredit $credit) {
            if ($credit->credit_year === null) {
                $credit->credit_year = (int) now()->year;
            }
        });
    }

    public function employeeInformation(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id');
    }
}