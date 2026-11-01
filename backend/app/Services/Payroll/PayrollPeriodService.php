<?php

namespace App\Services\Payroll;

use App\Models\PayrollPeriod;
use App\Support\Payroll\PayrollAudit;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Payroll periods (step P2): create one, generate a whole year, change the dates, open and close.
 * Every action is audited (period_created, period_updated, period_opened, period_closed).
 *
 * Rules (the form requests check the dates, this class checks the rest):
 *  - periods never overlap, and the pay date is not before the period end
 *  - only a Draft or Open period can change its dates
 *  - only one period can be "Under Review" at a time (assertNoOtherInReview, used when a run is submitted, step P6)
 *  - the status only moves through PayrollPeriod::transitionTo()
 */
class PayrollPeriodService
{
    public function __construct(private readonly PayrollSettings $settings)
    {
    }

    /** @param array<string, mixed> $data period_type, period_start, period_end, pay_date (validated) */
    public function create(Request $request, array $data): PayrollPeriod
    {
        return DB::transaction(function () use ($request, $data) {
            $period = PayrollPeriod::create($data + ['created_by' => $request->user()?->id]);

            PayrollAudit::record($request, PayrollAudit::PERIOD_CREATED, $period, null, $this->snapshot($period));

            return $period;
        });
    }

    /** @param array<string, mixed> $data period_type, period_start, period_end, pay_date (validated) */
    public function update(Request $request, PayrollPeriod $period, array $data): PayrollPeriod
    {
        return DB::transaction(function () use ($request, $period, $data) {
            $old = $this->snapshot($period);

            $period->fill($data);

            if (! $period->isDirty()) {
                return $period;
            }

            $period->save();

            PayrollAudit::record($request, PayrollAudit::PERIOD_UPDATED, $period, $old, $this->snapshot($period));

            return $period;
        });
    }

    /**
     * Create every period of a year as Drafts. A period that would overlap an existing one is skipped.
     * Semi-monthly follows "first cut-off ends on day" and the pay date follows "pay date after period end"
     * from Payroll Settings (A1), unless a different offset is given.
     *
     * @return array{created: int, skipped: int}
     */
    public function generateYear(Request $request, int $year, string $type, ?int $payDayOffset = null): array
    {
        $settings = $this->settings->allOn("{$year}-01-01");
        $offset   = $payDayOffset ?? (int) $settings['pay_date_delay_days'];
        $plan     = self::plan($year, $type, (int) $settings['cutoff_first_end_day'], $offset);

        return DB::transaction(function () use ($request, $type, $plan) {
            $created = 0;
            $skipped = 0;

            foreach ($plan as $row) {
                $overlaps = PayrollPeriod::query()
                    ->whereDate('period_start', '<=', $row['period_end'])
                    ->whereDate('period_end', '>=', $row['period_start'])
                    ->exists();

                if ($overlaps) {
                    $skipped++;

                    continue;
                }

                $period = PayrollPeriod::create($row + ['period_type' => $type, 'created_by' => $request->user()?->id]);

                PayrollAudit::record($request, PayrollAudit::PERIOD_CREATED, $period, null, $this->snapshot($period) + ['generated' => true]);

                $created++;
            }

            return ['created' => $created, 'skipped' => $skipped];
        });
    }

    /** Draft -> Open: payroll can start working on it. */
    public function open(Request $request, PayrollPeriod $period): PayrollPeriod
    {
        return DB::transaction(function () use ($request, $period) {
            $old = ['status' => $period->status];

            $period->transitionTo(PayrollPeriod::STATUS_OPEN);

            PayrollAudit::record($request, PayrollAudit::PERIOD_OPENED, $period, $old, ['status' => $period->status]);

            return $period;
        });
    }

    /** Released -> Closed: final, nothing changes after this. */
    public function close(Request $request, PayrollPeriod $period): PayrollPeriod
    {
        return DB::transaction(function () use ($request, $period) {
            $old = ['status' => $period->status];

            $period->transitionTo(PayrollPeriod::STATUS_CLOSED, ['closed_at' => now()]);

            PayrollAudit::record($request, PayrollAudit::PERIOD_CLOSED, $period, $old, ['status' => $period->status]);

            return $period;
        });
    }

    /**
     * Only one period can be Under Review at a time. Call this before a run is submitted (step P6).
     *
     * @throws DomainException
     */
    public function assertNoOtherInReview(PayrollPeriod $period): void
    {
        $other = PayrollPeriod::query()
            ->where('status', PayrollPeriod::STATUS_UNDER_REVIEW)
            ->whereKeyNot($period->getKey())
            ->first();

        if ($other) {
            throw new DomainException(
                'The payroll of ' . $other->period_start->format('M j') . ' to ' . $other->period_end->format('M j, Y')
                . ' is still under review. Only one period can be reviewed at a time.'
            );
        }
    }

    /**
     * The periods of a year, without touching the database.
     *
     * @return array<int, array{period_start: string, period_end: string, pay_date: string}>
     */
    public static function plan(int $year, string $type, int $firstCutoffEndDay, int $payDayOffset): array
    {
        $rows = [];
        $add  = function (Carbon $start, Carbon $end) use (&$rows, $payDayOffset) {
            $rows[] = [
                'period_start' => $start->toDateString(),
                'period_end'   => $end->toDateString(),
                'pay_date'     => $end->copy()->addDays($payDayOffset)->toDateString(),
            ];
        };

        if ($type === PayrollPeriod::TYPE_WEEKLY) {
            // Monday to Sunday weeks; the first and last week are cut at 1 Jan and 31 Dec
            $yearEnd = Carbon::create($year, 12, 31)->startOfDay();
            $start   = Carbon::create($year, 1, 1)->startOfDay();

            while ($start->lte($yearEnd)) {
                $end = $start->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay();
                $add($start->copy(), $end->gt($yearEnd) ? $yearEnd->copy() : $end);
                $start = $end->copy()->addDay();
            }

            return $rows;
        }

        for ($month = 1; $month <= 12; $month++) {
            $first = Carbon::create($year, $month, 1)->startOfDay();
            $last  = $first->copy()->endOfMonth()->startOfDay();

            if ($type === PayrollPeriod::TYPE_SEMI_MONTHLY) {
                $cut = $first->copy()->day(min($firstCutoffEndDay, 28));
                $add($first->copy(), $cut->copy());
                $add($cut->copy()->addDay(), $last->copy());
            } else {
                $add($first->copy(), $last->copy());
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function snapshot(PayrollPeriod $period): array
    {
        return [
            'period_type'  => $period->period_type,
            'period_start' => $period->period_start->toDateString(),
            'period_end'   => $period->period_end->toDateString(),
            'pay_date'     => $period->pay_date->toDateString(),
            'status'       => $period->status,
        ];
    }
}