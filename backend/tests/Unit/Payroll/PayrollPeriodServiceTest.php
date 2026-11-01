<?php

namespace Tests\Unit\Payroll;

use App\Models\PayrollPeriod;
use App\Services\Payroll\PayrollPeriodService;
use Tests\TestCase;

/** Payroll periods (step P2): the year plan, with no database. */
class PayrollPeriodServiceTest extends TestCase
{
    public function test_semi_monthly_gives_24_periods_that_follow_each_other(): void
    {
        $plan = PayrollPeriodService::plan(2027, PayrollPeriod::TYPE_SEMI_MONTHLY, 15, 5);

        $this->assertCount(24, $plan);
        $this->assertSame(['2027-01-01', '2027-01-15', '2027-01-20'], array_values($plan[0]));
        $this->assertSame(['2027-01-16', '2027-01-31', '2027-02-05'], array_values($plan[1]));
        $this->assertSame('2027-02-28', $plan[3]['period_end']); // February, not a leap year
        $this->assertSame('2027-12-31', $plan[23]['period_end']);

        for ($i = 1; $i < 24; $i++) {
            $this->assertSame(
                date('Y-m-d', strtotime($plan[$i - 1]['period_end'] . ' +1 day')),
                $plan[$i]['period_start'],
                "period {$i} must start the day after the one before"
            );
        }
    }

    public function test_monthly_gives_12_periods_and_leap_february(): void
    {
        $plan = PayrollPeriodService::plan(2028, PayrollPeriod::TYPE_MONTHLY, 15, 0);

        $this->assertCount(12, $plan);
        $this->assertSame('2028-02-29', $plan[1]['period_end']);
        $this->assertSame('2028-02-29', $plan[1]['pay_date']);
    }

    public function test_weekly_covers_the_whole_year_without_gaps(): void
    {
        $plan = PayrollPeriodService::plan(2027, PayrollPeriod::TYPE_WEEKLY, 15, 3);

        $this->assertSame('2027-01-01', $plan[0]['period_start']);
        $this->assertSame('2027-01-03', $plan[0]['period_end']); // 1 Jan 2027 is a Friday, the week ends Sunday
        $this->assertSame('2027-12-31', end($plan)['period_end']);

        for ($i = 1; $i < count($plan); $i++) {
            $this->assertSame(
                date('Y-m-d', strtotime($plan[$i - 1]['period_end'] . ' +1 day')),
                $plan[$i]['period_start']
            );
        }
    }
}