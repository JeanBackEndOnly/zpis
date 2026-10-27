<?php

namespace App\Services\Payroll;

use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Support\Payroll\PayrollAudit;
use App\Support\Payroll\PayrollSettingDefinitions as Definitions;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The one way to read and change payroll settings (step A1).
 *
 *   app(PayrollSettings::class)->valueOn('hours_per_day', '2026-06-15');   // "8.00"
 *   app(PayrollSettings::class)->allOn($period->period_end);               // every setting in force on that date
 *
 * Reading: the value in force on a date is the row with the latest effective_from that is not after that date.
 * A setting with no row at all falls back to its starting value in PayrollSettingDefinitions.
 *
 * Changing: change() adds a row with a new effective date (history is kept) and writes the audit log with the
 * old and new value and the reason. A change cannot start inside or before a period that is already approved.
 */
class PayrollSettings
{
    /** The value of one setting on a date (default: today). */
    public function valueOn(string $key, CarbonInterface|string|null $date = null): mixed
    {
        $row = PayrollSetting::query()
            ->where('key', $key)
            ->whereDate('effective_from', '<=', $this->day($date))
            ->orderByDesc('effective_from')
            ->first();

        return $row ? Definitions::decode($key, $row->value) : Definitions::default($key);
    }

    /**
     * Every setting in force on a date, as key => typed value.
     *
     * @return array<string, mixed>
     */
    public function allOn(CarbonInterface|string|null $date = null): array
    {
        $values = [];

        foreach (Definitions::keys() as $key) {
            $values[$key] = Definitions::default($key);
        }

        PayrollSetting::query()
            ->whereDate('effective_from', '<=', $this->day($date))
            ->orderBy('effective_from')
            ->get()
            ->each(function (PayrollSetting $row) use (&$values) {
                if (Definitions::has($row->key)) {
                    $values[$row->key] = Definitions::decode($row->key, $row->value);
                }
            });

        return $values;
    }

    /**
     * The row in force on a date for each setting, keyed by setting key (a setting with no row is missing).
     *
     * @return Collection<string, PayrollSetting>
     */
    public function rowsOn(CarbonInterface|string|null $date = null): Collection
    {
        return PayrollSetting::query()
            ->with('updater:id,first_name,middle_name,last_name,suffix')
            ->whereDate('effective_from', '<=', $this->day($date))
            ->orderBy('effective_from')
            ->get()
            ->keyBy('key');
    }

    /**
     * The next change that has not started yet, for each setting (the earliest one), keyed by setting key.
     *
     * @return Collection<string, PayrollSetting>
     */
    public function upcoming(CarbonInterface|string|null $date = null): Collection
    {
        return PayrollSetting::query()
            ->with('updater:id,first_name,middle_name,last_name,suffix')
            ->whereDate('effective_from', '>', $this->day($date))
            ->orderBy('effective_from')
            ->get()
            ->unique('key')
            ->keyBy('key');
    }

    /**
     * Every value a setting has had, newest start date first.
     *
     * @return Collection<int, PayrollSetting>
     */
    public function history(string $key): Collection
    {
        return PayrollSetting::query()
            ->with('updater:id,first_name,middle_name,last_name,suffix')
            ->where('key', $key)
            ->orderByDesc('effective_from')
            ->get();
    }

    /**
     * Save a new value of a setting from an effective date, and audit it.
     *
     * @throws DomainException when the change is not allowed (message is safe to show)
     * @throws \InvalidArgumentException when the value is not allowed (message is safe to show)
     */
    public function change(Request $request, string $key, mixed $value, string $effectiveFrom, string $reason): PayrollSetting
    {
        $typed   = Definitions::normalize($key, $value);
        $encoded = Definitions::encode($key, $typed);

        $this->assertDateAllowed($effectiveFrom);

        return DB::transaction(function () use ($request, $key, $typed, $encoded, $effectiveFrom, $reason) {
            // Lock the rows of this setting so two admins cannot save at the same moment
            PayrollSetting::query()->where('key', $key)->lockForUpdate()->get();

            $same = PayrollSetting::query()
                ->where('key', $key)
                ->whereDate('effective_from', $effectiveFrom)
                ->first();

            // What was in force on that date before this change
            $oldTyped = $same
                ? Definitions::decode($key, $same->value)
                : $this->valueOn($key, $effectiveFrom);

            if (Definitions::encode($key, $oldTyped) === $encoded) {
                throw new DomainException('This setting already has that value from that date. Nothing was changed.');
            }

            if ($same) {
                $same->forceFill([
                    'value'      => $encoded,
                    'updated_by' => $request->user()?->id,
                    'reason'     => $reason,
                ])->save();

                $row = $same;
            } else {
                $row = PayrollSetting::create([
                    'key'            => $key,
                    'value'          => $encoded,
                    'effective_from' => $effectiveFrom,
                    'updated_by'     => $request->user()?->id,
                    'reason'         => $reason,
                ]);
            }

            PayrollAudit::record(
                $request,
                PayrollAudit::SETTING_CHANGED,
                $row,
                ['setting' => $key, 'value' => $oldTyped],
                ['setting' => $key, 'value' => $typed, 'effective_from' => $effectiveFrom],
                $reason,
            );

            return $row->fresh('updater');
        });
    }

    /**
     * A change cannot start on or before the end of a period that is already approved, released or closed:
     * that period is locked and must not read different rules.
     *
     * @throws DomainException
     */
    public function assertDateAllowed(string $effectiveFrom): void
    {
        $lockedUntil = PayrollPeriod::query()->locked()->max('period_end');

        if ($lockedUntil !== null && $effectiveFrom <= Carbon::parse($lockedUntil)->toDateString()) {
            throw new DomainException(
                'The date must be after '
                . Carbon::parse($lockedUntil)->format('M j, Y')
                . ', the end of the last approved payroll period.'
            );
        }
    }

    private function day(CarbonInterface|string|null $date): string
    {
        if ($date === null) {
            return Carbon::today()->toDateString();
        }

        return $date instanceof CarbonInterface ? $date->toDateString() : Carbon::parse($date)->toDateString();
    }
}