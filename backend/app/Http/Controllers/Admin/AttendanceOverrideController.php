<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Services\Payroll\AttendanceLock;
use App\Support\Payroll\PayrollAudit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Admin override of the attendance lock (step H3).
 *
 *   PUT /admin/attendance/{attendance}/override
 *       time_in (H:i), time_out (H:i or empty), attendance_status, late_minutes, undertime_minutes,
 *       reason (required)
 *
 * Only for attendance inside an approved, released or closed payroll period. Anything else is edited by HR.
 * The reason is required and the change is logged as an admin override (module payroll, action
 * attendance_override) on the payroll period, with the old and new values.
 * Payroll must recompute the period afterwards (reopen it first), or make an adjustment in the next period.
 */
class AttendanceOverrideController extends Controller
{
    use AuthorizesRequests;

    private const EDITABLE = ['time_in', 'time_out', 'attendance_status', 'late_minutes', 'undertime_minutes'];

    public function __construct(private readonly AttendanceLock $lock)
    {
    }

    public function update(Request $request, Attendance $attendance): JsonResponse
    {
        try {
            $this->authorize('override', $attendance);

            $period = $this->lock->lockingPeriod((string) $attendance->date);

            if ($period === null) {
                return $this->invalid('This attendance is not inside an approved payroll period. HR can edit it directly.');
            }

            $validator = Validator::make($request->all(), [
                'time_in'           => ['required', 'date_format:H:i'],
                'time_out'          => ['nullable', 'date_format:H:i'],
                'attendance_status' => ['required', Rule::in(Attendance::STATUSES)],
                'late_minutes'      => ['required', 'integer', 'min:0', 'max:1440'],
                'undertime_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
                'reason'            => ['required', 'string', 'max:255'],
            ], [
                'reason.required' => 'A reason is required to override an approved payroll period.',
                'reason.max'      => 'The reason may not be longer than 255 characters.',
            ]);

            if ($validator->fails()) {
                return $this->invalid($validator->errors()->first(), $validator->errors());
            }

            $input = $validator->validated();

            $new = [
                'time_in'           => $this->keepSeconds($attendance->time_in, $input['time_in']),
                'time_out'          => empty($input['time_out']) ? null : $this->keepSeconds($attendance->time_out, $input['time_out']),
                'attendance_status' => $input['attendance_status'],
                'late_minutes'      => (int) $input['late_minutes'],
                'undertime_minutes' => (int) $input['undertime_minutes'],
            ];

            $old = [];
            foreach (self::EDITABLE as $field) {
                if ((string) $attendance->{$field} !== (string) $new[$field]) {
                    $old[$field] = $attendance->{$field};
                }
            }

            if ($old === []) {
                return $this->invalid('Nothing was changed. Update at least one field before saving.');
            }

            $changed = array_intersect_key($new, $old);

            DB::transaction(function () use ($request, $attendance, $new, $input, $period, $old, $changed) {
                $attendance->fill($new);
                $attendance->is_edited   = true;
                $attendance->edited_by   = $request->user()->id;
                $attendance->edited_at   = now();
                $attendance->edit_remark = 'Admin override: ' . $input['reason'];
                $attendance->save();

                PayrollAudit::record(
                    $request,
                    PayrollAudit::ATTENDANCE_OVERRIDE,
                    $period,
                    ['attendance_id' => $attendance->id, 'date' => (string) $attendance->date] + $old,
                    $changed,
                    $input['reason'],
                );
            });

            return response()->json([
                'status'  => 1,
                'message' => 'Attendance has been changed. This period is already approved, so Payroll has to be told.',
                'data'    => $attendance->fresh(),
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['status' => 0, 'message' => 'You are not authorized to perform this action.'], 403);
        } catch (\Throwable $e) {
            Log::error($e->getMessage(), ['exception' => $e]);

            return response()->json(['status' => 0, 'message' => 'server error'], 500);
        }
    }

    private function keepSeconds(?string $stored, string $submitted): string
    {
        if ($stored !== null && substr($stored, 0, 5) === $submitted) {
            return $stored;
        }

        return $submitted . ':00';
    }

    private function invalid(string $message, $errors = null): JsonResponse
    {
        return response()->json(array_filter([
            'status'  => 0,
            'message' => $message,
            'errors'  => $errors,
        ], fn ($v) => $v !== null), 422);
    }
}