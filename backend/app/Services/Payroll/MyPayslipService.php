<?php

namespace App\Services\Payroll;

use App\Models\EmployeeInformation;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\User;
use App\Support\Payroll\PayrollAudit;
use Illuminate\Http\Request;

/**
 * Payroll step E1: "My Payslip", the same for every role.
 * A person only ever sees their OWN payslips, and only after the period is released.
 * (The "All Payslips" screens of HR, Admin and Payroll are separate steps.)
 */
class MyPayslipService
{
    public function __construct(private readonly PayslipService $payslips)
    {
    }

    /** Own payslip and released: the only payslips this page serves. */
    public static function canOpen(User $user, Payslip $payslip): bool
    {
        return $payslip->isReleased() && $payslip->employee?->user_id === $user->id;
    }

    /**
     * Released payslips of the signed-in user, newest period first.
     *
     * @return array{years: array<int, int>, payslips: array<int, array<string, mixed>>}
     */
    public function list(User $user, ?int $year, ?int $month): array
    {
        $employeeIds = EmployeeInformation::query()->withTrashed()->where('user_id', $user->id)->pluck('id');

        $base = Payslip::query()->whereIn('employee_id', $employeeIds)->whereNotNull('released_at');

        $years = PayrollPeriod::query()
            ->whereIn('id', (clone $base)->pluck('payroll_period_id'))
            ->get(['id', 'period_end'])
            ->map(fn (PayrollPeriod $p) => $p->period_end->year)
            ->unique()->sortDesc()->values()->all();

        $rows = (clone $base)
            ->with('period')
            ->when($year || $month, fn ($q) => $q->whereHas('period', function ($p) use ($year, $month) {
                $year && $p->whereYear('period_end', $year);
                $month && $p->whereMonth('period_end', $month);
            }))
            ->orderByDesc(PayrollPeriod::query()->select('period_end')->whereColumn('payroll_periods.id', 'payslips.payroll_period_id'))
            ->get()
            ->map(fn (Payslip $s) => [
                'id'              => $s->id,
                'period_start'    => $s->period->period_start->toDateString(),
                'period_end'      => $s->period->period_end->toDateString(),
                'pay_date'        => $s->period->pay_date?->toDateString(),
                'gross'           => $s->data['totals']['gross'] ?? null,
                'net'             => $s->data['totals']['net'] ?? null,
                'released_at'     => $s->released_at?->toIso8601String(),
                'first_viewed_at' => $s->first_viewed_at?->toIso8601String(),
                'is_new'          => $s->first_viewed_at === null,
                'reissue_count'   => $s->reissue_count,
            ])
            ->values()
            ->all();

        return ['years' => $years, 'payslips' => $rows];
    }

    /**
     * The payslip contents for the screen (the saved copy). The view is logged and the first view is remembered.
     *
     * @return array<string, mixed>
     */
    public function show(Request $request, Payslip $payslip): array
    {
        if ($payslip->first_viewed_at === null) {
            $payslip->forceFill(['first_viewed_at' => now()])->save();
        }

        PayrollAudit::record($request, PayrollAudit::PAYSLIP_VIEWED, $payslip, null, [
            'employee_id' => $payslip->employee_id,
            'owner'       => true,
            'released'    => true,
            'on_screen'   => true,
        ]);

        return [
            'id'              => $payslip->id,
            'released_at'     => $payslip->released_at?->toIso8601String(),
            'first_viewed_at' => $payslip->first_viewed_at?->toIso8601String(),
            'data'            => $payslip->data,
        ];
    }

    /**
     * The PDF for opening, printing (inline) or downloading. The view or download is logged.
     *
     * @return array{content: string, filename: string}
     */
    public function file(Request $request, Payslip $payslip, bool $download): array
    {
        return $this->payslips->open($request, $payslip, $download ? 'download' : 'view');
    }
}