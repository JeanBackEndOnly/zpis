<?php

namespace App\Support\Payroll;

/**
 * The one money helper for payroll. Every peso amount is rounded here, to two decimals,
 * half up (1.005 -> 1.01), so the payslip, the register and the reports always agree.
 *
 * Amounts go in as string (what the database returns), int, float or null,
 * and come out as a string with two decimals, for example "1250.00".
 * Adding and subtracting is done in centavos (whole numbers), so there is no float drift.
 */
final class Money
{
    private function __construct()
    {
    }

    /** Any amount -> whole centavos. null and "" count as 0. */
    public static function cents(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        // Decimal strings (what the database gives) are read digit by digit: exact, no float.
        if (is_string($value) && preg_match('/^\s*(-?)(\d*)(?:\.(\d*))?\s*$/', $value, $m) && ($m[2] !== '' || ($m[3] ?? '') !== '')) {
            $whole = $m[2] === '' ? 0 : (int) $m[2];
            $frac  = str_pad($m[3] ?? '', 3, '0'); // at least three digits: the third decides the rounding
            $cents = $whole * 100 + (int) substr($frac, 0, 2);

            if ((int) $frac[2] >= 5) {
                $cents++;
            }

            return $m[1] === '-' ? -$cents : $cents;
        }

        if (is_int($value)) {
            return $value * 100;
        }

        // Floats: round the float noise away first, then half away from zero
        return (int) round(round((float) $value, 6) * 100);
    }

    /** Whole centavos -> "1234.50" */
    public static function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs  = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }

    /** Round any amount to two decimals. */
    public static function round(mixed $value): string
    {
        return self::fromCents(self::cents($value));
    }

    public static function add(mixed ...$values): string
    {
        return self::sum($values);
    }

    public static function sub(mixed $a, mixed $b): string
    {
        return self::fromCents(self::cents($a) - self::cents($b));
    }

    /** @param iterable<mixed> $values */
    public static function sum(iterable $values): string
    {
        $total = 0;

        foreach ($values as $value) {
            $total += self::cents($value);
        }

        return self::fromCents($total);
    }

    /** amount x factor, for example mul('1000.00', '1.25') = "1250.00" */
    public static function mul(mixed $amount, int|float|string $factor): string
    {
        return self::fromCents((int) round(self::cents($amount) * (float) $factor));
    }

    /** amount / divisor. Dividing by zero gives "0.00" instead of an error. */
    public static function div(mixed $amount, int|float|string $divisor): string
    {
        $divisor = (float) $divisor;

        if ($divisor == 0.0) {
            return self::fromCents(0);
        }

        return self::fromCents((int) round(self::cents($amount) / $divisor));
    }

    /** amount x percent / 100, for example percent('20000.00', 4.5) = "900.00" */
    public static function percent(mixed $amount, int|float|string $rate): string
    {
        return self::fromCents((int) round(self::cents($amount) * (float) $rate / 100));
    }

    /** -1, 0 or 1 */
    public static function compare(mixed $a, mixed $b): int
    {
        return self::cents($a) <=> self::cents($b);
    }

    public static function equals(mixed $a, mixed $b): bool
    {
        return self::cents($a) === self::cents($b);
    }

    public static function isNegative(mixed $value): bool
    {
        return self::cents($value) < 0;
    }

    public static function isZero(mixed $value): bool
    {
        return self::cents($value) === 0;
    }

    /** A negative amount becomes "0.00" (net pay never goes below zero). */
    public static function floorZero(mixed $value): string
    {
        return self::fromCents(max(0, self::cents($value)));
    }

    public static function min(mixed $a, mixed $b): string
    {
        return self::fromCents(min(self::cents($a), self::cents($b)));
    }

    public static function max(mixed $a, mixed $b): string
    {
        return self::fromCents(max(self::cents($a), self::cents($b)));
    }

    /** For screens and PDFs: "1,234,567.80" */
    public static function format(mixed $value): string
    {
        $cents = self::cents($value);
        $sign  = $cents < 0 ? '-' : '';
        $abs   = abs($cents);

        return sprintf('%s%s.%02d', $sign, number_format(intdiv($abs, 100)), $abs % 100);
    }
}