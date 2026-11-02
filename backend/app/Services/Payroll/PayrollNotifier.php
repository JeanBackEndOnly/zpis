<?php

namespace App\Services\Payroll;

use App\Models\EmployeeInformation;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Notifications\PayrollEvent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Payroll step A4: the alerts sent when a run is approved, rejected or released.
 * (Step X1 adds the remaining ones: readiness issues and "submitted for approval".)
 */
class PayrollNotifier
{
    /** "Jun 1 - Jun 15, 2026" */
    public static function label(PayrollPeriod $period): string
    {
        return $period->period_start->format('M j') . ' - ' . $period->period_end->format('M j, Y');
    }

    /** Every employee that got a payslip is told it is available. */
    public function payslipsReleased(PayrollPeriod $period, Collection $payslips): void
    {
        $userIds = EmployeeInformation::query()->withTrashed()
            ->whereIn('id', $payslips->pluck('employee_id')->unique())
            ->pluck('user_id')->filter()->unique();

        $users = User::query()->whereIn('id', $userIds)->get();

        if ($users->isEmpty()) {
            return;
        }

        Notification::send($users, new PayrollEvent([
            'type'              => 'payslip_available',
            'title'             => 'Payslip available',
            'message'           => 'Your payslip for ' . self::label($period) . ' is now available.',
            'severity'          => 'info',
            'alert_date'        => now()->toDateString(),
            'for_self'          => true,
            'payroll_period_id' => $period->id,
        ]));
    }

    /** The people who prepared the run hear that it was approved or rejected (with the remark). */
    public function runDecided(PayrollPeriod $period, bool $approved, ?string $remark): void
    {
        $this->toPreparers($period, new PayrollEvent([
            'type'              => $approved ? 'payroll_approved' : 'payroll_rejected',
            'title'             => $approved ? 'Payroll approved' : 'Payroll rejected',
            'message'           => 'The run for ' . self::label($period) . ($approved ? ' was approved.' : ' was rejected.')
                . ($remark ? ' Remark: ' . $remark : ''),
            'severity'          => $approved ? 'info' : 'warning',
            'alert_date'        => now()->toDateString(),
            'for_self'          => false,
            'payroll_period_id' => $period->id,
        ]));
    }

    public function periodReleased(PayrollPeriod $period): void
    {
        $this->toPreparers($period, new PayrollEvent([
            'type'              => 'payroll_released',
            'title'             => 'Payroll released',
            'message'           => 'The run for ' . self::label($period) . ' was released and the payslips were published.',
            'severity'          => 'info',
            'alert_date'        => now()->toDateString(),
            'for_self'          => false,
            'payroll_period_id' => $period->id,
        ]));
    }

    private function toPreparers(PayrollPeriod $period, PayrollEvent $notification): void
    {
        $users = User::query()
            ->whereIn('id', array_filter([$period->submitted_by, $period->created_by]))
            ->get();

        if ($users->isNotEmpty()) {
            Notification::send($users, $notification);
        }
    }
}