<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\EmployeeInformation;
use App\Models\EmployeeSchedule;
use App\Models\User;
use App\Services\Biometrics\FaceMatcher;
use App\Services\Biometrics\FingerprintMatcher;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Attendance kiosk: an employee presses Check-In or Check-Out, then scans a fingerprint or a face.
 *
 * The kiosk sends the chosen button as "action" (time_in or time_out):
 *  - time_in: saved only if there is no attendance row yet today.
 *  - time_out: needs a check-in today, and the minimum wait must have passed.
 * Without "action" the old automatic behaviour is used (first scan = time in, later scan = time out).
 * Everything else is ignored, so nobody can be double counted.
 * The time always comes from the server clock, never from the browser.
 *
 * Error messages stay generic because this endpoint is public; details go to the log.
 */
class AttendanceKioskController extends Controller
{
    private const NAME_COLUMNS = ['id', 'first_name', 'middle_name', 'last_name', 'suffix'];

    /** Body: { "descriptor": [128 numbers] } */
    public function scanFace(Request $request, FaceMatcher $matcher): JsonResponse
    {
        $data = $request->validate([
            'descriptor'   => ['required', 'array', 'size:128'],
            'descriptor.*' => ['required', 'numeric', 'between:-5,5'],
            'action'       => ['nullable', 'in:time_in,time_out'],
        ]);

        try {
            // Replay protection: a live camera never produces the same 128 numbers twice,
            // so a descriptor that was already used (a captured request sent again) is refused.
            $fingerprint = 'face-scan:' . hash('sha256', implode(',', array_map(
                fn ($v) => number_format((float) $v, 4, '.', ''),
                $data['descriptor']
            )));

            if (! Cache::add($fingerprint, 1, now()->addDays(7))) {
                Log::warning('Attendance kiosk: repeated face descriptor refused (possible replay).', ['ip' => $request->ip()]);

                return response()->json([
                    'status' => 0,
                    'message' => 'This scan was already used. Please scan again.',
                ], 422);
            }

            $candidates = User::query()
                ->active()
                ->whereNotNull('face_enrolled_at')
                ->get([...self::NAME_COLUMNS, 'face_descriptor']);

            $match = $matcher->identify(array_map('floatval', $data['descriptor']), $candidates);

            if ($match === null) {
                return $this->notMatched();
            }

            $score = max(0, min(100, (int) round((1 - $match['distance']) * 100)));

            // Audit trail for face scans: who, from where, how close the match was
            Log::info('Attendance kiosk: face scan accepted.', [
                'user_id' => $match['user']->id,
                'ip' => $request->ip(),
                'distance' => round($match['distance'], 4),
            ]);

            return $this->record($match['user'], Attendance::METHOD_FACE, $score, $data['action'] ?? null);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /** Body: { "probe": "<base64 PNG>" } */
    public function scanFingerprint(Request $request, FingerprintMatcher $matcher): JsonResponse
    {
        if (! $matcher->configured()) {
            Log::error('Attendance kiosk: FINGERPRINT_MATCHER_URL is not set.');

            return response()->json([
                'status' => 0,
                'message' => 'Fingerprint attendance is not available right now. Please contact HR or IT.',
            ], 503);
        }

        $data = $request->validate([
            'probe'  => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:800000'],
            'action' => ['nullable', 'in:time_in,time_out'],
        ]);

        try {
            $candidates = User::query()
                ->active()
                ->whereNotNull('fingerprint_enrolled_at')
                ->get([...self::NAME_COLUMNS, 'fingerprint_template']);

            $match = $matcher->identify($data['probe'], $candidates);
            $user = $match ? $candidates->firstWhere('id', $match['user_id']) : null;

            if ($user === null) {
                return $this->notMatched();
            }

            $score = $match['score'] !== null ? (int) round($match['score']) : null;

            return $this->record($user, Attendance::METHOD_FINGERPRINT, $score, $data['action'] ?? null);
        } catch (ConnectionException $e) {
            Log::error('Attendance kiosk: fingerprint matcher unreachable: ' . $e->getMessage(), ['exception' => $e]);

            return response()->json([
                'status' => 0,
                'message' => 'The fingerprint service is not available right now. Please contact HR or IT.',
            ], 502);
        } catch (RequestException $e) {
            $code = $e->response->status();
            Log::error("Attendance kiosk: fingerprint matcher returned HTTP {$code}: " . $e->response->body(), ['exception' => $e]);

            if ($code === 422) {
                return response()->json([
                    'status' => 0,
                    'message' => 'The fingerprint scan was not clear enough. Please scan again.',
                ], 422);
            }

            return response()->json([
                'status' => 0,
                'message' => 'The fingerprint service returned an error. Please contact HR or IT.',
            ], 502);
        } catch (\Throwable $e) {
            return $this->serverError($e);
        }
    }

    /**
     * Save the time in or time out for the identified employee.
     */
    private function record(User $user, string $method, ?int $score, ?string $requested = null): JsonResponse
    {
        $employee = EmployeeInformation::where('user_id', $user->id)->first();

        if ($employee === null) {
            return response()->json([
                'status' => 0,
                'message' => 'Your account has no employee record, so attendance cannot be saved. Please contact HR.',
            ], 422);
        }

        $now = now();
        $today = $now->toDateString();
        $graceMinutes = (int) config('attendance.late_grace_minutes', 0);
        $waitMinutes = (int) config('attendance.timeout_after_minutes', 5);

        // The employee's schedule on this date (latest one that is already effective)
        $template = EmployeeSchedule::with('schedule_template')
            ->where('employee_id', $employee->id)
            ->whereDate('effective_date', '<=', $today)
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->first()
            ?->schedule_template;

        try {
            $action = DB::transaction(function () use (&$row, $employee, $now, $today, $method, $template, $graceMinutes, $waitMinutes, $requested) {
                $row = Attendance::where('employee_id', $employee->id)
                    ->whereDate('date', $today)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                // No attendance yet today
                if ($row === null) {
                    // Check-Out pressed, but nobody checked in
                    if ($requested === 'time_out') {
                        return 'no_check_in';
                    }

                    $late = $template !== null
                        && $now->greaterThan(Carbon::parse($template->schedule_from)->addMinutes($graceMinutes));

                    // Minutes late, counted from the start of the schedule (feeds the late deduction)
                    $lateMinutes = $late
                        ? max(0, (int) floor(abs(Carbon::parse($template->schedule_from)->diffInMinutes($now, false))))
                        : 0;

                    $row = Attendance::create([
                        'employee_id' => $employee->id,
                        'date' => $today,
                        'time_in' => $now->format('H:i:s'),
                        'time_in_method' => $method,
                        'attendance_status' => $late ? 'late' : 'present',
                        'late_minutes' => $lateMinutes,
                    ]);

                    return 'time_in';
                }

                // Check-In pressed, but there is already a record today
                if ($requested === 'time_in') {
                    return $row->time_out !== null ? 'already_done' : 'already_in';
                }

                // Already timed out today: nothing more to record
                if ($row->time_out !== null) {
                    return 'already_done';
                }

                // Scanned again too soon after the time in: ignore it
                $timeIn = Carbon::parse($today . ' ' . $row->time_in);
                if ($timeIn->diffInMinutes($now, false) < $waitMinutes) {
                    return $requested === 'time_out' ? 'too_soon' : 'already_in';
                }

                // Time out. Leaving before the end of the schedule counts as undertime (unless already late).
                $status = $row->attendance_status;
                $undertimeMinutes = 0;
                if ($template !== null) {
                    $from = Carbon::parse($template->schedule_from);
                    $to = Carbon::parse($template->schedule_to);
                    // Skip night shifts that end after midnight
                    if ($to->greaterThan($from) && $now->lessThan($to)) {
                        $undertimeMinutes = (int) floor(abs($now->diffInMinutes($to, false)));
                        if ($status === 'present') {
                            $status = 'undertime';
                        }
                    }
                }

                $row->update([
                    'time_out' => $now->format('H:i:s'),
                    'time_out_method' => $method,
                    'attendance_status' => $status,
                    'undertime_minutes' => $undertimeMinutes,
                ]);

                return 'time_out';
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two scans arrived at the same moment and the other one saved the time-in first
            // (the database allows one attendance row per employee per day). Show that row.
            $row = Attendance::where('employee_id', $employee->id)
                ->whereDate('date', $today)
                ->orderByDesc('id')
                ->first();

            $action = 'already_in';
        }

        $label = fn (?string $time) => $time !== null ? Carbon::parse($time)->format('h:i A') : null;

        $message = match ($action) {
            'time_in' => 'Check-in recorded.',
            'time_out' => 'Check-out recorded.',
            'already_in' => $requested === 'time_in'
                ? 'You already checked in today at ' . $label($row?->time_in) . '.'
                : 'You already timed in at ' . $label($row?->time_in) . '. Scan again in ' . $waitMinutes . ' minutes or later to time out.',
            'too_soon' => 'You checked in at ' . $label($row?->time_in) . '. Please wait at least ' . $waitMinutes . ' minutes before checking out.',
            'no_check_in' => 'No check-in found for today. Please press Check-In first.',
            'already_done' => 'Your attendance for today is already complete.',
        };

        return response()->json([
            'status' => 1,
            'message' => $message,
            'data' => [
                'matched' => true,
                'action' => $action,
                'method' => $method,
                'score' => $score,
                'employee' => [
                    'full_name' => $user->full_name,
                    'employment_id' => $employee->employment_id,
                ],
                'attendance' => $row === null ? null : [
                    'date' => $row->date,
                    'time_in' => $label($row->time_in),
                    'time_out' => $label($row->time_out),
                    'status' => $row->attendance_status,
                ],
            ],
        ], 200);
    }

    private function notMatched(): JsonResponse
    {
        return response()->json([
            'status' => 1,
            'message' => 'No matching employee was found. Please try again, or ask HR to enroll you.',
            'data' => ['matched' => false, 'action' => null, 'method' => null, 'score' => null, 'employee' => null, 'attendance' => null],
        ], 200);
    }

    private function serverError(\Throwable $e): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e]);

        return response()->json([
            'status' => 0,
            'message' => 'Something went wrong. Please try again.',
        ], 500);
    }
}