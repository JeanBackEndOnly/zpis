<?php

namespace App\Services\Attendance;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The time that attendance is stamped with. It cannot be changed from the computer's clock.
 *
 * The problem: the attendance server used now(), which reads the computer's clock. When the computer that
 * runs the server is also the one that anybody can sit at (a kiosk PC, XAMPP, php artisan serve), changing
 * the Windows time changes now() too, so a late employee could set the clock back and look on time.
 *
 * How this class solves it:
 *
 *  1. It asks an outside time source (the "Date" header of a few well known HTTPS sites, config
 *     attendance.time_sources) what the real time is, and remembers it as an ANCHOR:
 *     "at this exact moment of the monotonic timer, the real time was X".
 *  2. From then on the time is  anchor time + (monotonic timer now - monotonic timer at the anchor).
 *     The monotonic timer (PHP hrtime) only counts forward since the computer started and does NOT
 *     change when somebody edits the date or time in Windows / Linux. So the answer stays correct.
 *  3. The anchor is refreshed every few minutes. Every refresh also measures how far the computer's own clock
 *     is from the real time ("drift"); a big drift is written to the log as a possible clock change.
 *  4. If the internet is not reachable, the last anchor keeps working (the monotonic timer keeps counting) and a
 *     clock that was moved BACK is ignored. If there has never been an anchor, or the computer was restarted,
 *     the computer's clock is used as the starting point, but never a time earlier than the latest time this
 *     class already handed out (so "set the clock back, then restart" does not take the system back in time).
 *     Offline, a clock moved FORWARD is accepted (that is how a clock that was wrong gets corrected); as soon as
 *     the internet is back, the outside source decides again.
 *
 * To start over (for example after fixing a wrong computer clock for good): php artisan cache:clear
 *
 * Settings (config/attendance.php, .env):
 *   ATTENDANCE_TRUSTED_TIME=true            turn the whole thing on/off (default on)
 *   ATTENDANCE_TIME_SOURCES=https://...,... comma separated list of sites used as time source
 *   ATTENDANCE_CLOCK_TOLERANCE_SECONDS=120  difference that counts as "the clock was changed"
 */
class TrustedClock
{
    /** Re-check the outside time source after this many seconds (the anchor keeps working in between). */
    private const REFRESH_SECONDS = 300;

    /** Do not write the "latest time handed out" to the cache more often than this. */
    private const MARK_WRITE_SECONDS = 20;

    private static ?array $memory = null;

    /** The real current time, in the application timezone (config app.timezone). */
    public static function now(): Carbon
    {
        // Automated tests freeze time with Carbon::setTestNow(); respect that. Also allow switching off in .env.
        if (Carbon::hasTestNow() || ! config('attendance.trusted_time', true)) {
            return Carbon::now();
        }

        try {
            $ms = self::currentMilliseconds();
        } catch (\Throwable $e) {
            // The clock must never be the reason a scan fails: fall back to the computer's clock and log it.
            Log::error('TrustedClock failed, using the computer clock: ' . $e->getMessage(), ['exception' => $e]);

            return Carbon::now();
        }

        return Carbon::createFromTimestampMs($ms, (string) config('app.timezone', 'UTC'));
    }

    /**
     * How the computer's own clock compares with the trusted time, in seconds (positive = the computer is ahead,
     * negative = the computer is behind), and whether the trusted time was confirmed by an outside source.
     * Used for the log and for the kiosk screen.
     */
    public static function status(): array
    {
        $now = self::now();
        $anchor = self::anchor();

        return [
            'drift_seconds' => (int) round(microtime(true) - ($now->getTimestampMs() / 1000)),
            'verified' => (bool) ($anchor['verified'] ?? false),
        ];
    }

    /** True when the computer's clock is further away from the trusted time than the allowed tolerance. */
    public static function clockLooksChanged(): bool
    {
        if (Carbon::hasTestNow() || ! config('attendance.trusted_time', true)) {
            return false;
        }

        return abs(self::status()['drift_seconds']) > max(5, (int) config('attendance.clock_tolerance_seconds', 120));
    }

    /** Forget the saved anchor (the same thing happens with php artisan cache:clear). */
    public static function reset(): void
    {
        self::$memory = null;
        Cache::forget(self::anchorKey());
        Cache::forget(self::attemptKey());
        Cache::forget(self::markKey());
    }

    /* ------------------------------------------------------------------ internals */

    private static function currentMilliseconds(): int
    {
        $anchor = self::anchor();
        $mono = self::mono();
        $wall = self::wall();
        $tolerance = self::toleranceMs();

        // How far the computer's clock moved compared with the monotonic timer since the anchor was taken.
        //   about 0 ......... nobody touched the clock
        //   very negative ... the clock was set BACK (the cheating case)
        //   very positive ... the clock was set forward, or the computer was restarted (the timer starts again)
        $shift = 0;
        $restarted = false;

        if ($anchor !== null) {
            $restarted = $mono < $anchor['mono_ns'];
            $shift = ($wall - intdiv($mono, 1000000)) - ($anchor['wall_ms'] - intdiv($anchor['mono_ns'], 1000000));
        }

        $needsRefresh = $anchor === null
            || $restarted
            || ! $anchor['verified']                                       // never confirmed: keep trying
            || ($mono - $anchor['mono_ns']) / 1e9 >= self::REFRESH_SECONDS  // time to check again
            || abs($shift) > $tolerance;                                   // the clock was touched: check now

        $synced = false;

        if ($needsRefresh && self::shouldTryNetwork($anchor)) {
            $fresh = self::syncFromNetwork();

            if ($fresh !== null) {
                $anchor = $fresh;
                $synced = true;
                self::warnIfClockChanged($anchor);
            }
        }

        if ($anchor === null || (! $synced && ($restarted || $shift > $tolerance))) {
            // No reference at all, or the computer restarted / the clock moved forward and no outside source can
            // be reached: start again from the computer's clock, but never earlier than the latest time handed out.
            $anchor = self::reanchorFromLocal($wall, $mono);
        } elseif (! $synced && $shift < -$tolerance) {
            // The clock was set back and the outside source cannot be reached: ignore the computer's clock.
            self::warnOnce('rollback', 'TrustedClock: the computer clock was moved back. It is ignored; attendance keeps the real time.', [
                'moved_back_seconds' => (int) round(-$shift / 1000),
            ]);
        }

        $trusted = $anchor['trusted_ms'] + (int) round(($mono - $anchor['mono_ns']) / 1e6);

        self::rememberLatest($trusted);

        return $trusted;
    }

    /**
     * Do not ask the outside source on every scan: a failed attempt is repeated at most once a minute (once every
     * 5 seconds while there is no anchor at all), so a missing internet connection does not slow the scans down.
     * The waiting time is measured with the monotonic timer, not with the clock that can be changed by hand.
     */
    private static function shouldTryNetwork(?array $anchor): bool
    {
        if (self::sources() === []) {
            return false;
        }

        $mono = self::mono();
        $last = Cache::get(self::attemptKey());
        $wait = $anchor === null ? 5 : 60;

        if (is_int($last) && $mono >= $last && ($mono - $last) / 1e9 < $wait) {
            return false;
        }

        Cache::forever(self::attemptKey(), $mono);

        return true;
    }

    /** Ask the outside time source and save a new anchor, or return null when none could be reached. */
    private static function syncFromNetwork(): ?array
    {
        foreach (self::sources() as $url) {
            try {
                $before = self::mono();
                $response = Http::timeout(3)->connectTimeout(2)->withHeaders(['Cache-Control' => 'no-cache'])->head($url);
                $after = self::mono();
                $date = $response->header('Date');

                if ($date === '' || $date === null) {
                    continue;
                }

                $serverMs = Carbon::parse($date)->getTimestampMs();

                // The Date header is whole seconds (+500 ms on average) and took half the round trip to arrive.
                $trustedMs = $serverMs + 500 + (int) round((($after - $before) / 2) / 1e6);

                return self::storeAnchor($trustedMs, $after, true);
            } catch (\Throwable $e) {
                Log::notice('TrustedClock: time source not reachable (' . $url . '): ' . $e->getMessage());
            }
        }

        return null;
    }

    private static function reanchorFromLocal(int $wallMs, int $mono): array
    {
        $latest = (int) Cache::get(self::markKey(), 0);

        return self::storeAnchor(max($wallMs, $latest), $mono, false);
    }

    private static function storeAnchor(int $trustedMs, int $mono, bool $verified): array
    {
        $anchor = [
            'trusted_ms' => $trustedMs,
            'mono_ns' => $mono,
            'wall_ms' => self::wall(),
            'verified' => $verified,
        ];

        self::$memory = $anchor;
        Cache::forever(self::anchorKey(), $anchor);

        return $anchor;
    }

    private static function anchor(): ?array
    {
        if (self::$memory !== null) {
            return self::$memory;
        }

        $saved = Cache::get(self::anchorKey());

        if (! is_array($saved) || ! isset($saved['trusted_ms'], $saved['mono_ns'], $saved['verified'])) {
            return null;
        }

        return self::$memory = $saved;
    }

    /** Write a possible clock change to the log, once per new anchor. */
    private static function warnIfClockChanged(array $anchor): void
    {
        $drift = (int) round(($anchor['wall_ms'] - $anchor['trusted_ms']) / 1000);

        if (abs($drift) > max(5, (int) config('attendance.clock_tolerance_seconds', 120))) {
            self::warnOnce('drift', 'TrustedClock: the computer clock differs from the real time. Attendance uses the real time.', [
                'computer_clock_is_ahead_by_seconds' => $drift,
                'real_time_utc' => Carbon::createFromTimestampMs($anchor['trusted_ms'], 'UTC')->toIso8601String(),
            ]);
        }
    }

    /** Log a warning, but not more than once every 10 minutes per kind, so the log does not fill up. */
    private static function warnOnce(string $kind, string $message, array $context = []): void
    {
        if (Cache::add('trusted-clock:warned:' . $kind, 1, now()->addMinutes(10))) {
            Log::warning($message, $context);
        }
    }

    /** Remember the latest time handed out, so a restart after a clock rollback cannot go back in time. */
    private static function rememberLatest(int $trustedMs): void
    {
        $saved = (int) Cache::get(self::markKey(), 0);

        if ($trustedMs - $saved >= self::MARK_WRITE_SECONDS * 1000) {
            Cache::forever(self::markKey(), $trustedMs);
        }
    }

    /** Monotonic timer in nanoseconds: ignores any change made to the date or time of the computer. */
    private static function mono(): int
    {
        return (int) hrtime(true);
    }

    /** The computer's own clock in milliseconds (this is the one that can be changed by hand). */
    private static function wall(): int
    {
        return (int) round(microtime(true) * 1000);
    }

    private static function toleranceMs(): int
    {
        return max(5, (int) config('attendance.clock_tolerance_seconds', 120)) * 1000;
    }

    /** @return string[] */
    private static function sources(): array
    {
        return array_values(array_filter((array) config('attendance.time_sources', [])));
    }

    // The monotonic timer only means something on the computer that read it, so every machine has its own anchor.
    private static function anchorKey(): string
    {
        return 'trusted-clock:anchor:' . gethostname();
    }

    private static function attemptKey(): string
    {
        return 'trusted-clock:last-attempt:' . gethostname();
    }

    // The latest time handed out is shared (it is a real time, valid on every machine).
    private static function markKey(): string
    {
        return 'trusted-clock:latest';
    }
}