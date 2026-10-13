<?php

namespace App\Console\Commands;

use App\Models\EmployeeInformation;
use App\Models\LeaveCredit;
use Illuminate\Console\Command;

class GrantYearlyLeaveCredits extends Command
{
    protected $signature = 'leave:grant-yearly-credits
                            {--year= : Pretend it is this year, for testing (for example 2028)}';

    protected $description = 'Add the yearly leave credits (vacation 10, sick 10, others 10, special 1) on top of what employees already have, and fill in missing credit rows';

    public function handle(): int
    {
        $year = $this->option('year') !== null ? (int) $this->option('year') : (int) now()->year;

        if ($year < 2000 || $year > 2100) {
            $this->error('The --year value must be a year like 2028.');

            return self::FAILURE;
        }

        $created = 0;
        $added = 0;

        EmployeeInformation::query()
            ->select('id')
            ->chunkById(200, function ($employees) use ($year, &$created, &$added) {
                foreach ($employees as $employee) {
                    foreach (LeaveCredit::YEARLY_ALLOWANCE as $type => $days) {
                        $credit = LeaveCredit::query()
                            ->where('employee_id', $employee->id)
                            ->where('leave_type', $type)
                            ->first();

                        // Missing row (older employee): create it with this year's allowance
                        if (! $credit) {
                            LeaveCredit::create([
                                'employee_id' => $employee->id,
                                'leave_type'  => $type,
                                'used'        => 0,
                                'remaining'   => $days,
                                'credit_year' => $year,
                            ]);
                            $created++;

                            continue;
                        }

                        // The last year this credit received its allowance
                        $lastYear = $credit->credit_year ?? ($credit->updated_at?->year ?? $year);
                        $years = $year - $lastYear;

                        // Already given for this year: nothing to do (running the command twice is safe)
                        if ($years <= 0) {
                            continue;
                        }

                        // Credits add up: unused days stay, each missed year adds one allowance.
                        // "used" is the total used so far, so it is not touched.
                        $credit->forceFill([
                            'remaining'   => round((float) $credit->remaining + ($days * $years), 2),
                            'credit_year' => $year,
                        ])->save();
                        $added++;
                    }
                }
            });

        $this->info("Yearly leave credits for {$year}: {$created} created, {$added} topped up.");

        return self::SUCCESS;
    }
}