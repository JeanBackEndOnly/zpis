<?php

namespace Tests\Unit\Payroll;

use App\Console\Commands\BackupSystem;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Payroll step X2: backup names, retention and the schedule. No database. */
class BackupSystemTest extends TestCase
{
    private const NOW = 1_794_000_000;

    public function test_only_backup_files_are_recognised(): void
    {
        $this->assertTrue(BackupSystem::isBackupName('zpis-20261106-013000.tar.gz'));
        $this->assertFalse(BackupSystem::isBackupName('zpis-20261106-013000.tar'));
        $this->assertFalse(BackupSystem::isBackupName('zpis-x.tar.gz'));
        $this->assertFalse(BackupSystem::isBackupName('notes.txt'));
        $this->assertFalse(BackupSystem::isBackupName('../zpis-20261106-013000.tar.gz'));
    }

    public function test_old_backups_are_listed_and_recent_ones_are_kept(): void
    {
        $day = 86400;

        $expired = BackupSystem::expired([
            'zpis-20261010-013000.tar.gz' => self::NOW - 20 * $day,
            'zpis-20261026-013000.tar.gz' => self::NOW - 10 * $day,
            'zpis-20261105-013000.tar.gz' => self::NOW - 1 * $day,
        ], 14, self::NOW);

        $this->assertSame(['zpis-20261010-013000.tar.gz'], $expired);
    }

    public function test_the_newest_backup_is_kept_even_when_it_is_old(): void
    {
        $day = 86400;

        $expired = BackupSystem::expired([
            'zpis-20260801-013000.tar.gz' => self::NOW - 90 * $day,
            'zpis-20260901-013000.tar.gz' => self::NOW - 60 * $day,
        ], 14, self::NOW);

        $this->assertSame(['zpis-20260801-013000.tar.gz'], $expired);
    }

    public function test_other_files_are_never_listed_for_deletion(): void
    {
        $expired = BackupSystem::expired([
            'notes.txt'                   => 1,
            'zpis-x.tar.gz'               => 1,
            'zpis-20260101-013000.tar.gz' => 1,
        ], 14, self::NOW);

        $this->assertSame([], $expired);
    }

    public function test_no_backups_means_nothing_to_delete(): void
    {
        $this->assertSame([], BackupSystem::expired([], 14, self::NOW));
    }

    public function test_the_three_jobs_are_on_the_scheduler(): void
    {
        Artisan::call('schedule:list');
        $output = Artisan::output();

        $this->assertStringContainsString('payroll:mark-absences', $output);
        $this->assertStringContainsString('payroll:send-reminders', $output);
        $this->assertStringContainsString('zpis:backup', $output);
    }

    public function test_the_commands_are_registered(): void
    {
        $commands = array_keys(Artisan::all());

        $this->assertContains('payroll:mark-absences', $commands);
        $this->assertContains('payroll:send-reminders', $commands);
        $this->assertContains('zpis:backup', $commands);
    }
}