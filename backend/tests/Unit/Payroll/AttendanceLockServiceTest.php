<?php

namespace Tests\Unit\Payroll;

use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\Payroll\AttendanceLockService;
use DomainException;
use PHPUnit\Framework\TestCase;

/**
 * AttendanceLockService unit tests (steps P3 / H3).
 */
class AttendanceLockServiceTest extends TestCase
{
    public function test_hr_is_blocked_on_locked_payroll_date(): void
    {
        $lockService = new class extends AttendanceLockService {
            public function getLockingPeriod(\Carbon\CarbonInterface|string $date): ?PayrollPeriod
            {
                if ($date === '2026-11-05') {
                    $period = new PayrollPeriod();
                    $period->id = 99;
                    $period->status = PayrollPeriod::STATUS_APPROVED;
                    $period->period_start = \Carbon\Carbon::parse('2026-11-01');
                    $period->period_end   = \Carbon\Carbon::parse('2026-11-15');

                    return $period;
                }

                return null;
            }
        };

        $hrUser = (new User())->forceFill(['id' => 12, 'user_role' => User::ROLE_HR]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Attendance on 2026-11-05 cannot be edited because it is inside an approved or released payroll period');

        $lockService->assertDateNotLocked('2026-11-05', $hrUser);
    }

    public function test_admin_requires_reason_to_override_locked_date(): void
    {
        $lockService = new class extends AttendanceLockService {
            public function getLockingPeriod(\Carbon\CarbonInterface|string $date): ?PayrollPeriod
            {
                $period = new PayrollPeriod();
                $period->id = 99;
                $period->status = PayrollPeriod::STATUS_RELEASED;
                $period->period_start = \Carbon\Carbon::parse('2026-11-01');
                $period->period_end   = \Carbon\Carbon::parse('2026-11-15');

                return $period;
            }
        };

        $adminUser = (new User())->forceFill(['id' => 1, 'user_role' => User::ROLE_ADMIN]);

        // Missing reason throws
        try {
            $lockService->assertDateNotLocked('2026-11-05', $adminUser, '');
            $this->fail('Expected DomainException was not thrown.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('An admin override reason is required', $e->getMessage());
        }

        // With reason succeeds without exception
        $lockService->assertDateNotLocked('2026-11-05', $adminUser, 'Late DTR biometric correction requested');
        $this->assertTrue(true);
    }
}