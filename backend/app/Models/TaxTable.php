<?php

namespace App\Models;

use App\Models\Concerns\HasEffectiveDates;
use App\Support\Payroll\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * One bracket of the withholding tax table for a period type (monthly, semi-monthly or weekly).
 * The bracket covers taxable income from bracket_min (included) up to bracket_max (not included).
 * Tax = base_tax + rate_on_excess percent of what the taxable income is over bracket_min.
 */
class TaxTable extends Model
{
    use HasEffectiveDates;

    public const PERIOD_TYPES = [
        'monthly'      => 'Monthly',
        'semi_monthly' => 'Semi-monthly',
        'weekly'       => 'Weekly',
    ];

    protected $table = 'tax_tables';

    protected $fillable = [
        'period_type',
        'bracket_min',
        'bracket_max',
        'base_tax',
        'rate_on_excess',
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

    /** The withholding tax for a taxable income that falls in this bracket (two decimals). */
    public function taxFor(mixed $taxableIncome): string
    {
        $excess = Money::floorZero(Money::sub($taxableIncome, $this->bracket_min));

        return Money::add($this->base_tax, Money::percent($excess, $this->rate_on_excess));
    }
}