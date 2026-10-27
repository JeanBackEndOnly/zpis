<?php

namespace App\Services\Payroll;

use App\Models\ContributionTable;
use App\Models\PayrollPeriod;
use App\Models\RateTable;
use App\Models\TaxTable;
use App\Support\Payroll\Money;
use App\Support\Payroll\PayrollAudit;
use App\Support\Payroll\PayrollTableDefinitions as Tables;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Add, edit, retire and remove rows of the payroll tables (step A3). Every change is audited ("table_changed").
 *
 * Rules:
 *  - Brackets of the same agency (or tax period type) that are valid on the same day cannot overlap,
 *    and the same day type and component cannot have two multipliers on the same day.
 *  - A row an approved, released or closed payroll period could have used (it started on or before the end
 *    of the last such period) is frozen: it can only be retired, never changed or removed.
 *  - No new or changed row can start on or before the end of the last approved period.
 *    So a table change never alters a period that is already approved.
 *  - To change an amount: retire the old row (end date) and add a new row with the new effective date.
 */
class PayrollTableService
{
    /** The end date of the last approved, released or closed period (Y-m-d), or null. */
    public function lockedUntil(): ?string
    {
        $end = PayrollPeriod::query()->locked()->max('period_end');

        return $end === null ? null : Carbon::parse($end)->toDateString();
    }

    /** A row is frozen when an approved period could have used it. Only the three computation tables freeze. */
    public function isFrozen(string $slug, Model $row): bool
    {
        if (! Tables::get($slug)['dated']) {
            return false;
        }

        $lockedUntil = $this->lockedUntil();

        return $lockedUntil !== null && $row->effective_from->toDateString() <= $lockedUntil;
    }

    /**
     * Rows of a table for the screen, with the status of each on $today.
     *
     * @param  array<string, mixed>  $filters  agency, period_type, day_type, component, status (active|retired|all)
     * @return Collection<int, array<string, mixed>>
     */
    public function list(string $slug, array $filters, string $today): Collection
    {
        $model = Tables::model($slug);
        $fields = Tables::get($slug)['fields'];

        $query = $model::query();

        foreach (['agency', 'period_type', 'day_type', 'component'] as $filter) {
            if (in_array($filter, $fields, true) && ! empty($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        $status = $filters['status'] ?? 'active';

        if ($status === 'active') {
            // started or still to start, and not ended before today
            $query->where(function (Builder $q) use ($today) {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today);
            });
        } elseif ($status === 'retired') {
            $query->whereNotNull('effective_to')->whereDate('effective_to', '<', $today);
        }

        match ($slug) {
            Tables::CONTRIBUTION => $query->orderBy('agency')->orderBy('bracket_min')->orderByDesc('effective_from'),
            Tables::TAX          => $query->orderBy('period_type')->orderBy('bracket_min')->orderByDesc('effective_from'),
            Tables::RATE         => $query->orderBy('day_type')->orderBy('component')->orderByDesc('effective_from'),
            Tables::DEDUCTION    => $query->orderBy('priority')->orderBy('name'),
            default              => $query->orderBy('name'),
        };

        return $query->get()->map(fn (Model $row) => $this->present($slug, $row, $today))->values();
    }

    /**
     * One row as the screen needs it.
     *
     * @return array<string, mixed>
     */
    public function present(string $slug, Model $row, string $today): array
    {
        return ['id' => $row->getKey()]
            + Arr::only($row->attributesToArray(), Tables::get($slug)['fields'])
            + [
                'status' => $row->statusOn($today),
                'frozen' => $this->isFrozen($slug, $row),
            ];
    }

    /**
     * @param  array<string, mixed>  $data  the fields of the table, already validated
     *
     * @throws DomainException
     */
    public function create(Request $request, string $slug, array $data): Model
    {
        $this->assertStartAllowed($slug, $data['effective_from']);

        return DB::transaction(function () use ($request, $slug, $data) {
            $this->assertNoOverlap($slug, $data);

            $model = Tables::model($slug);

            $row = $model::create($data + [
                'created_by' => $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ]);

            PayrollAudit::record(
                $request,
                PayrollAudit::TABLE_CHANGED,
                $row,
                null,
                $this->snapshot($slug, $row, 'added'),
            );

            return $row;
        });
    }

    /**
     * @param  array<string, mixed>  $data  the fields of the table, already validated
     *
     * @throws DomainException
     */
    public function update(Request $request, string $slug, Model $row, array $data): Model
    {
        if ($this->isFrozen($slug, $row)) {
            // Only the end date may change on a frozen row
            foreach ($data as $field => $value) {
                if ($field !== 'effective_to' && $this->differs($row->getAttribute($field), $value)) {
                    throw new DomainException(
                        'This row was already used by an approved payroll period, so it can only be retired '
                        . '(give it an end date). Add a new row for the new values.'
                    );
                }
            }

            $this->assertEndAllowed($slug, $row, $data['effective_to'] ?? null);
        } else {
            $this->assertStartAllowed($slug, $data['effective_from']);

            if (! empty($data['effective_to'])) {
                $this->assertEndAllowed($slug, $row, $data['effective_to']);
            }
        }

        return DB::transaction(function () use ($request, $slug, $row, $data) {
            $this->assertNoOverlap($slug, $data, $row->getKey());

            $old = $this->snapshot($slug, $row, 'edited');

            $row->fill($data);

            if (! $row->isDirty()) {
                return $row;
            }

            $row->updated_by = $request->user()?->id;
            $row->save();

            PayrollAudit::record(
                $request,
                PayrollAudit::TABLE_CHANGED,
                $row,
                $old,
                $this->snapshot($slug, $row, 'edited'),
            );

            return $row;
        });
    }

    /**
     * End a row on a date (it stays in the table for history).
     *
     * @throws DomainException
     */
    public function retire(Request $request, string $slug, Model $row, string $effectiveTo): Model
    {
        if ($effectiveTo < $row->effective_from->toDateString()) {
            throw new DomainException('The end date cannot be before the date the row starts. Remove the row instead.');
        }

        $this->assertEndAllowed($slug, $row, $effectiveTo);

        return DB::transaction(function () use ($request, $slug, $row, $effectiveTo) {
            $old = $this->snapshot($slug, $row, 'retired');

            $row->effective_to = $effectiveTo;

            if (! $row->isDirty('effective_to')) {
                return $row;
            }

            $row->updated_by = $request->user()?->id;
            $row->save();

            PayrollAudit::record(
                $request,
                PayrollAudit::TABLE_CHANGED,
                $row,
                $old,
                $this->snapshot($slug, $row, 'retired'),
            );

            return $row;
        });
    }

    /**
     * Remove a row that has not started yet and was never frozen (a mistake caught early).
     *
     * @throws DomainException
     */
    public function delete(Request $request, string $slug, Model $row, string $today): void
    {
        if ($row->effective_from->toDateString() <= $today || $this->isFrozen($slug, $row)) {
            throw new DomainException('Only a row that has not started yet can be removed. Retire this row instead.');
        }

        DB::transaction(function () use ($request, $slug, $row) {
            // Logged first, while the row still exists
            PayrollAudit::record(
                $request,
                PayrollAudit::TABLE_CHANGED,
                $row,
                $this->snapshot($slug, $row, 'removed'),
                null,
            );

            $row->delete();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Rules
    |--------------------------------------------------------------------------
    */

    /**
     * A new or changed row of a computation table cannot start on or before the end of the last approved period.
     *
     * @throws DomainException
     */
    private function assertStartAllowed(string $slug, string $effectiveFrom): void
    {
        if (! Tables::get($slug)['dated']) {
            return;
        }

        $lockedUntil = $this->lockedUntil();

        if ($lockedUntil !== null && $effectiveFrom <= $lockedUntil) {
            throw new DomainException(
                'The effective date must be after ' . Carbon::parse($lockedUntil)->format('M j, Y')
                . ', the end of the last approved payroll period.'
            );
        }
    }

    /**
     * A row cannot end before the last approved period ends: that period already used it.
     *
     * @throws DomainException
     */
    private function assertEndAllowed(string $slug, Model $row, ?string $effectiveTo): void
    {
        if ($effectiveTo === null || ! Tables::get($slug)['dated']) {
            return;
        }

        $lockedUntil = $this->lockedUntil();

        if ($lockedUntil !== null && $row->effective_from->toDateString() <= $lockedUntil && $effectiveTo < $lockedUntil) {
            throw new DomainException(
                'The end date cannot be before ' . Carbon::parse($lockedUntil)->format('M j, Y')
                . ', the end of the last approved payroll period that used this row.'
            );
        }
    }

    /**
     * Reject a row whose dates and bracket (or day type and component) overlap another row.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws DomainException
     */
    private function assertNoOverlap(string $slug, array $data, ?int $ignoreId = null): void
    {
        $from = $data['effective_from'];
        $to   = $data['effective_to'] ?? null;

        $query = null;

        if ($slug === Tables::CONTRIBUTION || $slug === Tables::TAX) {
            $model = Tables::model($slug);
            $group = $slug === Tables::CONTRIBUTION ? 'agency' : 'period_type';
            $min   = $data['bracket_min'];
            $max   = $data['bracket_max'] ?? null;

            // Brackets are [min, max): they overlap when each starts before the other ends
            $query = $model::query()
                ->where($group, $data[$group])
                ->overlappingDates($from, $to)
                ->when($max !== null, fn (Builder $q) => $q->where('bracket_min', '<', $max))
                ->where(function (Builder $q) use ($min) {
                    $q->whereNull('bracket_max')->orWhere('bracket_max', '>', $min);
                });
        } elseif ($slug === Tables::RATE) {
            $query = RateTable::query()
                ->where('day_type', $data['day_type'])
                ->where('component', $data['component'])
                ->overlappingDates($from, $to);
        }

        if ($query === null) {
            return; // deduction and earning types: the name is unique, there are no brackets
        }

        $other = $query->when($ignoreId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreId))->first();

        if ($other) {
            throw new DomainException(
                'This row overlaps an existing row (' . $this->describe($slug, $other) . '). '
                . 'Retire the old row first, or change the brackets or dates.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    private function describe(string $slug, Model $row): string
    {
        $dates = $row->effective_from->format('M j, Y') . ' to '
            . ($row->effective_to ? $row->effective_to->format('M j, Y') : 'no end');

        if ($slug === Tables::RATE) {
            return (RateTable::DAY_TYPES[$row->day_type] ?? $row->day_type) . ', '
                . (RateTable::COMPONENTS[$row->component] ?? $row->component) . ', ' . $dates;
        }

        $label = $slug === Tables::CONTRIBUTION
            ? (ContributionTable::AGENCIES[$row->agency] ?? $row->agency)
            : (TaxTable::PERIOD_TYPES[$row->period_type] ?? $row->period_type);

        $max = $row->bracket_max === null ? 'no limit' : Money::format($row->bracket_max);

        return $label . ' ' . Money::format($row->bracket_min) . ' to ' . $max . ', ' . $dates;
    }

    /**
     * What goes into the audit log for a row.
     *
     * @return array<string, mixed>
     */
    private function snapshot(string $slug, Model $row, string $change): array
    {
        return ['table' => Tables::get($slug)['label'], 'change' => $change]
            + Arr::only($row->attributesToArray(), Tables::get($slug)['fields']);
    }

    /** True when a stored value and a submitted value are not the same (numbers compare as numbers). */
    private function differs(mixed $stored, mixed $submitted): bool
    {
        if ($stored instanceof \DateTimeInterface) {
            $stored = $stored->format('Y-m-d');
        }

        if (is_bool($stored) || is_bool($submitted)) {
            return (bool) $stored !== (bool) $submitted;
        }

        if ($stored === null || $submitted === null) {
            return $stored !== $submitted;
        }

        if (is_numeric($stored) && is_numeric($submitted)) {
            return abs((float) $stored - (float) $submitted) > 0.00001;
        }

        return (string) $stored !== (string) $submitted;
    }
}