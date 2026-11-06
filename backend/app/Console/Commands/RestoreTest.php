<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupArchive;
use App\Services\Backup\DatabaseLoader;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Payroll step X4: the restore test. Run it before go-live and after every change of server or database.
 *
 * It takes a backup (the newest one by default), loads it into a SCRATCH database (never the live one), and checks
 * that everything needed to run payroll again came back:
 *   1. the backup file opens and has a database file,
 *   2. the database loads without an error,
 *   3. every table of the live system is in the restored copy,
 *   4. the encrypted numbers (government IDs, bank accounts) can be read with the current APP_KEY,
 *   5. every payslip file named in the restored database is in the backup,
 *   6. an off-server copy is set up.
 * Then the scratch copy is deleted. Nothing live is changed.
 *
 * php artisan zpis:restore-test                     newest backup on this server
 * php artisan zpis:restore-test --offsite           newest copy on the off-server disk (proves that copy works)
 * php artisan zpis:restore-test zpis-20261106-013000.tar.gz
 */
class RestoreTest extends Command
{
    protected $signature = 'zpis:restore-test
                            {file? : Backup file name or full path (default: the newest backup)}
                            {--offsite : Take the backup from the off-server disk}';

    protected $description = 'Prove a backup works: load it into a scratch database and check it (nothing live is changed)';

    /** Tables whose row counts are shown next to the live ones */
    private const KEY_TABLES = ['users', 'employee_information', 'payroll_periods', 'payroll_details', 'payslips'];

    /** Encrypted columns: table => columns (see the models, steps P1 and X3) */
    private const ENCRYPTED = [
        'employee_information' => ['sss_no', 'philhealth_no', 'pagibig_no', 'tin_no'],
        'employee_pay_profiles' => ['account_number'],
    ];

    /** @var array<int, array{0: string, 1: string, 2: string}> */
    private array $results = [];

    public function handle(): int
    {
        $found  = null;
        $folder = null;
        $driver = DatabaseLoader::driver();
        $scratch = (string) config('payroll_reminders.backup.restore_test_database', 'zpis_restore_test');

        try {
            $found = BackupArchive::locate($this->argument('file'), (bool) $this->option('offsite'));
            $this->line('Backup: ' . basename($found['path']) . ($this->option('offsite') ? ' (from the off-server disk)' : ''));

            // 1. The file
            $folder = rtrim(dirname($found['path']), '/\\') . DIRECTORY_SEPARATOR . '.restore-test-' . bin2hex(random_bytes(4));
            BackupArchive::extract($found['path'], $folder);
            $info = BackupArchive::inspect($folder);

            $this->record('ok', 'Backup file', sprintf('opens; database file %s KB, %d payslip file(s)', max(1, (int) round($info['database_bytes'] / 1024)), count($info['payslips'])));

            if ($info['database'] !== ($driver === 'sqlite' ? 'sqlite' : 'mysql')) {
                throw new RuntimeException("The backup holds a {$info['database']} database but this system uses {$driver}.");
            }

            // 2. Load it into the scratch copy
            $connection = $this->loadScratch($driver, $info['database_file'], $scratch);
            $this->record('ok', 'Database loads', $driver === 'sqlite' ? 'the SQLite file opens' : "loaded into the scratch database \"{$scratch}\"");

            // 3 to 5
            $this->checkTables($connection);
            $this->checkEncrypted($connection);
            $this->checkPayslipFiles($connection, $info['payslips']);
        } catch (Throwable $e) {
            $this->record('fail', 'Restore test', $e->getMessage());
        } finally {
            $this->cleanUp($driver, $scratch, $folder, $found);
        }

        // 6. Off-server copy
        if (trim((string) config('payroll_reminders.backup.offsite_disk')) === '') {
            $this->record('warn', 'Off-server copy', 'not set up. Set BACKUP_OFFSITE_DISK in .env (see docs/RESTORE.md).');
        } else {
            $this->record('ok', 'Off-server copy', 'disk "' . config('payroll_reminders.backup.offsite_disk') . '" is set. Run this test with --offsite to prove that copy too.');
        }

        return $this->report();
    }

    private function loadScratch(string $driver, string $databaseFile, string $scratch): string
    {
        if ($driver === 'sqlite') {
            return DatabaseLoader::openScratch($databaseFile);
        }

        DatabaseLoader::createScratchMysql($scratch);
        DatabaseLoader::importMysql($databaseFile, $scratch);

        return DatabaseLoader::openScratch($scratch);
    }

    private function checkTables(string $connection): void
    {
        $restored = $this->tableNames(Schema::connection($connection)->getTables());
        $live     = $this->tableNames(Schema::getTables());

        if ($restored === []) {
            throw new RuntimeException('The restored database has no tables.');
        }

        $missing = array_values(array_diff($live, $restored));

        if ($missing !== []) {
            $this->record('warn', 'Tables', count($restored) . ' restored; missing from the backup: ' . implode(', ', $missing) . ' (the backup is older than a migration, run "php artisan migrate" after a restore)');
        } else {
            $this->record('ok', 'Tables', count($restored) . ' tables restored, all tables of the live system are there');
        }

        foreach (self::KEY_TABLES as $table) {
            if (! in_array($table, $restored, true) || ! in_array($table, $live, true)) {
                continue;
            }

            $this->record('info', "Rows in {$table}", sprintf('backup %d, live now %d', DB::connection($connection)->table($table)->count(), DB::table($table)->count()));
        }
    }

    private function checkEncrypted(string $connection): void
    {
        $checked = 0;
        $failed  = 0;
        $schema  = Schema::connection($connection);

        foreach (self::ENCRYPTED as $table => $columns) {
            foreach ($columns as $column) {
                if (! $schema->hasColumn($table, $column)) {
                    continue;
                }

                $values = DB::connection($connection)->table($table)
                    ->whereNotNull($column)->where($column, '!=', '')
                    ->limit(50)->pluck($column);

                foreach ($values as $value) {
                    $checked++;

                    try {
                        Crypt::decryptString((string) $value);
                    } catch (DecryptException) {
                        $failed++;
                    }
                }
            }
        }

        if ($failed > 0) {
            $this->record('fail', 'Encrypted numbers', "{$failed} of {$checked} could NOT be read with the current APP_KEY. The restored system needs the APP_KEY of the day of the backup.");
        } elseif ($checked === 0) {
            $this->record('info', 'Encrypted numbers', 'none saved yet, nothing to check');
        } else {
            $this->record('ok', 'Encrypted numbers', "{$checked} sampled, all can be read with the current APP_KEY");
        }
    }

    /** @param array<int, string> $inBackup */
    private function checkPayslipFiles(string $connection, array $inBackup): void
    {
        if (! Schema::connection($connection)->hasTable('payslips')) {
            return;
        }

        $paths   = DB::connection($connection)->table('payslips')->whereNotNull('file_path')->pluck('file_path')->all();
        $missing = array_values(array_diff($paths, $inBackup));

        if ($missing !== []) {
            $this->record('fail', 'Payslip files', count($missing) . ' of ' . count($paths) . ' payslips have no file in the backup (first: ' . $missing[0] . ')');

            return;
        }

        $this->record('ok', 'Payslip files', count($paths) . ' payslips, every file is in the backup');
    }

    /**
     * @param  array<int, array<string, mixed>>  $tables
     * @return array<int, string>
     */
    private function tableNames(array $tables): array
    {
        $names = array_map(fn ($t) => (string) $t['name'], $tables);
        sort($names);

        return $names;
    }

    /** @param array{path: string, temporary: bool}|null $found */
    private function cleanUp(string $driver, string $scratch, ?string $folder, ?array $found): void
    {
        try {
            DatabaseLoader::closeScratch();

            if ($driver !== 'sqlite') {
                DatabaseLoader::dropScratchMysql($scratch);
            }
        } catch (Throwable $e) {
            $this->warn('The scratch database "' . $scratch . '" could not be dropped: ' . $e->getMessage());
        }

        if ($folder !== null) {
            BackupArchive::deleteFolder($folder);
        }

        if ($found !== null && $found['temporary']) {
            @unlink($found['path']);
        }
    }

    private function record(string $status, string $label, string $detail): void
    {
        $this->results[] = [$status, $label, $detail];
    }

    private function report(): int
    {
        $labels = ['ok' => 'PASS', 'fail' => 'FAIL', 'warn' => 'WARN', 'info' => 'INFO'];

        $this->newLine();
        $this->table(['Result', 'Check', 'Detail'], array_map(fn ($r) => [$labels[$r[0]], $r[1], $r[2]], $this->results));

        $failed = count(array_filter($this->results, fn ($r) => $r[0] === 'fail'));

        if ($failed > 0) {
            $this->error("Restore test FAILED ({$failed} check(s)). Do not go live until this passes.");

            return self::FAILURE;
        }

        $this->info('Restore test passed. Nothing live was changed.');

        return self::SUCCESS;
    }
}