<?php

namespace App\Models;

use App\Models\Concerns\HasEffectiveDates;
use Illuminate\Database\Eloquent\Model;

/**
 * A pay multiplier for a day type and a component.
 *
 *   worked             pay for the hours worked up to the working day   (1.30 = 130% of the hourly rate)
 *   overtime           pay for the hours beyond the working day
 *   not_worked         pay when the day is not worked (regular holiday: 1.00)
 *   night_differential extra for night hours, day type "all" (0.10 = an extra 10%)
 */
class RateTable extends Model
{
    use HasEffectiveDates;

    public const DAY_TYPE_ALL = 'all';

    public const DAY_TYPES = [
        'all'                      => 'Any day (night differential)',
        'ordinary'                 => 'Ordinary working day',
        'rest_day'                 => 'Rest day',
        'special_working'          => 'Special working day',
        'special_holiday'          => 'Special non-working day',
        'special_holiday_rest_day' => 'Special non-working day on a rest day',
        'regular_holiday'          => 'Regular holiday',
        'regular_holiday_rest_day' => 'Regular holiday on a rest day',
    ];

    public const COMPONENTS = [
        'worked'             => 'Hours worked',
        'overtime'           => 'Overtime',
        'not_worked'         => 'Day not worked',
        'night_differential' => 'Night differential',
    ];

    protected $table = 'rate_tables';

    protected $fillable = [
        'day_type',
        'component',
        'multiplier',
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
}