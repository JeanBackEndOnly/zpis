<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The payslip of one payroll result (step P7). "data" is the saved copy of what is printed.
 * The file path is hidden from every JSON response: files are only served through a permission check.
 */
class Payslip extends Model
{
    protected $table = 'payslips';

    protected $attributes = ['reissue_count' => 0];

    protected $hidden = ['file_path'];

    protected $fillable = [
        'payroll_detail_id',
        'employee_id',
        'payroll_period_id',
        'file_path',
        'data',
        'released_at',
        'first_viewed_at',
        'reissue_count',
        'generated_by',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'data'            => 'array',
            'released_at'     => 'datetime',
            'first_viewed_at' => 'datetime',
            'generated_at'    => 'datetime',
            'reissue_count'   => 'integer',
        ];
    }

    public function detail(): BelongsTo
    {
        return $this->belongsTo(PayrollDetail::class, 'payroll_detail_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id')->withTrashed();
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by')->withTrashed();
    }

    // A payslip is only visible to the employee after the period is released
    public function isReleased(): bool
    {
        return $this->released_at !== null;
    }
}