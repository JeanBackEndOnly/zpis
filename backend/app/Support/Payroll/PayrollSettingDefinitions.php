<?php

namespace App\Support\Payroll;

use InvalidArgumentException;

/**
 * The list of payroll settings Admin can maintain (step A1): their label, type, allowed values and
 * starting value. Everything that reads or writes a setting goes through this list, so a value that
 * is not allowed can never be saved.
 *
 * Types:
 *   enum    one of "options"
 *   int     whole number between min and max
 *   decimal number with two decimals between min and max
 *   list    every code of "options" exactly once, in the order that matters (priority)
 */
final class PayrollSettingDefinitions
{
    public const PAY_FREQUENCY            = 'pay_frequency';
    public const CUTOFF_FIRST_END_DAY     = 'cutoff_first_end_day';
    public const PAY_DATE_DELAY_DAYS      = 'pay_date_delay_days';
    public const WORKING_DAYS_DIVISOR     = 'working_days_divisor';
    public const HOURS_PER_DAY            = 'hours_per_day';
    public const ROUNDING_RULE            = 'rounding_rule';
    public const LATE_UNDERTIME_TREATMENT = 'late_undertime_treatment';
    public const CONTRIBUTION_TIMING      = 'contribution_timing';
    public const DEDUCTION_PRIORITY       = 'deduction_priority';

    private function __construct()
    {
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            self::PAY_FREQUENCY => [
                'label'       => 'Pay frequency',
                'group'       => 'Pay schedule',
                'description' => 'How often employees are paid. Used when a whole year of periods is generated.',
                'type'        => 'enum',
                'options'     => [
                    'semi_monthly' => 'Semi-monthly (twice a month)',
                    'monthly'      => 'Monthly',
                    'weekly'       => 'Weekly',
                ],
                'default'     => 'semi_monthly',
            ],
            self::CUTOFF_FIRST_END_DAY => [
                'label'       => 'First cut-off ends on day',
                'group'       => 'Pay schedule',
                'description' => 'Semi-monthly only. The first period runs from day 1 to this day, the second from the next day to the end of the month.',
                'type'        => 'int',
                'min'         => 1,
                'max'         => 28,
                'unit'        => 'day of the month',
                'default'     => 15,
            ],
            self::PAY_DATE_DELAY_DAYS => [
                'label'       => 'Pay date after period end',
                'group'       => 'Pay schedule',
                'description' => 'Number of days between the end of a period and its pay date.',
                'type'        => 'int',
                'min'         => 0,
                'max'         => 31,
                'unit'        => 'days',
                'default'     => 5,
            ],
            self::WORKING_DAYS_DIVISOR => [
                'label'       => 'Working days divisor',
                'group'       => 'Pay rates',
                'description' => 'Working days in a year. The monthly salary x 12 is divided by this to get the daily rate (for example 261 or 313).',
                'type'        => 'decimal',
                'min'         => 1,
                'max'         => 366,
                'unit'        => 'days per year',
                'default'     => '261.00',
            ],
            self::HOURS_PER_DAY => [
                'label'       => 'Hours per day',
                'group'       => 'Pay rates',
                'description' => 'Paid hours in a working day. The daily rate is divided by this to get the hourly rate.',
                'type'        => 'decimal',
                'min'         => 1,
                'max'         => 24,
                'unit'        => 'hours',
                'default'     => '8.00',
            ],
            self::ROUNDING_RULE => [
                'label'       => 'Rounding rule',
                'group'       => 'Pay rates',
                'description' => 'How the centavos of a computed amount are rounded to two decimals.',
                'type'        => 'enum',
                'options'     => [
                    'half_up' => 'Nearest centavo (0.5 and up goes up)',
                    'down'    => 'Always down',
                    'up'      => 'Always up',
                ],
                'default'     => 'half_up',
            ],
            self::LATE_UNDERTIME_TREATMENT => [
                'label'       => 'Late and undertime',
                'group'       => 'Attendance',
                'description' => 'How minutes of lateness and undertime reduce pay.',
                'type'        => 'enum',
                'options'     => [
                    'per_minute'    => 'Deduct the exact minutes',
                    'per_hour'      => 'Deduct per hour, rounded up',
                    'not_deducted'  => 'Do not deduct',
                ],
                'default'     => 'per_minute',
            ],
            self::CONTRIBUTION_TIMING => [
                'label'       => 'Contribution timing',
                'group'       => 'Contributions and deductions',
                'description' => 'Semi-monthly only. Which cut-off the SSS, PhilHealth and Pag-IBIG contributions are taken from.',
                'type'        => 'enum',
                'options'     => [
                    'first_cutoff'  => 'First cut-off only',
                    'second_cutoff' => 'Second cut-off only',
                    'split'         => 'Split in half on both cut-offs',
                ],
                'default'     => 'second_cutoff',
            ],
            self::DEDUCTION_PRIORITY => [
                'label'       => 'Deduction priority',
                'group'       => 'Contributions and deductions',
                'description' => 'The order deductions are taken when net pay is not enough. The first is taken first; what does not fit carries to the next period.',
                'type'        => 'list',
                'options'     => [
                    'sss'              => 'SSS',
                    'philhealth'       => 'PhilHealth',
                    'pagibig'          => 'Pag-IBIG',
                    'tax'              => 'Withholding tax',
                    'loans'            => 'Loans',
                    'other_deductions' => 'Other deductions',
                ],
                'default'     => ['sss', 'philhealth', 'pagibig', 'tax', 'loans', 'other_deductions'],
            ],
        ];
    }

    /** @return array<int, string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    /** @return array<string, mixed> */
    public static function get(string $key): array
    {
        $all = self::all();

        if (! isset($all[$key])) {
            throw new InvalidArgumentException("\"{$key}\" is not a payroll setting.");
        }

        return $all[$key];
    }

    public static function default(string $key): mixed
    {
        $definition = self::get($key);

        return $definition['type'] === 'int'
            ? (int) $definition['default']
            : ($definition['type'] === 'decimal' ? (string) $definition['default'] : $definition['default']);
    }

    /**
     * Check a value coming from the screen and turn it into the typed value to save.
     *
     * @throws InvalidArgumentException with a message that is safe to show to the user
     */
    public static function normalize(string $key, mixed $value): mixed
    {
        $definition = self::get($key);
        $label      = $definition['label'];

        switch ($definition['type']) {
            case 'enum':
                if (! is_string($value) || ! array_key_exists($value, $definition['options'])) {
                    throw new InvalidArgumentException("Choose one of the listed options for \"{$label}\".");
                }

                return $value;

            case 'int':
                if (is_string($value) && preg_match('/^-?\d+$/', trim($value))) {
                    $value = (int) trim($value);
                }

                if (! is_int($value)) {
                    throw new InvalidArgumentException("\"{$label}\" must be a whole number.");
                }

                if ($value < $definition['min'] || $value > $definition['max']) {
                    throw new InvalidArgumentException(
                        "\"{$label}\" must be between {$definition['min']} and {$definition['max']}."
                    );
                }

                return $value;

            case 'decimal':
                if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric(trim($value)))) {
                    throw new InvalidArgumentException("\"{$label}\" must be a number.");
                }

                $number = round((float) $value, 2);

                if ($number < $definition['min'] || $number > $definition['max']) {
                    throw new InvalidArgumentException(
                        "\"{$label}\" must be between {$definition['min']} and {$definition['max']}."
                    );
                }

                return number_format($number, 2, '.', '');

            case 'list':
                $codes = array_keys($definition['options']);

                if (! is_array($value) || ! array_is_list($value)) {
                    throw new InvalidArgumentException("\"{$label}\" must be a list.");
                }

                foreach ($value as $code) {
                    if (! is_string($code) || ! in_array($code, $codes, true)) {
                        throw new InvalidArgumentException("\"{$label}\" has an item that is not allowed.");
                    }
                }

                if (count($value) !== count($codes) || count(array_unique($value)) !== count($codes)) {
                    throw new InvalidArgumentException("\"{$label}\" must list every deduction exactly once.");
                }

                return array_values($value);
        }

        throw new InvalidArgumentException("\"{$label}\" has an unknown type.");
    }

    /** Typed value -> the text saved in payroll_settings.value */
    public static function encode(string $key, mixed $typed): string
    {
        return self::get($key)['type'] === 'list'
            ? (string) json_encode(array_values((array) $typed))
            : (string) $typed;
    }

    /** The text saved in payroll_settings.value -> typed value */
    public static function decode(string $key, string $stored): mixed
    {
        $definition = self::get($key);

        return match ($definition['type']) {
            'int'     => (int) $stored,
            'decimal' => number_format((float) $stored, 2, '.', ''),
            'list'    => self::decodeList($key, $stored),
            default   => $stored,
        };
    }

    /** @return array<int, string> */
    private static function decodeList(string $key, string $stored): array
    {
        $list = json_decode($stored, true);

        return is_array($list) && array_is_list($list) ? $list : self::default($key);
    }
}