<?php

namespace App\Services\Attendance;

use Carbon\Carbon;

/**
 * The attendance rules, with no database access so they are easy to test.
 *
 * Given one scheduled shift and what the employee actually logged, says whether
 * there is an inconsistency worth a notification.
 */
final class InconsistencyRules
{
    public const MISSED_TIME_IN = 'missed_time_in';
    public const MISSED_TIME_OUT = 'missed_time_out';
    public const EARLY_LOGOUT = 'early_logout';

    public const TYPES = [
        self::MISSED_TIME_IN,
        self::MISSED_TIME_OUT,
        self::EARLY_LOGOUT,
    ];

    /** Rows HR already marked: nothing left to warn about. */
    private const SETTLED_STATUSES = ['leave', 'absent'];

    /**
     * @param  string       $date          Shift day, Y-m-d
     * @param  string       $scheduleFrom  Shift start, H:i:s
     * @param  string       $scheduleTo    Shift end, H:i:s
     * @param  string|null  $timeIn        Logged time-in (H:i:s) or null when there is no attendance row
     * @param  string|null  $timeOut       Logged time-out (H:i:s) or null
     * @param  string|null  $status        attendance_status of the row, if any
     * @param  array{missed_in_after:int, missed_out_after:int, early_threshold:int}  $limits
     * @return array{type:string, minutes:int}|null
     */
    public static function evaluate(
        string $date,
        string $scheduleFrom,
        string $scheduleTo,
        ?string $timeIn,
        ?string $timeOut,
        ?string $status,
        Carbon $now,
        array $limits,
    ): ?array {
        if ($status !== null && in_array($status, self::SETTLED_STATUSES, true)) {
            return null;
        }

        $start = Carbon::parse($date . ' ' . $scheduleFrom);
        $end = Carbon::parse($date . ' ' . $scheduleTo);

        // A shift that ends after midnight (for example 22:00 to 06:00)
        $overnight = $end->lessThanOrEqualTo($start);
        if ($overnight) {
            $end->addDay();
        }

        // No time-in at all
        if ($timeIn === null) {
            if ($now->lessThan($start->copy()->addMinutes($limits['missed_in_after']))) {
                return null;
            }

            return ['type' => self::MISSED_TIME_IN, 'minutes' => self::minutesBetween($start, $now)];
        }

        // Overnight shifts are not checked for time-out or early logout:
        // the kiosk records them under two different calendar days.
        if ($overnight) {
            return null;
        }

        // Timed in, never timed out
        if ($timeOut === null) {
            if ($now->lessThan($end->copy()->addMinutes($limits['missed_out_after']))) {
                return null;
            }

            return ['type' => self::MISSED_TIME_OUT, 'minutes' => self::minutesBetween($end, $now)];
        }

        // Timed out before the shift ended
        $out = Carbon::parse($date . ' ' . $timeOut);
        if ($out->greaterThanOrEqualTo($end)) {
            return null;
        }

        $early = self::minutesBetween($out, $end);

        if ($early < max(1, $limits['early_threshold'])) {
            return null;
        }

        return ['type' => self::EARLY_LOGOUT, 'minutes' => $early];
    }

    private static function minutesBetween(Carbon $a, Carbon $b): int
    {
        return (int) floor(abs($a->diffInMinutes($b, false)));
    }
}