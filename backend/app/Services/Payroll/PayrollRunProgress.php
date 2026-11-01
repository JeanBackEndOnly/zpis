<?php

namespace App\Services\Payroll;

use Illuminate\Support\Facades\Cache;

/**
 * Progress of a background payroll computation (step P6), one entry per period.
 * Stored in the file cache so the screen can read it while the job is still running.
 *
 *   status: queued | running | done | failed
 */
final class PayrollRunProgress
{
    private const TTL_SECONDS   = 86400;
    private const STALE_MINUTES = 30;

    private function __construct()
    {
    }

    /** @return array<string, mixed>|null */
    public static function get(int $periodId): ?array
    {
        return self::store()->get(self::key($periodId));
    }

    /** True while a run is queued or running (a run that has not moved for 30 minutes is treated as dead). */
    public static function isActive(int $periodId): bool
    {
        $p = self::get($periodId);

        if (! $p || ! in_array($p['status'], ['queued', 'running'], true)) {
            return false;
        }

        return now()->diffInMinutes($p['updated_at']) < self::STALE_MINUTES;
    }

    public static function queued(int $periodId, int $total, ?int $userId, bool $recompute): array
    {
        return self::put($periodId, [
            'status'     => 'queued',
            'total'      => $total,
            'done'       => 0,
            'computed'   => 0,
            'skipped'    => [],
            'recompute'  => $recompute,
            'user_id'    => $userId,
            'message'    => 'Waiting for the queue worker.',
            'started_at' => now()->toIso8601String(),
            'finished_at' => null,
        ]);
    }

    public static function running(int $periodId): array
    {
        return self::update($periodId, ['status' => 'running', 'message' => 'Computing...']);
    }

    /** @param array<int, string> $skipped employee_id => reason */
    public static function advance(int $periodId, int $done, int $computed, array $skipped): array
    {
        return self::update($periodId, ['done' => $done, 'computed' => $computed, 'skipped' => $skipped]);
    }

    /** @param array<int, string> $skipped */
    public static function finish(int $periodId, int $computed, array $skipped): array
    {
        $message = $computed === 0
            ? 'Nobody could be computed. See the skipped list.'
            : "Computed {$computed} employee" . ($computed === 1 ? '' : 's') . '.';

        return self::update($periodId, [
            'status'      => 'done',
            'computed'    => $computed,
            'skipped'     => $skipped,
            'message'     => $message,
            'finished_at' => now()->toIso8601String(),
        ]);
    }

    public static function fail(int $periodId, string $message): array
    {
        return self::update($periodId, [
            'status'      => 'failed',
            'message'     => $message,
            'finished_at' => now()->toIso8601String(),
        ]);
    }

    public static function forget(int $periodId): void
    {
        self::store()->forget(self::key($periodId));
    }

    /** @param array<string, mixed> $changes */
    private static function update(int $periodId, array $changes): array
    {
        return self::put($periodId, $changes + (self::get($periodId) ?? []));
    }

    /** @param array<string, mixed> $data */
    private static function put(int $periodId, array $data): array
    {
        $data['updated_at'] = now()->toIso8601String();
        $data['percent']    = ($data['total'] ?? 0) > 0
            ? (int) floor((($data['done'] ?? 0) / $data['total']) * 100)
            : 0;

        self::store()->put(self::key($periodId), $data, self::TTL_SECONDS);

        return $data;
    }

    private static function key(int $periodId): string
    {
        return "payroll-run:{$periodId}";
    }

    private static function store(): \Illuminate\Contracts\Cache\Repository
    {
        return Cache::store('file');
    }
}