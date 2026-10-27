<?php

namespace App\Services\Payroll;

use App\Models\ContributionTable;
use App\Models\PayrollPeriod;
use App\Models\RateTable;
use App\Models\TaxTable;
use Illuminate\Support\Carbon;

/**
 * The reminder of step A3: "no row is effective for the coming period".
 *
 * The coming period is the next payroll period that has not been released yet (its first and last day are both
 * checked, because a row can end in the middle of it). When there is no such period, today is checked.
 * For that date it checks that the three agencies have a bracket, that the tax table of the pay frequency has a
 * bracket, and that every day type has its pay multipliers. Deduction and earning types have no schedule to expire.
 */
class PayrollTableCoverage
{
    public function __construct(private readonly PayrollSettings $settings)
    {
    }

    /**
     * @return array{period: string|null, from: string, to: string, warnings: array<int, array{table: string, message: string}>}
     */
    public function check(): array
    {
        [$from, $to, $label] = $this->comingDates();

        $warnings = [];

        // Contribution schedules
        foreach (ContributionTable::AGENCIES as $agency => $name) {
            if ($this->missing(fn (string $d) => ContributionTable::query()->where('agency', $agency)->effectiveOn($d)->exists(), $from, $to)) {
                $warnings[] = [
                    'table'   => 'contribution-tables',
                    'message' => "{$name}: no contribution bracket is effective for {$label}. Load the schedule that is in force.",
                ];
            }
        }

        // Tax table of the pay frequency in force
        $frequency = (string) $this->settings->valueOn('pay_frequency', $from);
        $taxType   = array_key_exists($frequency, TaxTable::PERIOD_TYPES) ? $frequency : 'semi_monthly';

        if ($this->missing(fn (string $d) => TaxTable::query()->where('period_type', $taxType)->effectiveOn($d)->exists(), $from, $to)) {
            $warnings[] = [
                'table'   => 'tax-tables',
                'message' => 'Withholding tax (' . strtolower(TaxTable::PERIOD_TYPES[$taxType]) . "): no tax bracket is effective for {$label}. Load the tax table that is in force.",
            ];
        }

        // Pay multipliers: every day type needs worked, overtime and not worked; night differential is for any day
        $lacking = [];

        foreach ($this->requiredMultipliers() as [$dayType, $component]) {
            $found = fn (string $d) => RateTable::query()
                ->where('day_type', $dayType)
                ->where('component', $component)
                ->effectiveOn($d)
                ->exists();

            if ($this->missing($found, $from, $to)) {
                $lacking[] = RateTable::DAY_TYPES[$dayType] . ' / ' . strtolower(RateTable::COMPONENTS[$component]);
            }
        }

        if ($lacking !== []) {
            $warnings[] = [
                'table'   => 'rate-tables',
                'message' => "Pay multipliers: nothing is effective for {$label} for " . implode('; ', $lacking) . '.',
            ];
        }

        return [
            'period'   => $label,
            'from'     => $from,
            'to'       => $to,
            'warnings' => $warnings,
        ];
    }

    /** @return array<int, array{0: string, 1: string}> */
    private function requiredMultipliers(): array
    {
        $pairs = [];

        foreach (array_keys(RateTable::DAY_TYPES) as $dayType) {
            if ($dayType === RateTable::DAY_TYPE_ALL) {
                $pairs[] = [$dayType, 'night_differential'];

                continue;
            }

            foreach (['worked', 'overtime', 'not_worked'] as $component) {
                $pairs[] = [$dayType, $component];
            }
        }

        return $pairs;
    }

    /** True when the check fails on the first day or on the last day of the span. */
    private function missing(callable $existsOn, string $from, string $to): bool
    {
        return ! $existsOn($from) || ! $existsOn($to);
    }

    /**
     * The next period that is not released yet, as [first day, last day, "Nov 1 - Nov 15, 2026"].
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function comingDates(): array
    {
        $today = Carbon::today()->toDateString();

        $period = PayrollPeriod::query()
            ->whereNotIn('status', [PayrollPeriod::STATUS_RELEASED, PayrollPeriod::STATUS_CLOSED])
            ->whereDate('period_end', '>=', $today)
            ->orderBy('period_start')
            ->first();

        if (! $period) {
            return [$today, $today, Carbon::parse($today)->format('M j, Y')];
        }

        return [
            $period->period_start->toDateString(),
            $period->period_end->toDateString(),
            $period->period_start->format('M j') . ' - ' . $period->period_end->format('M j, Y'),
        ];
    }
}