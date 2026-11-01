<?php

namespace App\Jobs;

use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\Payroll\PayrollComputationService;
use App\Services\Payroll\PayrollRunProgress;
use App\Support\Payroll\PayrollAudit;
use DomainException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Payroll step P6: computes (or recomputes) a payroll period in the background.
 * The employees are computed in small groups so the screen can show progress, and one audit row
 * ("computed" or "recomputed") is written when the run is finished.
 *
 * Needs a queue worker: php artisan queue:work
 */
class ComputePayrollRunJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const CHUNK = 50;

    public int $timeout = 1800;

    public int $tries = 1;

    /** @param array<int, int> $employeeIds */
    public function __construct(
        public readonly int $periodId,
        public readonly array $employeeIds,
        public readonly ?int $userId,
        public readonly bool $recompute,
    ) {
    }

    public function handle(PayrollComputationService $service): void
    {
        $period = PayrollPeriod::query()->findOrFail($this->periodId);

        PayrollRunProgress::running($period->id);

        $done     = 0;
        $computed = 0;
        $skipped  = [];

        try {
            foreach (array_chunk($this->employeeIds, self::CHUNK) as $chunk) {
                $period->refresh();

                $result    = $service->computePeriod($period, $chunk, null);
                $computed += $result['computed']->count();
                $skipped  += $result['skipped'];
                $done     += count($chunk);

                PayrollRunProgress::advance($period->id, $done, $computed, $skipped);
            }

            if ($computed > 0) {
                $this->audit($period->refresh(), $computed, $skipped);
            }

            PayrollRunProgress::finish($period->id, $computed, $skipped);
        } catch (DomainException $e) {
            PayrollRunProgress::fail($period->id, $e->getMessage());
        } catch (Throwable $e) {
            PayrollRunProgress::fail($period->id, 'The computation stopped because of an error. Please try again.');

            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        PayrollRunProgress::fail($this->periodId, 'The computation stopped because of an error. Please try again.');
    }

    /** @param array<int, string> $skipped */
    private function audit(PayrollPeriod $period, int $computed, array $skipped): void
    {
        $user    = $this->userId ? User::query()->find($this->userId) : null;
        $request = Request::create('/payroll/run', 'POST');
        $request->setUserResolver(fn () => $user);

        PayrollAudit::record(
            $request,
            $this->recompute ? PayrollAudit::RECOMPUTED : PayrollAudit::COMPUTED,
            $period,
            null,
            [
                'employees' => $computed,
                'skipped'   => count($skipped),
                'gross'     => (string) $period->total_gross,
                'net'       => (string) $period->total_net,
            ],
        );
    }
}