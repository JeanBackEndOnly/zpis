<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Admin\AttendanceController as AdminAttendanceController;
use App\Models\Attendance;
use App\Services\Payroll\AttendanceLock;
use App\Support\AuditTrail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * HR attendance (Role-Permission Matrix).
 *  - View Logs and the DTR by date range: shared with the admin controller
 *    (index, dtr and employees are inherited, the policy allows HR).
 *  - Edit a log for personal reasons or biometric bugs: written here.
 *    A remark is required and every edit is written to the audit log (old and new values).
 * Attendance is never deleted.
 */
class AttendanceController extends AdminAttendanceController
{
    private const RELATIONS = [
        'employee_information:id,user_id,department_id,unit_section_id,employment_id',
        'employee_information.user:id,first_name,middle_name,last_name,suffix',
        'employee_information.department:id,department_name',
        'employee_information.unit_section:id,unit_section_name',
    ];

    // The fields HR may change
    private const EDITABLE = ['time_in', 'time_out_am', 'time_in_pm', 'time_out', 'attendance_status', 'late_minutes', 'undertime_minutes'];

    /**
     * PUT /hr/attendance/{attendance}
     *     time_in (H:i), time_out_am (H:i or empty, going on break), time_in_pm (H:i or empty,
     *     back from break), time_out (H:i or empty), attendance_status, late_minutes,
     *     undertime_minutes, edit_remark (required)
     */
    public function update(Request $request, Attendance $attendance): JsonResponse
    {
        try {
            $this->authorize('update', $attendance);

            
            // Step H3: attendance inside an approved, released or closed payroll period has been paid
            $lockedBy = app(AttendanceLock::class)->lockingPeriod((string) $attendance->date);

            if ($lockedBy !== null) {
                return $this->invalidInput(AttendanceLock::message($lockedBy));
            }

            $validator = Validator::make($request->all(), [
                'time_in'           => ['required', 'date_format:H:i'],
                'time_out_am'       => ['nullable', 'date_format:H:i'],
                'time_in_pm'        => ['nullable', 'date_format:H:i'],
                'time_out'          => ['nullable', 'date_format:H:i'],
                'attendance_status' => ['required', Rule::in(Attendance::STATUSES)],
                'late_minutes'      => ['required', 'integer', 'min:0', 'max:1440'],
                'undertime_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
                'edit_remark'       => ['required', 'string', 'max:255'],
            ], [
                'time_in.required'           => 'The time in is required.',
                'time_in.date_format'        => 'The time in must use the format HH:mm.',
                'time_out_am.date_format'    => 'The break time out must use the format HH:mm.',
                'time_in_pm.date_format'     => 'The time in after break must use the format HH:mm.',
                'time_out.date_format'       => 'The time out must use the format HH:mm.',
                'attendance_status.required' => 'Please choose a status.',
                'attendance_status.in'       => 'The selected status is not valid.',
                'late_minutes.required'      => 'Late minutes are required (use 0 for none).',
                'late_minutes.max'           => 'Late minutes cannot be more than 1440.',
                'undertime_minutes.required' => 'Undertime minutes are required (use 0 for none).',
                'undertime_minutes.max'      => 'Undertime minutes cannot be more than 1440.',
                'edit_remark.required'       => 'A remark is required to edit attendance (for example: biometric error or personal reason).',
                'edit_remark.max'            => 'The remark may not be longer than 255 characters.',
            ]);

            if ($validator->fails()) {
                return $this->invalidInput($validator->errors()->first(), $validator->errors());
            }

            $input = $validator->validated();

            // The break punches must follow the order of the day: time in, break out, break in
            $breakOut = $input['time_out_am'] ?? null;
            $breakIn  = $input['time_in_pm'] ?? null;

            if ($breakIn && ! $breakOut) {
                return $this->invalidInput(
                    'Enter the break time out before the time in after break.',
                    ['time_in_pm' => ['Enter the break time out first.']],
                );
            }

            if ($breakOut && $breakOut < $input['time_in']) {
                return $this->invalidInput(
                    'The break time out cannot be earlier than the time in.',
                    ['time_out_am' => ['The break time out cannot be earlier than the time in.']],
                );
            }

            if ($breakIn && $breakOut && $breakIn < $breakOut) {
                return $this->invalidInput(
                    'The time in after break cannot be earlier than the break time out.',
                    ['time_in_pm' => ['The time in after break cannot be earlier than the break time out.']],
                );
            }

            $new = [
                'time_in'           => $this->keepSeconds($attendance->time_in, $input['time_in']),
                'time_out_am'       => empty($input['time_out_am']) ? null : $this->keepSeconds($attendance->time_out_am, $input['time_out_am']),
                'time_in_pm'        => empty($input['time_in_pm']) ? null : $this->keepSeconds($attendance->time_in_pm, $input['time_in_pm']),
                'time_out'          => empty($input['time_out']) ? null : $this->keepSeconds($attendance->time_out, $input['time_out']),
                'attendance_status' => $input['attendance_status'],
                'late_minutes'      => (int) $input['late_minutes'],
                'undertime_minutes' => (int) $input['undertime_minutes'],
            ];

            $old = [];
            foreach (self::EDITABLE as $field) {
                $old[$field] = $attendance->{$field};
            }

            // Only what really changed goes to the audit log
            $changedOld = [];
            $changedNew = [];
            foreach (self::EDITABLE as $field) {
                if ((string) $old[$field] !== (string) $new[$field]) {
                    $changedOld[$field] = $old[$field];
                    $changedNew[$field] = $new[$field];
                }
            }

            if ($changedNew === []) {
                return $this->invalidInput('Nothing was changed. Update at least one field before saving.');
            }

            DB::transaction(function () use ($request, $attendance, $new, $input, $changedOld, $changedNew) {
                $attendance->fill($new);
                $attendance->is_edited = true;
                $attendance->edited_by = $request->user()->id;
                $attendance->edited_at = now();
                $attendance->edit_remark = $input['edit_remark'];
                $attendance->save();

                AuditTrail::record(
                    $request,
                    'attendance',
                    'updated',
                    $attendance,
                    $changedOld,
                    $changedNew,
                    $input['edit_remark'],
                );
            });

            return response()->json([
                'status'  => 1,
                'message' => 'Attendance has been updated successfully.',
                'data'    => $attendance->fresh(self::RELATIONS),
            ]);
        } catch (AuthorizationException $e) {
            return $this->denied();
        } catch (\Throwable $e) {
            return $this->failed($e);
        }
    }

    // The form sends HH:mm. Keep the stored seconds when the minute was not changed.
    private function keepSeconds(?string $stored, string $submitted): string
    {
        if ($stored !== null && substr($stored, 0, 5) === $submitted) {
            return $stored;
        }

        return $submitted . ':00';
    }

    private function invalidInput(string $message, $errors = null): JsonResponse
    {
        return response()->json(array_filter([
            'status'  => 0,
            'message' => $message,
            'errors'  => $errors,
        ], fn ($v) => $v !== null), 422);
    }

    private function denied(): JsonResponse
    {
        return response()->json([
            'status'  => 0,
            'message' => 'You are not authorized to perform this action.',
        ], 403);
    }

    private function failed(\Throwable $e): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e]);

        return response()->json([
            'status'  => 0,
            'message' => 'server error',
        ], 500);
    }
}