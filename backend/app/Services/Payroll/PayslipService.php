<?php

namespace App\Services\Payroll;

use App\Models\PayrollDetail;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\User;
use App\Support\Payroll\PayrollAudit;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Payroll step P7: makes, stores and serves payslips.
 *
 *  generateDraft / generatePeriod   draft payslips of a computed run (only Payroll and Admin can open them)
 *  releasePeriod                    called by the release in step A4: final payslips, released_at set
 *  reissue                          the PDF of a released payslip is made again from its saved copy
 *  open                             contents of the PDF for a signed-in user (policy checked by the controller)
 *
 * Files live on the private disk ("local" = storage/app/private) and are only served through a permission
 * check, never by a public link.
 */
class PayslipService
{
    private const DISK = 'local';

    public function __construct(
        private readonly PayslipBuilder $builder,
        private readonly PayslipPdf $pdf,
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | Generate
    |--------------------------------------------------------------------------
    */

    /** @throws DomainException */
    public function generateDraft(PayrollDetail $detail, ?User $by): Payslip
    {
        $detail->loadMissing('period');

        if (! in_array($detail->period->status, [
            PayrollPeriod::STATUS_COMPUTED, PayrollPeriod::STATUS_UNDER_REVIEW, PayrollPeriod::STATUS_APPROVED,
        ], true)) {
            throw new DomainException('Draft payslips can only be made for a computed, under review or approved period.');
        }

        if ($detail->held) {
            throw new DomainException('This employee is on hold, so no payslip is made.');
        }

        $slip = Payslip::query()->firstOrNew(['payroll_detail_id' => $detail->id]);

        if ($slip->isReleased()) {
            throw new DomainException('This payslip is already released.');
        }

        return $this->store($slip, $detail, $this->builder->build($detail, true), $by);
    }

    /**
     * Draft payslips for the whole period or for some employees.
     *
     * @param  array<int, int>|null  $employeeIds
     * @return array{generated: int, skipped: array<int, string>}
     */
    public function generatePeriod(PayrollPeriod $period, ?array $employeeIds, ?User $by): array
    {
        @set_time_limit(600);

        $details = $period->details()
            ->where('held', false)
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('employee_id', $employeeIds))
            ->get();

        $generated = 0;
        $skipped   = [];

        foreach ($details as $detail) {
            try {
                $this->generateDraft($detail->setRelation('period', $period), $by);
                $generated++;
            } catch (DomainException $e) {
                $skipped[$detail->employee_id] = $e->getMessage();
            }
        }

        return ['generated' => $generated, 'skipped' => $skipped];
    }

    /**
     * Step A4 calls this when Admin releases a period: the final payslip of every employee that is not on hold.
     * The saved copy is built again here, so what is released is exactly the result of the approved run.
     *
     * @return Collection<int, Payslip>
     */
    public function releasePeriod(PayrollPeriod $period, ?User $by = null, ?CarbonInterface $at = null): Collection
    {
        @set_time_limit(900);

        $at ??= now();
        $out  = collect();

        foreach ($period->details()->where('held', false)->get() as $detail) {
            $detail->setRelation('period', $period);

            $slip = Payslip::query()->firstOrNew(['payroll_detail_id' => $detail->id]);
            $slip = $this->store($slip, $detail, $this->builder->build($detail, false), $by, $at);

            $out->push($slip);
        }

        return $out;
    }

    /*
    |--------------------------------------------------------------------------
    | Reprint, reissue, open
    |--------------------------------------------------------------------------
    */

    /**
     * Make the PDF of a released payslip again from its saved copy (lost file, template fix).
     * The figures never change. The reason is required and the action is logged.
     *
     * @throws DomainException
     */
    public function reissue(Request $request, Payslip $payslip, string $reason): Payslip
    {
        if (! $payslip->isReleased()) {
            throw new DomainException('Only a released payslip is reissued. A draft is simply generated again.');
        }

        return DB::transaction(function () use ($request, $payslip, $reason) {
            $data          = $payslip->data;
            $data['draft'] = false;

            $this->write($payslip, $data);

            $payslip->forceFill(['reissue_count' => $payslip->reissue_count + 1])->save();

            PayrollAudit::record(
                $request,
                PayrollAudit::PAYSLIP_REPRINTED,
                $payslip,
                ['reissue_count' => $payslip->reissue_count - 1],
                ['reissue_count' => $payslip->reissue_count, 'employee_id' => $payslip->employee_id, 'reissued' => true],
                $reason,
            );

            return $payslip;
        });
    }

    /**
     * The PDF of a payslip for the signed-in user. Records the view, download or reprint in the activity log,
     * and the first time the employee opens a released payslip.
     *
     * @param  string  $mode  view | download | reprint
     * @return array{content: string, filename: string}
     */
    public function open(Request $request, Payslip $payslip, string $mode = 'view'): array
    {
        $payslip->loadMissing(['employee.user:id,first_name,middle_name,last_name,suffix', 'period']);

        $user  = $request->user();
        $owner = $user && $payslip->employee?->user_id === $user->id;

        if ($payslip->isReleased() && $owner && $payslip->first_viewed_at === null) {
            $payslip->forceFill(['first_viewed_at' => now()])->save();
        }

        PayrollAudit::record(
            $request,
            match ($mode) {
                'download' => PayrollAudit::PAYSLIP_DOWNLOADED,
                'reprint'  => PayrollAudit::PAYSLIP_REPRINTED,
                default    => PayrollAudit::PAYSLIP_VIEWED,
            },
            $payslip,
            null,
            [
                'employee_id' => $payslip->employee_id,
                'owner'       => $owner,
                'released'    => $payslip->isReleased(),
            ],
        );

        return ['content' => $this->contents($payslip), 'filename' => $this->filename($payslip->data)];
    }

    /**
     * A draft preview of a result that has no stored payslip yet. Nothing is saved.
     *
     * @return array{content: string, filename: string}
     */
    public function preview(Request $request, PayrollDetail $detail): array
    {
        $data = $this->builder->build($detail, true);

        PayrollAudit::record($request, PayrollAudit::PAYSLIP_VIEWED, $detail, null, [
            'employee_id' => $detail->employee_id,
            'preview'     => true,
        ]);

        return ['content' => $this->pdf->render($data), 'filename' => $this->filename($data)];
    }

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    */

    /** @param array<string, mixed> $data */
    private function store(Payslip $slip, PayrollDetail $detail, array $data, ?User $by, ?CarbonInterface $releasedAt = null): Payslip
    {
        $slip->fill([
            'payroll_detail_id' => $detail->id,
            'employee_id'       => $detail->employee_id,
            'payroll_period_id' => $detail->payroll_period_id,
            'data'              => $data,
            'generated_by'      => $by?->id,
            'generated_at'      => now(),
        ]);

        if ($releasedAt) {
            $slip->released_at = $releasedAt;
        }

        $slip->save();

        $this->write($slip, $data);

        return $slip;
    }

    /** Draws the PDF and saves it on the private disk (the same file name is kept on reissue). */
    private function write(Payslip $slip, array $data): void
    {
        $path = $slip->file_path
            ?: 'payslips/' . $slip->payroll_period_id . '/' . $slip->payroll_detail_id . '-' . Str::random(24) . '.pdf';

        if (! Storage::disk(self::DISK)->put($path, $this->pdf->render($data))) {
            throw new RuntimeException('The payslip file could not be saved.');
        }

        if ($slip->file_path !== $path) {
            $slip->forceFill(['file_path' => $path])->save();
        }
    }

    /** The stored PDF; if the file is missing it is made again from the saved copy. */
    private function contents(Payslip $slip): string
    {
        $disk = Storage::disk(self::DISK);

        if ($slip->file_path && $disk->exists($slip->file_path)) {
            return (string) $disk->get($slip->file_path);
        }

        Log::warning('Payslip file missing, making it again from the saved copy.', ['payslip_id' => $slip->id]);

        $this->write($slip, $slip->data);

        return (string) $disk->get($slip->file_path);
    }

    /** @param array<string, mixed> $data */
    private function filename(array $data): string
    {
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($data['employee']['employment_id'] ?? 'employee'));

        return "payslip-{$id}-{$data['period']['start']}-to-{$data['period']['end']}.pdf";
    }
}