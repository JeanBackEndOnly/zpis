<?php

namespace App\Support\Payroll;

use App\Support\AuditTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The one way to write a payroll audit row (audit_logs.module = "payroll").
 *
 *   PayrollAudit::record($request, PayrollAudit::APPROVED, $period, ['status' => 'Under Review'], ['status' => 'Approved']);
 *
 * Rules:
 *  - Only the actions listed in ACTIONS can be written, so the log stays searchable.
 *  - Some actions need a reason (REASON_REQUIRED). Without one this throws.
 *  - Reopening a period and overriding the attendance lock are flagged as admin overrides.
 *  - Bank account and government ID numbers are never stored in the log (they show as "[hidden]").
 *  - Unlike the account observers, a failed write is NOT swallowed: call record() inside the same
 *    DB::transaction as the change, so if the audit row cannot be written the change is rolled back.
 *
 * The subject is the record the action is about (a PayrollPeriod, PayrollDetail, Deduction, ...).
 * For an export or a report that has no record of its own, use the PayrollPeriod it is about.
 */
final class PayrollAudit
{
    public const MODULE = 'payroll';

    // Periods
    public const PERIOD_CREATED = 'period_created';
    public const PERIOD_UPDATED = 'period_updated';
    public const PERIOD_OPENED  = 'period_opened';
    public const PERIOD_CLOSED  = 'period_closed';

    // Inputs
    public const PROFILE_UPDATED      = 'profile_updated'; // P1: pay frequency, payment method, bank, tax setting
    public const RATE_CHANGED         = 'rate_changed';
    public const ADJUSTMENT_ADDED     = 'adjustment_added';
    public const ADJUSTMENT_UPDATED   = 'adjustment_updated';
    public const ADJUSTMENT_CANCELLED = 'adjustment_cancelled';
    public const DEDUCTION_ADDED      = 'deduction_added';
    public const DEDUCTION_UPDATED    = 'deduction_updated';
    public const DEDUCTION_PAUSED     = 'deduction_paused';
    public const DEDUCTION_CANCELLED  = 'deduction_cancelled';

    // The run
    public const COMPUTED   = 'computed';
    public const RECOMPUTED = 'recomputed';
    public const HELD       = 'held';
    public const UNHELD     = 'unheld';
    public const SUBMITTED  = 'submitted';
    public const APPROVED   = 'approved';
    public const REJECTED   = 'rejected';
    public const RELEASED   = 'released';
    public const REOPENED   = 'reopened';

    // Payslips and reports
    public const PAYSLIP_VIEWED     = 'payslip_viewed';
    public const PAYSLIP_DOWNLOADED = 'payslip_downloaded';
    public const PAYSLIP_REPRINTED  = 'payslip_reprinted';
    public const EXPORTED           = 'exported';

    // Settings, tables, holidays and the attendance lock
    public const SETTING_CHANGED      = 'setting_changed';
    public const TABLE_CHANGED        = 'table_changed';
    public const HOLIDAY_CHANGED      = 'holiday_changed';
    public const ATTENDANCE_OVERRIDE  = 'attendance_override';
    public const ATTENDANCE_PROCESSED = 'attendance_processed'; // P3: attendance summaries of a period were built

    public const ACTIONS = [
        self::PERIOD_CREATED, self::PERIOD_UPDATED, self::PERIOD_OPENED, self::PERIOD_CLOSED,
        self::PROFILE_UPDATED, self::RATE_CHANGED,
        self::ADJUSTMENT_ADDED, self::ADJUSTMENT_UPDATED, self::ADJUSTMENT_CANCELLED,
        self::DEDUCTION_ADDED, self::DEDUCTION_UPDATED, self::DEDUCTION_PAUSED, self::DEDUCTION_CANCELLED,
        self::COMPUTED, self::RECOMPUTED, self::HELD, self::UNHELD,
        self::SUBMITTED, self::APPROVED, self::REJECTED, self::RELEASED, self::REOPENED,
        self::PAYSLIP_VIEWED, self::PAYSLIP_DOWNLOADED, self::PAYSLIP_REPRINTED, self::EXPORTED,
        self::SETTING_CHANGED, self::TABLE_CHANGED, self::HOLIDAY_CHANGED,
        self::ATTENDANCE_OVERRIDE, self::ATTENDANCE_PROCESSED,
    ];

    /** These actions are not accepted without a reason. */
    public const REASON_REQUIRED = [
        self::ADJUSTMENT_ADDED,
        self::ADJUSTMENT_UPDATED,
        self::ADJUSTMENT_CANCELLED,
        self::HELD,
        self::REJECTED,
        self::REOPENED,
        self::SETTING_CHANGED,
        self::ATTENDANCE_OVERRIDE,
    ];

    /** These actions are always flagged as an admin override in the log. */
    public const OVERRIDE_ACTIONS = [
        self::REOPENED,
        self::ATTENDANCE_OVERRIDE,
        self::ATTENDANCE_PROCESSED,
    ];

    // A key that contains one of these is never written to the log
    private const SENSITIVE_KEYS = [
        'password', 'token', 'secret',
        'account_number', 'bank_account',
        'sss_number', 'philhealth_number', 'pagibig_number', 'tin_number',
    ];

    private function __construct()
    {
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     * @param  bool|null  $override  null = decided by OVERRIDE_ACTIONS
     *
     * @throws InvalidArgumentException for an unknown action or a missing required reason
     */
    public static function record(
        Request $request,
        string $action,
        Model $subject,
        ?array $old = null,
        ?array $new = null,
        ?string $reason = null,
        ?bool $override = null,
    ): void {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException("\"{$action}\" is not a payroll audit action.");
        }

        $reason = $reason === null ? null : trim($reason);
        $reason = $reason === '' ? null : $reason;

        if ($reason === null && in_array($action, self::REASON_REQUIRED, true)) {
            throw new InvalidArgumentException("A reason is required to log \"{$action}\".");
        }

        AuditTrail::record(
            $request,
            self::MODULE,
            $action,
            $subject,
            self::mask($old),
            self::mask($new),
            $reason,
            $override ?? in_array($action, self::OVERRIDE_ACTIONS, true),
        );
    }

    /**
     * Hides sensitive fields and shortens very long text.
     *
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    public static function mask(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $masked = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && self::isSensitive($key)) {
                $masked[$key] = '[hidden]';
            } elseif (is_array($value)) {
                $masked[$key] = self::mask($value);
            } elseif (is_string($value)) {
                $masked[$key] = Str::limit($value, 500);
            } else {
                $masked[$key] = $value;
            }
        }

        return $masked;
    }

    private static function isSensitive(string $key): bool
    {
        $key = strtolower($key);

        foreach (self::SENSITIVE_KEYS as $needle) {
            if (str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }
}