<?php

namespace App\Services\Payroll;

use App\Models\PayrollAdjustment;
use App\Models\PayrollPeriod;
use App\Support\Payroll\PayrollAudit;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Payroll adjustments (step P4): one-time earnings, commissions, corrections and back pay, and one-time
 * deductions, for one employee in one payroll period. Every change needs a reason and is audited.
 *
 * Rules:
 *  - added, changed or cancelled only while the period is Draft, Open or Computed
 *  - once the period is under review, approved or released nothing is edited: a reversal row is added instead
 *    (a negative amount in a period that is still open, linked to the original)
 *  - an adjustment is never deleted
 */
class AdjustmentService
{
    /** Periods where adjustments can still be added, changed or cancelled. */
    public const EDITABLE_PERIOD_STATUSES = [
        PayrollPeriod::STATUS_DRAFT,
        PayrollPeriod::STATUS_OPEN,
        PayrollPeriod::STATUS_COMPUTED,
    ];

    public static function periodIsEditable(PayrollPeriod $period): bool
    {
        return in_array($period->status, self::EDITABLE_PERIOD_STATUSES, true);
    }

    /** @param array<string, mixed> $data employee_id, payroll_period_id, kind, earning_type_id|deduction_type_id, amount, reason */
    public function add(Request $request, array $data): PayrollAdjustment
    {
        return DB::transaction(function () use ($request, $data) {
            $adjustment = PayrollAdjustment::create([
                'employee_id'       => $data['employee_id'],
                'payroll_period_id' => $data['payroll_period_id'],
                'kind'              => $data['kind'],
                'earning_type_id'   => $data['kind'] === PayrollAdjustment::KIND_EARNING ? $data['earning_type_id'] : null,
                'deduction_type_id' => $data['kind'] === PayrollAdjustment::KIND_DEDUCTION ? $data['deduction_type_id'] : null,
                'amount'            => $data['amount'],
                'reason'            => trim($data['reason']),
                'status'            => PayrollAdjustment::STATUS_ACTIVE,
                'created_by'        => $request->user()?->id,
            ]);

            PayrollAudit::record($request, PayrollAudit::ADJUSTMENT_ADDED, $adjustment, null, $this->snapshot($adjustment), $adjustment->reason);

            return $adjustment;
        });
    }

    /**
     * Change the amount and reason of an active adjustment whose period is still editable.
     *
     * @param array<string, mixed> $data amount (optional), reason
     *
     * @throws DomainException
     */
    public function update(Request $request, PayrollAdjustment $adjustment, array $data): PayrollAdjustment
    {
        $this->assertEditable($adjustment);

        return DB::transaction(function () use ($request, $adjustment, $data) {
            $old = $this->snapshot($adjustment);

            $adjustment->fill(array_filter([
                'amount' => $data['amount'] ?? null,
                'reason' => isset($data['reason']) ? trim($data['reason']) : null,
            ], fn ($v) => $v !== null));

            if ($adjustment->isDirty()) {
                $adjustment->save();

                PayrollAudit::record(
                    $request,
                    PayrollAudit::ADJUSTMENT_UPDATED,
                    $adjustment,
                    $old,
                    $this->snapshot($adjustment),
                    $adjustment->reason
                );
            }

            return $adjustment;
        });
    }

    /** @throws DomainException */
    public function cancel(Request $request, PayrollAdjustment $adjustment, string $reason): PayrollAdjustment
    {
        $this->assertEditable($adjustment);

        return DB::transaction(function () use ($request, $adjustment, $reason) {
            $old = $this->snapshot($adjustment);

            $adjustment->update(['status' => PayrollAdjustment::STATUS_CANCELLED]);

            PayrollAudit::record($request, PayrollAudit::ADJUSTMENT_CANCELLED, $adjustment, $old, $this->snapshot($adjustment), $reason);

            return $adjustment;
        });
    }

    /**
     * Take back an adjustment whose period is no longer editable. The original stays as it was (marked
     * "reversed") and a negative row is added to a period that is still editable.
     *
     * @throws DomainException
     */
    public function reverse(Request $request, PayrollAdjustment $adjustment, PayrollPeriod $targetPeriod, string $reason): PayrollAdjustment
    {
        if ($adjustment->status !== PayrollAdjustment::STATUS_ACTIVE || $adjustment->isReversal()) {
            throw new DomainException('Only an active adjustment can be reversed.');
        }

        if (self::periodIsEditable($adjustment->period)) {
            throw new DomainException('This adjustment is still editable. Cancel it instead of reversing it.');
        }

        if (! self::periodIsEditable($targetPeriod)) {
            throw new DomainException('The reversal must go into a period that is still Draft, Open or Computed.');
        }

        return DB::transaction(function () use ($request, $adjustment, $targetPeriod, $reason) {
            $reversal = PayrollAdjustment::create([
                'employee_id'       => $adjustment->employee_id,
                'payroll_period_id' => $targetPeriod->id,
                'kind'              => $adjustment->kind,
                'earning_type_id'   => $adjustment->earning_type_id,
                'deduction_type_id' => $adjustment->deduction_type_id,
                'amount'            => self::negate($adjustment->amount),
                'reason'            => trim($reason),
                'status'            => PayrollAdjustment::STATUS_ACTIVE,
                'reverses_id'       => $adjustment->id,
                'created_by'        => $request->user()?->id,
            ]);

            $adjustment->update(['status' => PayrollAdjustment::STATUS_REVERSED]);

            PayrollAudit::record(
                $request,
                PayrollAudit::ADJUSTMENT_ADDED,
                $reversal,
                ['reverses' => $adjustment->id],
                $this->snapshot($reversal),
                $reversal->reason
            );

            return $reversal;
        });
    }

    /** The amount with the opposite sign ("500.00" -> "-500.00"). */
    public static function negate(mixed $amount): string
    {
        $text = number_format((float) $amount, 2, '.', '');

        return str_starts_with($text, '-') ? substr($text, 1) : '-' . $text;
    }

    /** @throws DomainException */
    private function assertEditable(PayrollAdjustment $adjustment): void
    {
        if ($adjustment->status !== PayrollAdjustment::STATUS_ACTIVE) {
            throw new DomainException('This adjustment is already ' . $adjustment->status . '.');
        }

        if ($adjustment->isReversal()) {
            throw new DomainException('A reversal cannot be changed.');
        }

        if (! self::periodIsEditable($adjustment->period)) {
            throw new DomainException('This period is already ' . strtolower($adjustment->period->status) . '. Reverse the adjustment instead.');
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(PayrollAdjustment $adjustment): array
    {
        return [
            'employee_id'       => $adjustment->employee_id,
            'payroll_period_id' => $adjustment->payroll_period_id,
            'kind'              => $adjustment->kind,
            'earning_type_id'   => $adjustment->earning_type_id,
            'deduction_type_id' => $adjustment->deduction_type_id,
            'amount'            => number_format((float) $adjustment->amount, 2, '.', ''),
            'status'            => $adjustment->status,
        ];
    }
}