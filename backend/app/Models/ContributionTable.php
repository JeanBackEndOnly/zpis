<?php

namespace App\Models;

use App\Models\Concerns\HasEffectiveDates;
use App\Support\Payroll\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * One bracket of the SSS, PhilHealth or Pag-IBIG schedule.
 * The bracket covers salaries from bracket_min (included) up to bracket_max (not included);
 * no bracket_max means no upper limit.
 *
 * calc_type "fixed": employee_share and employer_share are peso amounts.
 * calc_type "rate" : they are percents of the salary (2.5 = 2.5%).
 */
class ContributionTable extends Model
{
    use HasEffectiveDates;

    public const AGENCY_SSS        = 'sss';
    public const AGENCY_PHILHEALTH = 'philhealth';
    public const AGENCY_PAGIBIG    = 'pagibig';

    public const AGENCIES = [
        self::AGENCY_SSS        => 'SSS',
        self::AGENCY_PHILHEALTH => 'PhilHealth',
        self::AGENCY_PAGIBIG    => 'Pag-IBIG',
    ];

    public const CALC_FIXED = 'fixed';
    public const CALC_RATE  = 'rate';

    protected $table = 'contribution_tables';

    protected $fillable = [
        'agency',
        'bracket_min',
        'bracket_max',
        'calc_type',
        'employee_share',
        'employer_share',
        'effective_from',
        'effective_to',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date:Y-m-d',
            'effective_to'   => 'date:Y-m-d',
        ];
    }

    /**
     * The employee and employer share for a salary, in pesos (two decimals).
     *
     * @return array{employee: string, employer: string}
     */
    public function sharesFor(mixed $salary): array
    {
        if ($this->calc_type === self::CALC_RATE) {
            return [
                'employee' => Money::percent($salary, $this->employee_share),
                'employer' => Money::percent($salary, $this->employer_share),
            ];
        }

        return [
            'employee' => Money::round($this->employee_share),
            'employer' => Money::round($this->employer_share),
        ];
    }
}