<?php

namespace App\Services\Attendance;

use Carbon\Carbon;

/**
 * Works out the hours of one attendance day for the Daily Time Record.
 *
 * A day has up to four punches: time in (AM), time out (AM), time in (PM), time out (PM).
 *
 *  - When the lunch punches (time out AM and time in PM) are both recorded and in the right order,
 *    the day is two segments: [time in AM -> time out AM] and [time in PM -> time out PM].
 *    The lunch between them is simply not counted, and break_minutes is the real lunch length.
 *  - Otherwise the day is one segment [time in -> time out] and the standard break
 *    ($breakMinutes) is deducted, but only when the time inside the shift reaches $breakAfterMinutes.
 *
 * Outputs:
 *  - raw_minutes          time present (all segments, the lunch is not included)
 *  - within_shift_minutes only the part that falls inside the scheduled shift
 *  - beyond_shift_minutes the part outside the shift (early arrival / late stay).
 *                         It is NOT paid as overtime unless an overtime request is approved.
 *  - break_minutes        the break: the real lunch when recorded, else the standard break deducted
 *  - regular_minutes      the regular hours
 *
 * No framework code here (no config(), no database), so it is easy to unit test.
 */
class WorkHours
{
    /**
     * @param  string       $date               Day, Y-m-d
     * @param  string|null  $timeIn             Time in (AM), H:i:s
     * @param  string|null  $timeOut            Time out (PM), H:i:s
     * @param  string|null  $shiftFrom          Scheduled start, H:i:s (null = no schedule that day)
     * @param  string|null  $shiftTo            Scheduled end, H:i:s
     * @param  int          $breakMinutes       Standard break to deduct when no lunch punches exist (0 = none)
     * @param  int          $breakAfterMinutes  Deduct the standard break only when the time inside the shift reaches this
     * @param  string|null  $timeOutAm          Time out (AM), going to lunch, H:i:s
     * @param  string|null  $timeInPm           Time in (PM), back from lunch, H:i:s
     * @return array{raw_minutes:int, within_shift_minutes:int, beyond_shift_minutes:int, break_minutes:int, regular_minutes:int}|null
     *         null when the day has no complete time in / time out
     */
    public static function calculate(
        string $date,
        ?string $timeIn,
        ?string $timeOut,
        ?string $shiftFrom = null,
        ?string $shiftTo = null,
        int $breakMinutes = 0,
        int $breakAfterMinutes = 300,
        ?string $timeOutAm = null,
        ?string $timeInPm = null,
    ): ?array {
        if (! $timeIn || ! $timeOut) {
            return null;
        }

        $in = Carbon::parse($date . ' ' . $timeIn);
        $out = Carbon::parse($date . ' ' . $timeOut);

        // A time out that is not after the time in counts as no hours (same as before)
        if ($out->lessThanOrEqualTo($in)) {
            return [
                'raw_minutes'          => 0,
                'within_shift_minutes' => 0,
                'beyond_shift_minutes' => 0,
                'break_minutes'        => 0,
                'regular_minutes'      => 0,
            ];
        }

        // One segment, or two when the lunch punches are both there and in the right order
        $segments = [[$in, $out]];
        $lunch = null;

        if ($timeOutAm && $timeInPm) {
            $am = Carbon::parse($date . ' ' . $timeOutAm);
            $pm = Carbon::parse($date . ' ' . $timeInPm);

            if ($am->greaterThan($in) && $pm->greaterThanOrEqualTo($am) && $out->greaterThan($pm)) {
                $segments = [[$in, $am], [$pm, $out]];
                $lunch = self::minutesBetween($am, $pm);
            }
        }

        // The scheduled shift. A shift that ends after midnight (end not later than start)
        // is not supported yet, so it is left uncapped.
        $start = null;
        $end = null;
        if ($shiftFrom && $shiftTo) {
            $s = Carbon::parse($date . ' ' . $shiftFrom);
            $e = Carbon::parse($date . ' ' . $shiftTo);

            if ($e->greaterThan($s)) {
                $start = $s;
                $end = $e;
            }
        }

        $raw = 0;
        $within = 0;

        foreach ($segments as [$from, $to]) {
            $raw += self::minutesBetween($from, $to);

            if ($start === null) {
                $within += self::minutesBetween($from, $to);
                continue;
            }

            $capFrom = $from->greaterThan($start) ? $from : $start;
            $capTo = $to->lessThan($end) ? $to : $end;

            if ($capTo->greaterThan($capFrom)) {
                $within += self::minutesBetween($capFrom, $capTo);
            }
        }

        if ($lunch !== null) {
            // The real lunch is already outside the segments, nothing more to deduct
            $break = $lunch;
            $regular = $within;
        } else {
            $break = ($breakMinutes > 0 && $within >= $breakAfterMinutes)
                ? min($breakMinutes, $within)
                : 0;
            $regular = $within - $break;
        }

        return [
            'raw_minutes'          => $raw,
            'within_shift_minutes' => $within,
            'beyond_shift_minutes' => $raw - $within,
            'break_minutes'        => $break,
            'regular_minutes'      => $regular,
        ];
    }

    // Whole minutes between two moments (seconds are dropped)
    private static function minutesBetween(Carbon $from, Carbon $to): int
    {
        return intdiv($to->getTimestamp() - $from->getTimestamp(), 60);
    }
}