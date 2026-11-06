<?php

namespace Tests\Unit\Payroll;

use App\Services\Backup\BackupArchive;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Tests\TestCase;

/**
 * Payroll step X4: backup check, off-server copy, restore test and restore, end to end on a throw-away SQLite file.
 * Everything happens inside one temporary folder; the real storage folder and the real database are not touched.
 */
class BackupRestoreTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zpis-x4-' . bin2hex(random_bytes(4));
        mkdir($this->dir . DIRECTORY_SEPARATOR . 'private', 0700, true);

        $sqlite = $this->dir . DIRECTORY_SEPARATOR . 'live.sqlite';
        $pdo    = new PDO('sqlite:' . $sqlite);
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec('CREATE TABLE employee_information (id INTEGER PRIMARY KEY, sss_no TEXT NULL, philhealth_no TEXT NULL, pagibig_no TEXT NULL, tin_no TEXT NULL)');
        $pdo->exec('CREATE TABLE payslips (id INTEGER PRIMARY KEY, file_path TEXT NULL)');
        $pdo->exec("INSERT INTO users (id, name) VALUES (1, 'Ana'), (2, 'Ben')");
        $pdo->exec("INSERT INTO employee_information (id, sss_no) VALUES (1, '" . Crypt::encryptString('33-1234567-8') . "')");
        unset($pdo);

        config([
            'database.default'                     => 'sqlite',
            'database.connections.sqlite.database' => $sqlite,
            'filesystems.disks.local.root'         => $this->dir . DIRECTORY_SEPARATOR . 'private',
            'filesystems.disks.backup_offsite.root' => $this->dir . DIRECTORY_SEPARATOR . 'offsite',
            'payroll_reminders.backup.path'        => $this->dir . DIRECTORY_SEPARATOR . 'backups',
            'payroll_reminders.backup.offsite_disk' => null,
        ]);

        DB::purge('sqlite');
        Storage::forgetDisk(['local', 'backup_offsite']);
    }

    protected function tearDown(): void
    {
        DB::disconnect();
        BackupArchive::deleteFolder($this->dir);

        parent::tearDown();
    }

    private function addPayslip(int $id, string $path, bool $withFile): void
    {
        DB::table('payslips')->insert(['id' => $id, 'file_path' => $path]);

        if ($withFile) {
            $full = $this->dir . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
            @mkdir(dirname($full), 0700, true);
            file_put_contents($full, '%PDF-1.4 test payslip ' . $id);
        }
    }

    private function backups(): array
    {
        return glob($this->dir . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . 'zpis-*.tar.gz') ?: [];
    }

    public function test_a_backup_is_checked_after_it_is_made(): void
    {
        $this->addPayslip(1, 'payslips/1/1-abc.pdf', true);

        $this->assertSame(0, Artisan::call('zpis:backup'), Artisan::output());
        $this->assertCount(1, $this->backups());

        $info = BackupArchive::verify($this->backups()[0], 1);

        $this->assertSame('sqlite', $info['database']);
        $this->assertSame(1, $info['payslips']);
    }

    public function test_the_database_and_the_payslip_inside_the_backup_are_the_real_ones(): void
    {
        $this->addPayslip(1, 'payslips/1/1-abc.pdf', true);
        Artisan::call('zpis:backup');

        $folder = $this->dir . DIRECTORY_SEPARATOR . 'unpacked';
        BackupArchive::extract($this->backups()[0], $folder);

        $pdo = new PDO('sqlite:' . $folder . DIRECTORY_SEPARATOR . 'database.sqlite');

        $this->assertSame('2', (string) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertSame('payslips/1/1-abc.pdf', $pdo->query('SELECT file_path FROM payslips')->fetchColumn());
        $this->assertSame('%PDF-1.4 test payslip 1', file_get_contents($folder . DIRECTORY_SEPARATOR . 'payslips' . DIRECTORY_SEPARATOR . '1' . DIRECTORY_SEPARATOR . '1-abc.pdf'));

        unset($pdo);
    }

    public function test_the_backup_is_copied_to_the_off_server_disk(): void
    {
        config(['payroll_reminders.backup.offsite_disk' => 'backup_offsite']);

        $this->assertSame(0, Artisan::call('zpis:backup'));

        $copies = glob($this->dir . DIRECTORY_SEPARATOR . 'offsite' . DIRECTORY_SEPARATOR . 'zpis-backups' . DIRECTORY_SEPARATOR . 'zpis-*.tar.gz') ?: [];

        $this->assertCount(1, $copies);
        $this->assertSame(filesize($this->backups()[0]), filesize($copies[0]));
    }

    public function test_old_off_server_copies_are_deleted_but_the_newest_stays(): void
    {
        config(['payroll_reminders.backup.offsite_disk' => 'backup_offsite', 'payroll_reminders.backup.offsite_keep_days' => 30]);

        $folder = $this->dir . DIRECTORY_SEPARATOR . 'offsite' . DIRECTORY_SEPARATOR . 'zpis-backups';
        mkdir($folder, 0700, true);
        file_put_contents($folder . DIRECTORY_SEPARATOR . 'zpis-20260101-010000.tar.gz', 'old');
        touch($folder . DIRECTORY_SEPARATOR . 'zpis-20260101-010000.tar.gz', time() - 90 * 86400);

        $this->assertSame(0, Artisan::call('zpis:backup'));

        $this->assertFileDoesNotExist($folder . DIRECTORY_SEPARATOR . 'zpis-20260101-010000.tar.gz');
        $this->assertCount(1, glob($folder . DIRECTORY_SEPARATOR . 'zpis-*.tar.gz'));
    }

    public function test_the_restore_test_passes_for_a_good_backup_and_changes_nothing_live(): void
    {
        $this->addPayslip(1, 'payslips/1/1-abc.pdf', true);
        Artisan::call('zpis:backup');

        $exit   = Artisan::call('zpis:restore-test');
        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('Restore test passed', $output);
        $this->assertSame(2, DB::table('users')->count());
    }

    public function test_the_restore_test_fails_when_a_payslip_file_is_missing_from_the_backup(): void
    {
        $this->addPayslip(1, 'payslips/1/1-abc.pdf', false);
        Artisan::call('zpis:backup');

        $exit   = Artisan::call('zpis:restore-test');
        $output = Artisan::output();

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('Payslip files', $output);
    }

    public function test_the_restore_test_fails_when_the_encrypted_numbers_cannot_be_read(): void
    {
        DB::table('employee_information')->where('id', 1)->update(['sss_no' => 'not-encrypted-with-this-key']);
        Artisan::call('zpis:backup');

        $exit   = Artisan::call('zpis:restore-test');
        $output = Artisan::output();

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('APP_KEY', $output);
    }

    public function test_the_restore_test_says_so_when_there_is_no_backup(): void
    {
        $exit   = Artisan::call('zpis:restore-test');
        $output = Artisan::output();

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('No backup file was found', $output);
    }

    public function test_the_restore_test_warns_when_there_is_no_off_server_copy(): void
    {
        Artisan::call('zpis:backup');
        Artisan::call('zpis:restore-test');

        // Artisan::output() empties itself when it is read, so read it once
        $output = Artisan::output();

        $this->assertStringContainsString('Off-server copy', $output);
        $this->assertStringContainsString('WARN', $output);
    }

    public function test_a_restore_brings_back_the_database_and_the_payslip_files(): void
    {
        $this->addPayslip(1, 'payslips/1/1-abc.pdf', true);
        Artisan::call('zpis:backup');

        // Disaster: a user is gone and the payslip file is lost
        DB::table('users')->where('id', 2)->delete();
        unlink($this->dir . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'payslips' . DIRECTORY_SEPARATOR . '1' . DIRECTORY_SEPARATOR . '1-abc.pdf');
        $this->assertSame(1, DB::table('users')->count());

        $this->assertSame(0, Artisan::call('zpis:restore', ['--force' => true, '--no-safety-backup' => true]), Artisan::output());

        DB::purge('sqlite');

        $this->assertSame(2, DB::table('users')->count());
        $this->assertFileExists($this->dir . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'payslips' . DIRECTORY_SEPARATOR . '1' . DIRECTORY_SEPARATOR . '1-abc.pdf');
    }

    public function test_a_restore_makes_a_safety_backup_first_and_keeps_the_old_backups(): void
    {
        Artisan::call('zpis:backup');
        $first = $this->backups()[0];

        // The chosen backup is old enough to be deleted by a normal prune, as long as it is not the newest
        touch($first, time() - 400 * 86400);
        sleep(1);

        $this->assertSame(0, Artisan::call('zpis:restore', ['--force' => true]));

        $this->assertFileExists($first);
        $this->assertCount(2, $this->backups());
    }

    public function test_a_restore_without_the_word_restore_changes_nothing(): void
    {
        Artisan::call('zpis:backup');
        DB::table('users')->where('id', 2)->delete();

        $this->artisan('zpis:restore --no-safety-backup')
            ->expectsQuestion('Type RESTORE to continue', 'no')
            ->assertSuccessful();

        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_newest_picks_the_latest_backup_and_ignores_other_files(): void
    {
        $dir = $this->dir . DIRECTORY_SEPARATOR . 'backups';
        mkdir($dir, 0700, true);

        foreach (['zpis-20261101-010000.tar.gz' => 100, 'zpis-20261105-010000.tar.gz' => 300, 'notes.tar.gz' => 900] as $name => $time) {
            file_put_contents($dir . DIRECTORY_SEPARATOR . $name, 'x');
            touch($dir . DIRECTORY_SEPARATOR . $name, $time);
        }

        $this->assertSame('zpis-20261105-010000.tar.gz', basename((string) BackupArchive::newest($dir)));
        $this->assertNull(BackupArchive::newest($this->dir . DIRECTORY_SEPARATOR . 'nothing'));
    }

    public function test_a_file_that_is_not_a_backup_is_refused(): void
    {
        $this->expectException(RuntimeException::class);

        BackupArchive::verify($this->dir . DIRECTORY_SEPARATOR . 'missing.tar.gz');
    }

    public function test_the_commands_are_registered(): void
    {
        $commands = array_keys(Artisan::all());

        $this->assertContains('zpis:restore-test', $commands);
        $this->assertContains('zpis:restore', $commands);
    }
}