<?php

namespace App\Services\Payroll;

use App\Models\Deduction;
use App\Models\DeductionPayment;
use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Support\Payroll\Money;
use App\Support\Payroll\PayrollAudit;
use App\Support\Payroll\PersonName;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Payroll step A4, Payroll Approvals (Admin).
 *
 *   approve   Under Review -> Approved   (attendance, leave and overtime of the period are locked from here)
 *   reject    Under Review -> Computed   (remark required, Payroll fixes the run)
 *   release   Approved -> Released       locks the period, runs the loan balances down (ledger), makes and
 *                                        publishes the payslips, sends the notifications
 *   reopen    Released -> Computed       reason required, logged as an override; the ledger lines of the period
 *                                        are reversed so balances go back, Payroll recomputes and resubmits
 *
 * The preparer of a run (the one who created or submitted it) can never approve, reject or release it:
 * that is enforced by PayrollPeriodPolicy and checked again by the requests.
 * Payslips of a reopened period stay visible until the corrected run is released again (release makes them anew).
 */
class PayrollApprovalService
{
    public const WAITING = [PayrollPeriod::STATUS_UNDER_REVIEW, PayrollPeriod::STATUS_APPROVED];

    public function __construct(
        private readonly PayrollRunService $run,
        private readonly DeductionService $deductions,
        private readonly PayslipService $payslips,
        private readonly PayrollNotifier $notifier,
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | Rules (pure, tested without a database)
    |--------------------------------------------------------------------------
    */

    /**
     * @param  string  $action  approve | reject | release | reopen
     * @param  int  $included  results that are not on hold
     *
     * @throws DomainException
     */
    public static function guard(string $action, string $status, int $included = 1): void
    {
        $needs = [
            'approve' => PayrollPeriod::STATUS_UNDER_REVIEW,
            'reject'  => PayrollPeriod::STATUS_UNDER_REVIEW,
            'release' => PayrollPeriod::STATUS_APPROVED,
            'reopen'  => PayrollPeriod::STATUS_RELEASED,
        ];

        if (! isset($needs[$action])) {
            throw new InvalidArgumentException("Unknown payroll approval action \"{$action}\".");
        }

        if ($status !== $needs[$action]) {
            throw new DomainException(match ($action) {
                'approve' => "Only a run that is Under Review can be approved. This one is {$status}.",
                'reject'  => "Only a run that is Under Review can be rejected. This one is {$status}.",
                'release' => "Only an approved run can be released. This one is {$status}.",
                'reopen'  => "Only a released period can be reopened. This one is {$status}.",
            });
        }

        if (in_array($action, ['approve', 'release'], true) && $included < 1) {
            throw new DomainException('There is nobody to pay: every result is on hold or nothing was computed.');
        }
    }

    /**
     * What a result takes from each deduction or loan (written to the ledger at release).
     *
     * @param  array<int, array{direction?: string, deduction_id?: int|null, amount?: string}>  $items
     * @return array<int, string> deduction_id => amount
     */
    public static function ledgerLines(array $items): array
    {
        $out = [];

        foreach ($items as $i) {
            if (($i['direction'] ?? '') !== 'deduction' || empty($i['deduction_id'])) {
                continue;
            }

            if (Money::cents($i['amount'] ?? 0) <= 0) {
                continue;
            }

            $out[(int) $i['deduction_id']] = Money::add($out[(int) $i['deduction_id']] ?? '0.00', $i['amount']);
        }

        return $out;
    }

    /*
    |--------------------------------------------------------------------------
    | Screens
    |--------------------------------------------------------------------------
    */

    /**
     * The runs for the approvals screen.
     *
     * @param  string  $scope  waiting (default) | released | all
     * @return array<int, array<string, mixed>>
     */
    public function list(string $scope, ?User $user): array
    {
        $statuses = match ($scope) {
            'released' => [PayrollPeriod::STATUS_RELEASED, PayrollPeriod::STATUS_CLOSED],
            'all'      => [...self::WAITING, PayrollPeriod::STATUS_RELEASED, PayrollPeriod::STATUS_CLOSED],
            default    => self::WAITING,
        };

        return PayrollPeriod::query()
            ->whereIn('status', $statuses)
            ->with(['creator', 'submitter', 'approver', 'releaser', 'reopener'])
            ->orderBy('period_start')
            ->get()
            ->map(fn (PayrollPeriod $p) => $this->summary($p, $user))
            ->values()
            ->all();
    }

    /**
     * One run for review: the approval facts plus the totals and per-employee results of step P6.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function show(PayrollPeriod $period, array $filters, ?User $user): array
    {
        $period->loadMissing(['creator', 'submitter', 'approver', 'releaser', 'reopener']);

        return [
            'approval' => $this->summary($period, $user),
            'run'      => $this->run->overview($period, $filters, $user),
        ];
    }

    /** @return array<string, mixed> */
    public function summary(PayrollPeriod $p, ?User $user): array
    {
        $can = [
            'approve' => $user?->can('approve', $p) === true && $p->status === PayrollPeriod::STATUS_UNDER_REVIEW,
            'reject'  => $user?->can('reject', $p) === true && $p->status === PayrollPeriod::STATUS_UNDER_REVIEW,
            'release' => $user?->can('release', $p) === true && $p->status === PayrollPeriod::STATUS_APPROVED,
            'reopen'  => $user?->can('reopen', $p) === true && $p->status === PayrollPeriod::STATUS_RELEASED,
        ];

        $blocked = $user?->isAdmin() === true
            && in_array($p->status, self::WAITING, true)
            && ! $can['approve'] && ! $can['reject'] && ! $can['release']
            ? 'You prepared this run, so another Admin must approve and release it.'
            : null;

        return [
            'id'               => $p->id,
            'period_start'     => $p->period_start->toDateString(),
            'period_end'       => $p->period_end->toDateString(),
            'pay_date'         => $p->pay_date?->toDateString(),
            'period_type'      => $p->period_type,
            'status'           => $p->status,
            'total_employees'  => $p->total_employees,
            'total_gross'      => (string) $p->total_gross,
            'total_deductions' => (string) $p->total_deductions,
            'total_net'        => (string) $p->total_net,
            'prepared_by'      => $p->creator ? PersonName::user($p->creator) : null,
            'submitted_by'     => $p->submitter ? PersonName::user($p->submitter) : null,
            'submitted_at'     => $p->submitted_at?->toIso8601String(),
            'approved_by'      => $p->approver ? PersonName::user($p->approver) : null,
            'approved_at'      => $p->approved_at?->toIso8601String(),
            'approval_remark'  => $p->approval_remark,
            'rejection_remark' => $p->rejection_remark,
            'released_by'      => $p->releaser ? PersonName::user($p->releaser) : null,
            'released_at'      => $p->released_at?->toIso8601String(),
            'reopened_by'      => $p->reopener ? PersonName::user($p->reopener) : null,
            'reopened_at'      => $p->reopened_at?->toIso8601String(),
            'reopen_reason'    => $p->reopen_reason,
            'can'              => $can,
            'blocked_reason'   => $blocked,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Actions
    |--------------------------------------------------------------------------
    */

    /** @throws DomainException */
    public function approve(Request $request, PayrollPeriod $period, ?string $remark): PayrollPeriod
    {
        self::guard('approve', $period->status, $this->included($period));

        $remark = $this->clean($remark);

        $period = DB::transaction(function () use ($request, $period, $remark) {
            $period->transitionTo(PayrollPeriod::STATUS_APPROVED, [
                'approved_by'     => $request->user()?->id,
                'approved_at'     => now(),
                'approval_remark' => $remark,
            ]);

            $period->details()->where('held', false)->update(['status' => PayrollDetail::STATUS_APPROVED]);

            PayrollAudit::record($request, PayrollAudit::APPROVED, $period,
                ['status' => PayrollPeriod::STATUS_UNDER_REVIEW],
                $this->totals($period) + ['status' => PayrollPeriod::STATUS_APPROVED],
                $remark);

            return $period;
        });

        $this->safely(fn () => $this->notifier->runDecided($period, true, $remark));

        return $period;
    }

    /** @throws DomainException */
    public function reject(Request $request, PayrollPeriod $period, string $remark): PayrollPeriod
    {
        self::guard('reject', $period->status);

        $remark = trim($remark);

        $period = DB::transaction(function () use ($request, $period, $remark) {
            $period->transitionTo(PayrollPeriod::STATUS_COMPUTED, [
                'rejection_remark' => $remark,
                'approved_by'      => null,
                'approved_at'      => null,
                'approval_remark'  => null,
            ]);

            PayrollAudit::record($request, PayrollAudit::REJECTED, $period,
                ['status' => PayrollPeriod::STATUS_UNDER_REVIEW],
                ['status' => PayrollPeriod::STATUS_COMPUTED],
                $remark);

            return $period;
        });

        $this->safely(fn () => $this->notifier->runDecided($period, false, $remark));

        return $period;
    }

    /**
     * Release: lock the period, run the loan balances down, make the payslips, send the notifications.
     * All database changes happen together: if anything fails, nothing is released.
     *
     * @return array{period: PayrollPeriod, payslips: int, ledger_lines: int}
     *
     * @throws DomainException
     */
    public function release(Request $request, PayrollPeriod $period): array
    {
        self::guard('release', $period->status, $this->included($period));

        [$slips, $ledger] = DB::transaction(function () use ($request, $period) {
            $at     = now();
            $ledger = 0;

            $details = $period->details()->where('held', false)->with('items')->get();

            // 1. the ledger: what was taken from every loan and deduction
            foreach ($details as $detail) {
                $lines = self::ledgerLines($detail->items->map(fn ($i) => [
                    'direction'    => $i->direction,
                    'deduction_id' => $i->deduction_id,
                    'amount'       => (string) $i->amount,
                ])->all());

                foreach ($lines as $deductionId => $amount) {
                    $deduction = Deduction::query()->find($deductionId);

                    $already = DeductionPayment::query()
                        ->where('deduction_id', $deductionId)
                        ->where('payroll_period_id', $period->id)
                        ->where('reversed', false)
                        ->exists();

                    if ($deduction && ! $already) {
                        $this->deductions->recordPayment($deduction, $period, $amount);
                        $ledger++;
                    }
                }
            }

            // 2. the results are released
            $period->details()->where('held', false)->update(['status' => PayrollDetail::STATUS_RELEASED]);

            // 3. the payslips are made and published (saved copies of the released figures)
            $slips = $this->payslips->releasePeriod($period, $request->user(), $at);

            // 4. the period is locked
            $period->transitionTo(PayrollPeriod::STATUS_RELEASED, [
                'released_by' => $request->user()?->id,
                'released_at' => $at,
            ]);

            PayrollAudit::record($request, PayrollAudit::RELEASED, $period,
                ['status' => PayrollPeriod::STATUS_APPROVED],
                $this->totals($period) + [
                    'status'       => PayrollPeriod::STATUS_RELEASED,
                    'payslips'     => $slips->count(),
                    'ledger_lines' => $ledger,
                ]);

            return [$slips, $ledger];
        });

        $this->safely(function () use ($period, $slips) {
            $this->notifier->payslipsReleased($period, $slips);
            $this->notifier->periodReleased($period);
        });

        return ['period' => $period, 'payslips' => $slips->count(), 'ledger_lines' => $ledger];
    }

    /**
     * Reopen a released period (override, reason required). The ledger lines of the period are reversed,
     * so loan balances go back, the results return to "Computed" and Payroll can correct and resubmit.
     *
     * @throws DomainException
     */
    public function reopen(Request $request, PayrollPeriod $period, string $reason): PayrollPeriod
    {
        self::guard('reopen', $period->status);

        $reason = trim($reason);

        return DB::transaction(function () use ($request, $period, $reason) {
            $reversed = 0;

            DeductionPayment::query()
                ->where('payroll_period_id', $period->id)
                ->where('reversed', false)
                ->get()
                ->each(function (DeductionPayment $payment) use (&$reversed) {
                    $this->deductions->reversePayment($payment);
                    $reversed++;
                });

            $period->details()->update(['status' => PayrollDetail::STATUS_COMPUTED]);

            $period->transitionTo(PayrollPeriod::STATUS_COMPUTED, [
                'reopened_by'     => $request->user()?->id,
                'reopened_at'     => now(),
                'reopen_reason'   => $reason,
                'submitted_by'    => null,
                'submitted_at'    => null,
                'approved_by'     => null,
                'approved_at'     => null,
                'approval_remark' => null,
                'released_by'     => null,
                'released_at'     => null,
            ]);

            PayrollAudit::record($request, PayrollAudit::REOPENED, $period,
                ['status' => PayrollPeriod::STATUS_RELEASED],
                ['status' => PayrollPeriod::STATUS_COMPUTED, 'ledger_lines_reversed' => $reversed],
                $reason);

            return $period;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    private function included(PayrollPeriod $period): int
    {
        return $period->details()->where('held', false)->count();
    }

    /** @return array<string, mixed> */
    private function totals(PayrollPeriod $period): array
    {
        return [
            'employees' => $period->total_employees,
            'gross'     => (string) $period->total_gross,
            'net'       => (string) $period->total_net,
        ];
    }

    private function clean(?string $text): ?string
    {
        $text = $text === null ? null : trim($text);

        return $text === '' ? null : $text;
    }

    /** A failed notification must never undo an approval or a release. */
    private function safely(callable $work): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            Log::error('Payroll notification failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}