<?php

namespace App\Services\Payroll;

use App\Models\Deduction;
use App\Models\DeductionPayment;
use App\Models\DeductionType;
use App\Models\PayrollPeriod;
use App\Support\Payroll\Money;
use App\Support\Payroll\PayrollAudit;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deductions and loans (step P4).
 *
 *  - A type with a balance (a loan, a cash advance): "total" paid in "installments". One installment is
 *    total / installments rounded UP to the cent. It is taken once per payroll period and the last one is
 *    capped at what is left, so the balance ends at exactly zero and the deduction becomes "completed".
 *  - A type without a balance: the same amount every period until it is cancelled.
 *  - Paused: nothing is taken until it is resumed. Cancelled: final. Never deleted, so the ledger
 *    (deduction_payments) stays complete.
 * Taking money in a payroll run is done by recordPayment() / reversePayment() (called by the computation
 * and release steps, which write the audit entry of the period action).
 */
class DeductionService
{
    /**
     * @param array<string, mixed> $data employee_id, deduction_type_id, start_period_id, reference_no,
     *                                   total_amount + installments (balance types) or monthly_amortization (others)
     *
     * @throws DomainException
     */
    public function create(Request $request, array $data): Deduction
    {
        $period = PayrollPeriod::findOrFail($data['start_period_id']);
        $type   = DeductionType::query()->effectiveOn($period->period_start->toDateString())->findOrFail($data['deduction_type_id']);

        if ($type->has_balance) {
            $total        = Money::round($data['total_amount']);
            $installments = (int) $data['installments'];
            $attributes   = [
                'total_amount'         => $total,
                'installments'         => $installments,
                'monthly_amortization' => self::installmentAmount($total, $installments),
                'remaining_balance'    => $total,
            ];
        } else {
            $attributes = [
                'total_amount'         => null,
                'installments'         => null,
                'monthly_amortization' => Money::round($data['monthly_amortization']),
                'remaining_balance'    => '0.00',
            ];
        }

        return DB::transaction(function () use ($request, $data, $type, $attributes) {
            $deduction = Deduction::create($attributes + [
                'employee_id'       => $data['employee_id'],
                'deduction_type_id' => $type->id,
                'start_period_id'   => $data['start_period_id'],
                'status'            => Deduction::STATUS_ACTIVE,
                'reference_no'      => $data['reference_no'] ?? null,
                'created_by'        => $request->user()?->id,
            ]);

            PayrollAudit::record($request, PayrollAudit::DEDUCTION_ADDED, $deduction, null, $this->snapshot($deduction));

            return $deduction;
        });
    }

    /**
     * Change the installment amount or the reference number of a deduction that is not finished.
     * The balance never changes here, only the ledger changes it.
     *
     * @param array<string, mixed> $data monthly_amortization, reference_no (both optional)
     *
     * @throws DomainException
     */
    public function update(Request $request, Deduction $deduction, array $data): Deduction
    {
        $this->assertOpen($deduction);

        return DB::transaction(function () use ($request, $deduction, $data) {
            $old = $this->snapshot($deduction);

            if (array_key_exists('monthly_amortization', $data)) {
                $deduction->monthly_amortization = Money::round($data['monthly_amortization']);
            }

            if (array_key_exists('reference_no', $data)) {
                $deduction->reference_no = $data['reference_no'];
            }

            if ($deduction->isDirty()) {
                $deduction->save();

                PayrollAudit::record($request, PayrollAudit::DEDUCTION_UPDATED, $deduction, $old, $this->snapshot($deduction));
            }

            return $deduction;
        });
    }

    /** @throws DomainException */
    public function pause(Request $request, Deduction $deduction): Deduction
    {
        if ($deduction->status !== Deduction::STATUS_ACTIVE) {
            throw new DomainException('Only an active deduction can be paused.');
        }

        return $this->changeStatus($request, $deduction, Deduction::STATUS_PAUSED, PayrollAudit::DEDUCTION_PAUSED);
    }

    /** @throws DomainException */
    public function resume(Request $request, Deduction $deduction): Deduction
    {
        if ($deduction->status !== Deduction::STATUS_PAUSED) {
            throw new DomainException('Only a paused deduction can be resumed.');
        }

        return $this->changeStatus($request, $deduction, Deduction::STATUS_ACTIVE, PayrollAudit::DEDUCTION_UPDATED);
    }

    /** @throws DomainException */
    public function cancel(Request $request, Deduction $deduction, string $reason): Deduction
    {
        $this->assertOpen($deduction);

        return $this->changeStatus(
            $request,
            $deduction,
            Deduction::STATUS_CANCELLED,
            PayrollAudit::DEDUCTION_CANCELLED,
            ['cancelled_at' => now(), 'cancel_reason' => trim($reason)],
            trim($reason)
        );
    }

    /**
     * Deductions to take in a period, in the order they are taken (lowest priority number first, then oldest).
     * Active only, and only if the start period has begun.
     *
     * @return Collection<int, Deduction>
     */
    public function dueFor(int $employeeId, PayrollPeriod $period): Collection
    {
        return Deduction::query()
            ->with(['deduction_type', 'startPeriod'])
            ->where('employee_id', $employeeId)
            ->where('status', Deduction::STATUS_ACTIVE)
            ->get()
            ->filter(fn (Deduction $d) => $d->startPeriod === null
                || $d->startPeriod->period_start->lessThanOrEqualTo($period->period_end))
            ->sortBy([
                fn (Deduction $a, Deduction $b) => ($a->deduction_type->priority ?? 999) <=> ($b->deduction_type->priority ?? 999),
                fn (Deduction $a, Deduction $b) => $a->id <=> $b->id,
            ])
            ->values();
    }

    /**
     * Write what was taken in a period to the ledger and run the balance down.
     * The amount is never more than the balance of a loan. Called when payroll is released.
     */
    public function recordPayment(Deduction $deduction, PayrollPeriod $period, string $amount): DeductionPayment
    {
        return DB::transaction(function () use ($deduction, $period, $amount) {
            $deduction->refresh();

            if ($deduction->hasBalance()) {
                $amount = Money::min($amount, $deduction->remaining_balance);
                $after  = Money::floorZero(Money::sub($deduction->remaining_balance, $amount));
            } else {
                $after = '0.00';
            }

            $payment = DeductionPayment::create([
                'deduction_id'      => $deduction->id,
                'payroll_period_id' => $period->id,
                'amount'            => Money::round($amount),
                'balance_after'     => $after,
            ]);

            $deduction->remaining_balance = $after;

            if ($deduction->hasBalance() && Money::isZero($after)) {
                $deduction->status = Deduction::STATUS_COMPLETED;
            }

            $deduction->save();

            return $payment;
        });
    }

    /** Undo one ledger line (the period was reopened). The line stays, marked reversed, and the balance goes back. */
    public function reversePayment(DeductionPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            if ($payment->reversed) {
                return;
            }

            $deduction = $payment->deduction()->lockForUpdate()->firstOrFail();

            $payment->update(['reversed' => true, 'reversed_at' => now()]);

            if ($deduction->hasBalance()) {
                $deduction->remaining_balance = Money::add($deduction->remaining_balance, $payment->amount);

                if ($deduction->status === Deduction::STATUS_COMPLETED) {
                    $deduction->status = Deduction::STATUS_ACTIVE;
                }

                $deduction->save();
            }
        });
    }

    /** One installment: total / installments, rounded up to the cent. */
    public static function installmentAmount(string $total, int $installments): string
    {
        $cents = Money::cents($total);

        return Money::fromCents(intdiv($cents + $installments - 1, max($installments, 1)));
    }

    /** What is taken next: the installment, but never more than what is left of a loan. */
    public static function nextInstallment(string $amortization, string $remaining, bool $hasBalance): string
    {
        return $hasBalance ? Money::min($amortization, $remaining) : Money::round($amortization);
    }

    /**
     * The installments still to come for a loan.
     *
     * @return array<int, array{no: int, amount: string, balance_after: string}>
     */
    public static function schedule(string $remaining, string $amortization, int $limit = 240): array
    {
        $rows    = [];
        $balance = Money::round($remaining);

        for ($no = 1; $no <= $limit && Money::compare($balance, '0') > 0 && Money::compare($amortization, '0') > 0; $no++) {
            $amount  = Money::min($amortization, $balance);
            $balance = Money::sub($balance, $amount);
            $rows[]  = ['no' => $no, 'amount' => $amount, 'balance_after' => $balance];
        }

        return $rows;
    }

    /** @throws DomainException */
    private function assertOpen(Deduction $deduction): void
    {
        if (in_array($deduction->status, [Deduction::STATUS_COMPLETED, Deduction::STATUS_CANCELLED], true)) {
            throw new DomainException('This deduction is already ' . $deduction->status . '.');
        }
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function changeStatus(Request $request, Deduction $deduction, string $status, string $action, array $extra = [], ?string $reason = null): Deduction
    {
        return DB::transaction(function () use ($request, $deduction, $status, $action, $extra, $reason) {
            $old = $this->snapshot($deduction);

            $deduction->forceFill(['status' => $status] + $extra)->save();

            PayrollAudit::record($request, $action, $deduction, $old, $this->snapshot($deduction), $reason);

            return $deduction;
        });
    }

    /** @return array<string, mixed> */
    private function snapshot(Deduction $deduction): array
    {
        return [
            'employee_id'          => $deduction->employee_id,
            'deduction_type_id'    => $deduction->deduction_type_id,
            'total_amount'         => $deduction->total_amount,
            'installments'         => $deduction->installments,
            'monthly_amortization' => $deduction->monthly_amortization,
            'remaining_balance'    => $deduction->remaining_balance,
            'status'               => $deduction->status,
            'reference_no'         => $deduction->reference_no,
        ];
    }
}