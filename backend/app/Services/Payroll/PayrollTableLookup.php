<?php

namespace App\Services\Payroll;

use App\Models\ContributionTable;
use App\Models\DeductionType;
use App\Models\EarningType;
use App\Models\RateTable;
use App\Models\TaxTable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The lookups the computation uses (steps P3 and P5): "which row is valid on this date for this amount?".
 * Every lookup returns null (or an empty result) when no row is effective. The computation must then flag
 * the employee instead of guessing: a missing row means the new schedule has not been loaded yet.
 *
 *   $lookup->contribution('sss', '18500.00', $period->period_end);   // ['employee' => '...', 'employer' => '...', 'row' => ...]
 *   $lookup->withholdingTax('semi_monthly', '15200.00', $period->period_end);
 *   $lookup->multiplier('regular_holiday', 'worked', $date);         // "2.0000"
 *
 * Brackets are [min, max): the minimum is included, the maximum is not.
 */
class PayrollTableLookup
{
    /** The bracket of an agency that covers a salary on a date. */
    public function contributionRow(string $agency, mixed $salary, CarbonInterface|string $date): ?ContributionTable
    {
        return $this->bracket(ContributionTable::query()->where('agency', $agency), $salary, $date);
    }

    /**
     * The employee and employer share of an agency for a salary on a date, or null when no bracket covers it.
     *
     * @return array{employee: string, employer: string, row: ContributionTable}|null
     */
    public function contribution(string $agency, mixed $salary, CarbonInterface|string $date): ?array
    {
        $row = $this->contributionRow($agency, $salary, $date);

        return $row ? $row->sharesFor($salary) + ['row' => $row] : null;
    }

    /** The tax bracket that covers a taxable income on a date. */
    public function taxRow(string $periodType, mixed $taxableIncome, CarbonInterface|string $date): ?TaxTable
    {
        return $this->bracket(TaxTable::query()->where('period_type', $periodType), $taxableIncome, $date);
    }

    /** The withholding tax for a taxable income, or null when no bracket covers it. */
    public function withholdingTax(string $periodType, mixed $taxableIncome, CarbonInterface|string $date): ?string
    {
        return $this->taxRow($periodType, $taxableIncome, $date)?->taxFor($taxableIncome);
    }

    /** The multiplier of a day type and component on a date, for example "1.3000", or null. */
    public function multiplier(string $dayType, string $component, CarbonInterface|string $date): ?string
    {
        $row = RateTable::query()
            ->where('day_type', $dayType)
            ->where('component', $component)
            ->effectiveOn($this->day($date))
            ->orderByDesc('effective_from')
            ->first();

        return $row ? (string) $row->multiplier : null;
    }

    /**
     * Every multiplier valid on a date, as day_type => component => multiplier.
     *
     * @return array<string, array<string, string>>
     */
    public function multipliers(CarbonInterface|string $date): array
    {
        $map = [];

        RateTable::query()
            ->effectiveOn($this->day($date))
            ->orderBy('effective_from')
            ->get()
            ->each(function (RateTable $row) use (&$map) {
                $map[$row->day_type][$row->component] = (string) $row->multiplier;
            });

        return $map;
    }

    /** @return Collection<int, DeductionType> deduction types valid on a date, first priority first */
    public function deductionTypes(CarbonInterface|string $date): Collection
    {
        return DeductionType::query()
            ->effectiveOn($this->day($date))
            ->orderBy('priority')
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, EarningType> earning types valid on a date */
    public function earningTypes(CarbonInterface|string $date): Collection
    {
        return EarningType::query()
            ->effectiveOn($this->day($date))
            ->orderBy('name')
            ->get();
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return TModel|null
     */
    private function bracket(Builder $query, mixed $amount, CarbonInterface|string $date): mixed
    {
        $amount = number_format((float) $amount, 2, '.', '');

        return $query
            ->effectiveOn($this->day($date))
            ->where('bracket_min', '<=', $amount)
            ->where(function (Builder $q) use ($amount) {
                $q->whereNull('bracket_max')->orWhere('bracket_max', '>', $amount);
            })
            ->orderByDesc('bracket_min')
            ->orderByDesc('effective_from')
            ->first();
    }

    private function day(CarbonInterface|string $date): string
    {
        return $date instanceof CarbonInterface ? $date->toDateString() : Carbon::parse($date)->toDateString();
    }
}