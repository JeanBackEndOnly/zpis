<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * For the payroll tables (step A3): a row is valid from "effective_from" up to and including
 * "effective_to". No "effective_to" means it is still valid (it has not been retired or replaced).
 */
trait HasEffectiveDates
{
    // Rows valid on a date (Y-m-d)
    public function scopeEffectiveOn(Builder $query, string $date): Builder
    {
        return $query->whereDate('effective_from', '<=', $date)
            ->where(function (Builder $q) use ($date) {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
            });
    }

    // Rows whose dates share at least one day with from..to (to = null means no end)
    public function scopeOverlappingDates(Builder $query, string $from, ?string $to): Builder
    {
        return $query
            ->when($to !== null, fn (Builder $q) => $q->whereDate('effective_from', '<=', $to))
            ->where(function (Builder $q) use ($from) {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from);
            });
    }

    // "upcoming" (not started), "current" or "retired" (ended before the date)
    public function statusOn(string $date): string
    {
        if ($this->effective_from->toDateString() > $date) {
            return 'upcoming';
        }

        if ($this->effective_to !== null && $this->effective_to->toDateString() < $date) {
            return 'retired';
        }

        return 'current';
    }
}