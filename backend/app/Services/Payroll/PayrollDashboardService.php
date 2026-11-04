<?php

namespace App\Services\Payroll;

use App\Models\PayrollAttendanceSummary;
use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Support\Payroll\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Payroll step P11: the opening view of the Payroll group.
 *
 * Shows ONE period (the current one, or the one picked on the screen):
 *   - its status and dates
 *   - headcount, total gross, deductions and net (from the saved results, held employees left out)
 *   - the items from the readiness check that still block the run
 *   - the most recent runs
 *
 * The current period is the oldest period that is still being worked on (Open, Computed, Under Review,
 * Approved). With none of those, it is the period that covers today, then the latest period.
 * Nothing is written here.
 */
class PayrollDashboardService
{
    private const WORKING = [
        PayrollPeriod::STATUS_OPEN,
        PayrollPeriod::STATUS_COMPUTED,
        PayrollPeriod::STATUS_UNDER_REVIEW,
        PayrollPeriod::STATUS_APPROVED,
    ];

    public function __construct(
        private readonly AttendanceProcessor $attendance,
        private readonly PayrollRunService $run,
    ) {
    }

    /** @return array<string, mixed> */
    public function summary(?int $periodId = null): array
    {
        $period = $periodId ? PayrollPeriod::query()->find($periodId) : $this->currentPeriod();

        $base = [
            'periods'     => $this->periodOptions(),
            'recent_runs' => collect($this->run->history(1, 5)['data'])->values()->all(),
        ];

        if (! $period) {
            return $base + [
                'period'               => null,
                'headcount'            => null,
                'totals'               => null,
                'readiness'            => null,
                'attendance_processed' => 0,
                'progress'             => null,
            ];
        }

        $details = $period->details()->get([
            'id', 'held', 'gross_pay', 'total_deductions', 'net_pay',
            'employer_sss', 'employer_philhealth', 'employer_pagibig',
        ]);

        return $base + [
            'period'               => $this->periodInfo($period),
            'headcount'            => $this->headcount($period, $details),
            'totals'               => $this->totals($details),
            'readiness'            => $period->isComputable() ? $this->readiness($period) : null,
            'attendance_processed' => PayrollAttendanceSummary::query()->where('payroll_period_id', $period->id)->count(),
            'progress'             => PayrollRunProgress::get($period->id),
        ];
    }

    private function currentPeriod(): ?PayrollPeriod
    {
        $working = PayrollPeriod::query()
            ->whereIn('status', self::WORKING)
            ->orderBy('period_start')
            ->first();

        if ($working) {
            return $working;
        }

        $today = Carbon::today()->toDateString();

        return PayrollPeriod::query()
            ->whereDate('period_start', '<=', $today)
            ->whereDate('period_end', '>=', $today)
            ->first()
            ?? PayrollPeriod::query()->orderByDesc('period_end')->first();
    }

    /** @return array<int, array<string, mixed>> */
    private function periodOptions(): array
    {
        return PayrollPeriod::query()
            ->orderByDesc('period_start')
            ->limit(36)
            ->get(['id', 'period_start', 'period_end', 'status'])
            ->map(fn (PayrollPeriod $p) => [
                'id'           => $p->id,
                'period_start' => $p->period_start->toDateString(),
                'period_end'   => $p->period_end->toDateString(),
                'status'       => $p->status,
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function periodInfo(PayrollPeriod $period): array
    {
        return [
            'id'               => $period->id,
            'period_start'     => $period->period_start->toDateString(),
            'period_end'       => $period->period_end->toDateString(),
            'pay_date'         => $period->pay_date?->toDateString(),
            'period_type'      => $period->period_type,
            'status'           => $period->status,
            'submitted_at'     => $period->submitted_at?->toIso8601String(),
            'approved_at'      => $period->approved_at?->toIso8601String(),
            'released_at'      => $period->released_at?->toIso8601String(),
            'rejection_remark' => $period->status === PayrollPeriod::STATUS_COMPUTED ? $period->rejection_remark : null,
        ];
    }

    /**
     * @param  Collection<int, PayrollDetail>  $details
     * @return array<string, int>
     */
    private function headcount(PayrollPeriod $period, Collection $details): array
    {
        $expected = $this->attendance->employees($period)->count();
        $computed = $details->count();
        $held     = $details->where('held', true)->count();

        return [
            'expected'     => $expected,
            'computed'     => $computed,
            'held'         => $held,
            'paid'         => $computed - $held,
            'not_computed' => max(0, $expected - $computed),
        ];
    }

    /**
     * @param  Collection<int, PayrollDetail>  $details
     * @return array<string, string>|null  null while nothing is computed
     */
    private function totals(Collection $details): ?array
    {
        if ($details->isEmpty()) {
            return null;
        }

        $active = $details->where('held', false);

        return [
            'gross'          => Money::sum($active->pluck('gross_pay')),
            'deductions'     => Money::sum($active->pluck('total_deductions')),
            'net'            => Money::sum($active->pluck('net_pay')),
            'employer_share' => Money::sum(
                $active->flatMap(fn (PayrollDetail $d) => [$d->employer_sss, $d->employer_philhealth, $d->employer_pagibig])
            ),
        ];
    }

    /**
     * The readiness check, grouped by kind of problem so the screen stays short.
     *
     * @return array<string, mixed>
     */
    private function readiness(PayrollPeriod $period): array
    {
        $check  = $this->attendance->readiness($period);
        $groups = [];

        foreach ($check['employees'] as $employee) {
            foreach ($employee['issues'] as $issue) {
                $key = $issue['code'] . '|' . $issue['severity'];

                $groups[$key] ??= [
                    'code'     => $issue['code'],
                    'severity' => $issue['severity'],
                    'count'    => 0,
                    'sample'   => $issue['message'],
                ];
                $groups[$key]['count']++;
            }
        }

        $blockers = collect($groups)
            ->sortBy([
                fn ($a, $b) => ($a['severity'] === 'blocking' ? 0 : 1) <=> ($b['severity'] === 'blocking' ? 0 : 1),
                fn ($a, $b) => $b['count'] <=> $a['count'],
            ])
            ->values()
            ->all();

        $employees = collect($check['employees'])
            ->map(function (array $e) {
                $issues   = collect($e['issues']);
                $blocking = $issues->where('severity', 'blocking');

                return [
                    'employee_id'   => $e['employee_id'],
                    'employment_id' => $e['employment_id'],
                    'full_name'     => $e['full_name'],
                    'blocking'      => $blocking->count(),
                    'warnings'      => $issues->count() - $blocking->count(),
                    'messages'      => $blocking->pluck('message')->take(3)->values()->all(),
                ];
            })
            ->filter(fn (array $e) => $e['blocking'] > 0)
            ->take(6)
            ->values()
            ->all();

        return [
            'ready'             => $check['ready'],
            'employees_checked' => $check['employees_checked'],
            'blocking'          => $check['blocking'],
            'warnings'          => $check['warnings'],
            'blockers'          => $blockers,
            'employees'         => $employees,
        ];
    }
}