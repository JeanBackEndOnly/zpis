<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\EmployeeInformation;
use App\Models\EmployeeSchedule;
use App\Models\ScheduleBatch;
use App\Models\ScheduleTemplate;
use App\Models\User;
use App\Services\Attendance\TrustedClock;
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
 * Every shift has FOUR punches, always in this order (day shift or night shift, it does not matter):
 *
 *   1. Check-In  ........ time_in      (start of duty)
 *   2. Check-Out ........ time_out_am  (going on break)
 *   3. Check-In  ........ time_in_pm   (back from break)
 *   4. Check-Out ........ time_out     (end of duty)
 *
 * The kiosk keeps its two buttons. The server looks at which punches the employee already has and saves
 * the next free one, so the break does not depend on the clock. A shift that crosses midnight (for example
 * 7:00 PM to 7:00 AM) stays on ONE row, the row of the day the shift started, so a Check-Out at 3:00 AM
 * finds the shift that began the evening before.
 *
 * A scan sooner than the minimum wait (config attendance.timeout_after_minutes, 1 minute by default) after
 * the last punch is ignored, so nobody can be double counted.
 * Without "action" the next free punch is saved, whatever it is.
 * The time never comes from the browser, and never straight from the computer clock either: it comes from
 * TrustedClock, which follows the real time (an outside time source plus a timer that ignores clock changes).
 * Changing the date or time of the kiosk computer or of the server therefore does not change a punch.
 *
 * Error messages stay generic because this endpoint is public; details go to the log.
 */
class AttendanceKioskController extends Controller
{
    private const NAME_COLUMNS = ['id', 'first_name', 'middle_name', 'last_name', 'suffix'];

    /**
     * The real time, for the clock shown on the kiosk screen. Public and read-only.
     * The kiosk page shows this instead of the clock of the browser, so changing the time of the
     * kiosk computer does not change what is on the screen either.
     */
    public function time(): JsonResponse
    {
        $now = TrustedClock::now();

        return response()->json([
            'status' => 1,
            'data' => [
                'timestamp_ms' => $now->getTimestampMs(),
                'iso' => $now->toIso8601String(),
                'timezone' => (string) config('app.timezone', 'UTC'),
                'verified' => TrustedClock::status()['verified'],
            ],
        ]);
    }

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

    /** The four punches of a shift, in the order they are saved. */
    private const PUNCHES = ['time_in', 'time_out_am', 'time_in_pm', 'time_out'];

    /**
     * Save the next punch (time in, break out, break in, time out) for the identified employee.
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

        // The real time (TrustedClock), not the computer clock: changing the PC time must not change a punch
        $now = TrustedClock::now();
        $today = $now->toDateString();

        if (TrustedClock::clockLooksChanged()) {
            Log::warning('Attendance kiosk: the computer clock was changed. The real time was used for this punch.', [
                'user_id' => $user->id,
                'employee_id' => $employee->id,
                'method' => $method,
                'real_time' => $now->toIso8601String(),
                'computer_clock_ahead_seconds' => TrustedClock::status()['drift_seconds'],
            ]);
        }

        $graceMinutes = (int) config('attendance.late_grace_minutes', 0);
        $waitMinutes = max(0, (int) config('attendance.timeout_after_minutes', 1));

        $row = null;

        try {
            $action = DB::transaction(function () use (&$row, $employee, $now, $today, $method, $requested, $graceMinutes, $waitMinutes) {
                // The newest attendance row of yesterday or today. A night shift that started yesterday
                // evening is still on yesterday's row when the employee scans after midnight.
                $latest = Attendance::where('employee_id', $employee->id)
                    ->whereDate('date', '>=', $now->copy()->subDay()->toDateString())
                    ->whereDate('date', '<=', $today)
                    ->orderByDesc('date')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                $row = ($latest !== null && $latest->time_out === null && $this->shiftStillOpen($latest, $now))
                    ? $latest
                    : null;

                // ---- No shift in progress: this scan can only be the first Check-In ----
                if ($row === null) {
                    // Check-Out pressed, but there is no shift to close
                    if ($requested === 'time_out') {
                        return 'no_check_in';
                    }

                    // Today already has its row (the database allows one row per employee per day)
                    if ($latest !== null && $this->dateOf($latest) === $today) {
                        $row = $latest;

                        return 'already_done';
                    }

                    $template = $this->scheduleTemplateFor($employee->id, $today);
                    $lateMinutes = 0;

                    if ($template !== null) {
                        $start = Carbon::parse($today . ' ' . $template->schedule_from);

                        // A night shift that starts late in the evening: arriving long before the start
                        // means the shift is the one that started yesterday evening.
                        if ($start->getTimestamp() - $now->getTimestamp() > 12 * 3600) {
                            $start->subDay();
                        }

                        if ($now->greaterThan($start->copy()->addMinutes($graceMinutes))) {
                            // Minutes late, counted from the start of the schedule (feeds the late deduction)
                            $lateMinutes = max(0, intdiv($now->getTimestamp() - $start->getTimestamp(), 60));
                        }
                    }

                    $row = (new Attendance)->forceFill([
                        'employee_id' => $employee->id,
                        'date' => $today,
                        'time_in' => $now->format('H:i:s'),
                        'time_in_method' => $method,
                        'attendance_status' => $lateMinutes > 0 ? 'late' : 'present',
                        'late_minutes' => $lateMinutes,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $row->save();

                    return 'time_in';
                }

                // ---- A shift is in progress: find the next free punch ----
                $next = collect(self::PUNCHES)->first(fn (string $field) => $row->{$field} === null);

                // The next punch is a Check-In only when the employee is on break
                $onBreak = $next === 'time_in_pm';

                // Check-In pressed, but the employee is not coming back from break
                if ($requested === 'time_in' && ! $onBreak) {
                    return 'already_in';
                }

                // Check-Out pressed while on break: the employee has to come back first
                if ($requested === 'time_out' && $onBreak) {
                    return 'already_in';
                }

                // Scanned again too soon after the last punch: ignore it
                $lastPunch = $this->lastPunchAt($row);
                if ($now->getTimestamp() - $lastPunch->getTimestamp() < $waitMinutes * 60) {
                    return 'too_soon';
                }

                $time = $now->format('H:i:s');

                // Break: Time out (break) and Time in (after break)
                if ($next === 'time_out_am' || $next === 'time_in_pm') {
                    $row->forceFill([
                        $next => $time,
                        $next . '_method' => $method,
                        'updated_at' => $now,
                    ])->save();

                    return $next;
                }

                // End of the shift: Time out. Leaving before the end of the schedule counts as undertime
                // (unless already late). Night shifts end the next morning, so the end is counted from the
                // day the shift started.
                $status = $row->attendance_status;
                $undertimeMinutes = 0;
                $template = $this->scheduleTemplateFor($employee->id, $this->dateOf($row));

                if ($template !== null) {
                    [, $end] = $this->shiftWindow($template, $this->dateOf($row));

                    if ($now->lessThan($end)) {
                        $undertimeMinutes = intdiv($end->getTimestamp() - $now->getTimestamp(), 60);

                        if ($status === 'present' && $undertimeMinutes > 0) {
                            $status = 'undertime';
                        }
                    }
                }

                $row->forceFill([
                    'time_out' => $time,
                    'time_out_method' => $method,
                    'attendance_status' => $status,
                    'undertime_minutes' => $undertimeMinutes,
                    'updated_at' => $now,
                ])->save();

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
        $lastLabel = $row !== null ? $label($row->time_out ?? $row->time_in_pm ?? $row->time_out_am ?? $row->time_in) : null;
        $minutesText = $waitMinutes === 1 ? '1 minute' : $waitMinutes . ' minutes';

        $message = match ($action) {
            'time_in' => 'Check-in recorded. Press Check-Out when you go on break.',
            'time_out_am' => 'Break time-out recorded. Please press Check-In when you are back from your break.',
            'time_in_pm' => 'Welcome back! Your check-in after break is recorded. Press Check-Out when your shift ends.',
            'time_out' => 'Check-out recorded. Your attendance for this shift is complete.',
            'already_in' => $row !== null && $row->time_out_am !== null && $row->time_in_pm === null
                ? 'You are on break since ' . $label($row->time_out_am) . '. Please press Check-In when you are back.'
                : 'You are already checked in (last scan at ' . $lastLabel . '). Press Check-Out when you go on break or when your shift ends.',
            'too_soon' => 'Your last scan was at ' . $lastLabel . '. Please wait at least ' . $minutesText . ' before scanning again.',
            'no_check_in' => 'No check-in found for your shift. Please press Check-In first.',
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
                    'time_out_am' => $label($row->time_out_am),
                    'time_in_pm' => $label($row->time_in_pm),
                    'time_out' => $label($row->time_out),
                    'status' => $row->attendance_status,
                ],
            ],
        ], 200);
    }

    /** The row's date as Y-m-d (the column is read as a plain string). */
    private function dateOf(Attendance $row): string
    {
        return substr((string) $row->date, 0, 10);
    }

    /**
     * The moment of the last punch of the row. Punches only store a time of day, so every punch that is
     * earlier than the one before it belongs to the next calendar day (a night shift crossing midnight).
     */
    private function lastPunchAt(Attendance $row): Carbon
    {
        $moment = null;

        foreach (self::PUNCHES as $field) {
            if ($row->{$field} === null) {
                continue;
            }

            $at = Carbon::parse($this->dateOf($row) . ' ' . $row->{$field});

            while ($moment !== null && $at->lessThan($moment)) {
                $at->addDay();
            }

            $moment = $at;
        }

        return $moment ?? Carbon::parse($this->dateOf($row) . ' 00:00:00');
    }

    /**
     * Is this row still a shift in progress, so the next scan belongs to it?
     * With a schedule: until the shift end plus the late check-out allowance.
     * Without one: until the maximum shift length after the time in.
     * An employee who forgot to check out is therefore not stuck on an old row the next day.
     */
    private function shiftStillOpen(Attendance $row, Carbon $now): bool
    {
        $template = $this->scheduleTemplateFor($row->employee_id, $this->dateOf($row));

        if ($template !== null) {
            [, $end] = $this->shiftWindow($template, $this->dateOf($row));
            $limit = $end->addHours((int) config('attendance.late_checkout_hours', 4));
        } else {
            $limit = Carbon::parse($this->dateOf($row) . ' ' . $row->time_in)
                ->addHours((int) config('attendance.max_shift_hours', 14));
        }

        return $now->lessThanOrEqualTo($limit);
    }

    /** Start and end of the scheduled shift that starts on $date. A shift like 19:00 to 07:00 ends the next day. */
    private function shiftWindow(ScheduleTemplate $template, string $date): array
    {
        $start = Carbon::parse($date . ' ' . $template->schedule_from);
        $end = Carbon::parse($date . ' ' . $template->schedule_to);

        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    /**
     * The schedule of the employee for a shift that starts on $date: the row assigned to exactly that day
     * (directly, or through an approved schedule request), else the latest recurring schedule already in effect.
     */
    private function scheduleTemplateFor(int $employeeId, string $date): ?ScheduleTemplate
    {
        $base = EmployeeSchedule::with('schedule_template')
            ->where('employee_id', $employeeId)
            ->where(function ($q) {
                $q->whereNull('schedule_batch_id')
                    ->orWhereHas('schedule_batch', fn ($b) => $b->where('status', ScheduleBatch::STATUS_APPROVED));
            });

        $schedule = (clone $base)
            ->whereRaw('DATE(COALESCE(schedule_date, effective_date)) = ?', [$date])
            ->orderByDesc('id')
            ->first();

        $schedule ??= (clone $base)
            ->whereNull('schedule_date')
            ->whereDate('effective_date', '<=', $date)
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->first();

        return $schedule?->schedule_template;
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