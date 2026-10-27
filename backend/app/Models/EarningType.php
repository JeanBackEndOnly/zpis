<?php

namespace App\Models;

use App\Models\Concerns\HasEffectiveDates;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of earning (commission, back pay ...).
 * taxable: counts toward taxable income. recurring: paid every period instead of one time.
 */
class EarningType extends Model
{
    use HasEffectiveDates;

    protected $table = 'earning_types';

    protected $fillable = [
        'name',
        'taxable',
        'recurring',
        'effective_from',
        'effective_to',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'taxable'        => 'boolean',
            'recurring'      => 'boolean',
            'effective_from' => 'date:Y-m-d',
            'effective_to'   => 'date:Y-m-d',
        ];
    }
}