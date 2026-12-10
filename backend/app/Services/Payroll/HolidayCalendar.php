<?php

namespace App\Services\Payroll;

use App\Models\Department;
use App\Models\Holiday;
use App\Models\PayrollPeriod;
use App\Support\Payroll\PayrollAudit;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The one way to read and change the holiday calendar (step A2).
 *
 * Reading (used by payroll steps P3 and P5):
 *   $calendar->on('2026-12-25', $employee->department_id);            // Holiday or null
 *   $calendar->between('2026-12-01', '2026-12-15', $departmentId);    // ['2026-12-08' => Holiday, ...]
 * If a date has both a holiday for everyone and one for the employee's department, the department's wins.
 *
 * Changing: add, edit, remove and copy a year. Every change is audited (action "holiday_changed") and a date
 * inside an approved, released or closed payroll period can never be added, moved or removed, so a holiday
 * change never alters a period that is already approved.
 */
class HolidayCalendar
{
    /** The holiday that applies to an employee of $departmentId on $date, or null. */
    public function on(CarbonInterface|string $date, ?int $departmentId = null): ?Holiday
    {
        $rows = Holiday::query()
            ->forDepartment($departmentId)
            ->whereDate('holiday_date', $this->day($date))
            ->get();

        return $this->pick($rows);
    }

    /**
     * Holidays between two dates (inclusive) that apply to a department, keyed by date.
     *
     * @return array<string, Holiday>
     */
    public function between(CarbonInterface|string $from, CarbonInterface|string $to, ?int $departmentId = null): array
    {
        $rows = Holiday::query()
            ->forDepartment($departmentId)
            ->whereDate('holiday_date', '>=', $this->day($from))
            ->whereDate('holiday_date', '<=', $this->day($to))
            ->get()
            ->groupBy(fn (Holiday $h) => $h->holiday_date->toDateString());

        $byDate = [];

        foreach ($rows as $date => $sameDay) {
            $byDate[$date] = $this->pick($sameDay);
        }

        ksort($byDate);

        return $byDate;
    }

    /**
     * Add a holiday.
     *
     * @param  array{holiday_date: string, name: string, type: string, scope: string, department_id?: int|null}  $data
     *
     * @throws DomainException when the date is locked or the holiday already exists
     */
    public function create(Request $request, array $data): Holiday
    {
        $this->assertDateEditable($data['holiday_date']);

        return DB::transaction(function () use ($request, $data) {
            $this->assertNoDuplicate($data['holiday_date'], $this->departmentOf($data));

            $holiday = Holiday::create($data + [
                'created_by' => $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ]);

            PayrollAudit::record(
                $request,
                PayrollAudit::HOLIDAY_CHANGED,
                $holiday,
                null,
                ['change' => 'added'] + $this->snapshot($holiday),
            );

            return $holiday->fresh(['department']);
        });
    }

    /**
     * Edit a holiday. Both the old date and the new date must be outside a locked period.
     *
     * @param  array{holiday_date: string, name: string, type: string, scope: string, department_id?: int|null}  $data
     *
     * @throws DomainException
     */
    public function update(Request $request, Holiday $holiday, array $data): Holiday
    {
        $this->assertDateEditable($holiday->holiday_date->toDateString());
        $this->assertDateEditable($data['holiday_date']);

        return DB::transaction(function () use ($request, $holiday, $data) {
            $this->assertNoDuplicate($data['holiday_date'], $this->departmentOf($data), $holiday->id);

            $old = $this->snapshot($holiday);

            $holiday->fill($data);

            // Nothing the person can see changed: no save, no audit row
            if (! $holiday->isDirty(['holiday_date', 'name', 'type', 'scope', 'department_id'])) {
                return $holiday->fresh(['department']);
            }

            $holiday->updated_by = $request->user()?->id;
            $holiday->save();

            PayrollAudit::record(
                $request,
                PayrollAudit::HOLIDAY_CHANGED,
                $holiday,
                ['change' => 'edited'] + $old,
                ['change' => 'edited'] + $this->snapshot($holiday),
            );

            return $holiday->fresh(['department']);
        });
    }

    /**
     * Remove a holiday (the audit row keeps its name, date and type).
     *
     * @throws DomainException
     */
    public function delete(Request $request, Holiday $holiday): void
    {
        $this->assertDateEditable($holiday->holiday_date->toDateString());

        DB::transaction(function () use ($request, $holiday) {
            $old = $this->snapshot($holiday);

            // The audit row is written first, while the record still exists
            PayrollAudit::record(
                $request,
                PayrollAudit::HOLIDAY_CHANGED,
                $holiday,
                ['change' => 'removed'] + $old,
                null,
            );

            $holiday->delete();
        });
    }

    /**
     * Copy the holidays of one year into another (same month and day).
     * Holidays that already exist on the new date, and dates inside a locked period, are skipped.
     * Holidays that move every year (Holy Week, Eid) land on the wrong day: edit them after copying.
     *
     * @return array{created: int, skipped: int}
     */
    public function copyYear(Request $request, int $fromYear, int $toYear): array
    {
        $created = 0;
        $skipped = 0;

        $source = Holiday::query()->inYear($fromYear)->orderBy('holiday_date')->get();

        DB::transaction(function () use ($request, $source, $fromYear, $toYear, &$created, &$skipped) {
            foreach ($source as $holiday) {
                $month = (int) $holiday->holiday_date->format('n');
                $day   = (int) $holiday->holiday_date->format('j');

                // 29 February does not exist in every year
                if (! checkdate($month, $day, $toYear)) {
                    $skipped++;

                    continue;
                }

                $date = sprintf('%04d-%02d-%02d', $toYear, $month, $day);

                if ($this->lockedPeriodOn($date) || $this->exists($date, $holiday->department_id)) {
                    $skipped++;

                    continue;
                }

                $copy = Holiday::create([
                    'holiday_date'  => $date,
                    'name'          => $holiday->name,
                    'type'          => $holiday->type,
                    'scope'         => $holiday->scope,
                    'department_id' => $holiday->department_id,
                    'created_by'    => $request->user()?->id,
                    'updated_by'    => $request->user()?->id,
                ]);

                PayrollAudit::record(
                    $request,
                    PayrollAudit::HOLIDAY_CHANGED,
                    $copy,
                    null,
                    ['change' => "copied from {$fromYear}"] + $this->snapshot($copy),
                );

                $created++;
            }
        });

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * A date inside an approved, released or closed payroll period can no longer change.
     *
     * @throws DomainException
     */
    public function assertDateEditable(CarbonInterface|string $date): void
    {
        $period = $this->lockedPeriodOn($this->day($date));

        if ($period) {
            throw new DomainException(
                'The date ' . Carbon::parse($this->day($date))->format('M j, Y')
                . ' is inside the payroll period of ' . $period->period_start->format('M j')
                . ' to ' . $period->period_end->format('M j, Y')
                . ', which is already approved. Holidays inside it can no longer change.'
            );
        }
    }

    /**
     * @throws DomainException
     */
    private function assertNoDuplicate(string $date, ?int $departmentId, ?int $ignoreId = null): void
    {
        if ($this->exists($date, $departmentId, $ignoreId)) {
            throw new DomainException(
                $departmentId === null
                    ? 'There is already a holiday for everyone on that date.'
                    : 'That department already has a holiday on that date.'
            );
        }
    }

    private function exists(string $date, ?int $departmentId, ?int $ignoreId = null): bool
    {
        return Holiday::query()
            ->whereDate('holiday_date', $date)
            ->when(
                $departmentId === null,
                fn ($q) => $q->whereNull('department_id'),
                fn ($q) => $q->where('department_id', $departmentId),
            )
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }

    private function lockedPeriodOn(string $date): ?PayrollPeriod
    {
        return PayrollPeriod::query()->locked()->containingDate($date)->first();
    }

    /** @param  array<string, mixed>  $data */
    private function departmentOf(array $data): ?int
    {
        return ($data['scope'] ?? Holiday::SCOPE_ALL) === Holiday::SCOPE_DEPARTMENT
            ? (isset($data['department_id']) ? (int) $data['department_id'] : null)
            : null;
    }

    /**
     * What goes into the audit log for a holiday.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Holiday $holiday): array
    {
        return [
            'holiday_date' => $holiday->holiday_date->toDateString(),
            'name'         => $holiday->name,
            'type'         => $holiday->type,
            'scope'        => $holiday->scope,
            'department'   => $holiday->scope === Holiday::SCOPE_DEPARTMENT
                ? (Department::withTrashed()->find($holiday->department_id)?->department_name ?? '#' . $holiday->department_id)
                : 'All departments',
        ];
    }

    /**
     * A date with a department holiday and a holiday for everyone: the department's one wins.
     *
     * @param  Collection<int, Holiday>  $rows
     */
    private function pick(Collection $rows): ?Holiday
    {
        return $rows->first(fn (Holiday $h) => $h->department_id !== null) ?? $rows->first();
    }

    private function day(CarbonInterface|string $date): string
    {
        return $date instanceof CarbonInterface ? $date->toDateString() : Carbon::parse($date)->toDateString();
    }
}