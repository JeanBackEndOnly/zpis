<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupArchive;
use App\Services\Backup\DatabaseLoader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Payroll step X4: the real restore. It REPLACES the live database with the one in a backup and puts the payslip
 * files back. Written steps: docs/RESTORE.md. Practise with "php artisan zpis:restore-test" first.
 *
 * php artisan zpis:restore                       the newest backup on this server
 * php artisan zpis:restore zpis-20261106-013000.tar.gz
 * php artisan zpis:restore --offsite             the newest copy on the off-server disk (this server is lost)
 *
 * What it does, in order:
 *   1. checks the backup file (opens, database present),
 *   2. asks you to type RESTORE (skip with --force),
 *   3. makes a safety backup of the CURRENT state first (skip with --no-safety-backup),
 *   4. puts the site in maintenance mode,
 *   5. loads the database and copies the payslip files,
 *   6. takes the site out of maintenance mode.
 * The same APP_KEY as on the day of the backup must be in .env, or the encrypted numbers cannot be read.
 */
class RestoreSystem extends Command
{
    protected $signature = 'zpis:restore
                            {file? : Backup file name or full path (default: the newest backup)}
                            {--offsite : Take the backup from the off-server disk}
                            {--force : Do not ask for confirmation}
                            {--no-safety-backup : Do not back up the current state first}';

    protected $description = 'Restore the database and the payslip files from a backup (replaces the live data)';

    public function handle(): int
    {
        $found  = null;
        $folder = null;
        $down   = false;

        try {
            $found = BackupArchive::locate($this->argument('file'), (bool) $this->option('offsite'));

            $folder = rtrim(dirname($found['path']), '/\\') . DIRECTORY_SEPARATOR . '.restore-' . bin2hex(random_bytes(4));
            BackupArchive::extract($found['path'], $folder);
            $info = BackupArchive::inspect($folder);

            $driver = DatabaseLoader::driver();

            if ($info['database'] !== ($driver === 'sqlite' ? 'sqlite' : 'mysql')) {
                throw new RuntimeException("The backup holds a {$info['database']} database but this system uses {$driver}.");
            }

            $this->line(sprintf(
                'Backup %s: database %s KB, %d payslip file(s), made %s.',
                basename($found['path']),
                max(1, (int) round($info['database_bytes'] / 1024)),
                count($info['payslips']),
                $this->madeAt($found['path'])
            ));

            if (! $this->confirmed()) {
                $this->warn('Nothing was changed.');

                return self::SUCCESS;
            }

            if (! $this->option('no-safety-backup')) {
                $this->line('Making a safety backup of the current state first...');

                if ($this->call('zpis:backup', ['--no-prune' => true]) !== self::SUCCESS) {
                    throw new RuntimeException('The safety backup failed, so nothing was restored. Fix that first, or use --no-safety-backup if the current data is already lost.');
                }
            }

            $this->callSilently('down');
            $down = true;

            $this->restoreDatabase($driver, $info['database_file']);
            $this->line('Database restored.');

            $copied = $this->restorePayslips($folder, $info['payslips']);
            $this->line("Payslip files restored: {$copied}.");

            $this->callSilently('optimize:clear');

            Log::warning('System restored from backup ' . basename($found['path']));
            $this->info('Restore done. Next: run "php artisan migrate" if the backup is older than the code, then check a payslip and a payroll period.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            Log::error('Restore failed: ' . $e->getMessage(), ['exception' => $e]);
            $this->error('Restore failed: ' . $e->getMessage());

            return self::FAILURE;
        } finally {
            if ($down) {
                $this->callSilently('up');
            }

            if ($folder !== null) {
                BackupArchive::deleteFolder($folder);
            }

            if ($found !== null && $found['temporary']) {
                @unlink($found['path']);
            }
        }
    }

    private function confirmed(): bool
    {
        if ($this->option('force')) {
            return true;
        }

        $this->warn('This REPLACES the current database and payslip files with the backup. Everything entered after the backup is lost.');

        return $this->ask('Type RESTORE to continue') === 'RESTORE';
    }

    private function restoreDatabase(string $driver, string $databaseFile): void
    {
        if ($driver === 'sqlite') {
            $target = (string) (DatabaseLoader::liveConfig()['database'] ?? '');

            if ($target === '' || $target === ':memory:') {
                throw new RuntimeException('The SQLite database file is not set.');
            }

            // Let go of the file first (Windows will not replace a file that is open)
            DB::disconnect();

            if (! copy($databaseFile, $target)) {
                throw new RuntimeException('The SQLite database file could not be replaced.');
            }

            return;
        }

        DatabaseLoader::importMysql($databaseFile, (string) (DatabaseLoader::liveConfig()['database'] ?? ''));
    }

    /**
     * Copies the payslip files back to the private disk. Files that are there already are overwritten; files that
     * are not in the backup are left alone.
     *
     * @param  array<int, string>  $files
     */
    private function restorePayslips(string $folder, array $files): int
    {
        $disk  = Storage::disk('local');
        $count = 0;

        foreach ($files as $relative) {
            $stream = fopen($folder . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative), 'rb');

            if ($stream === false) {
                throw new RuntimeException("The payslip file could not be read from the backup: {$relative}");
            }

            try {
                if ($disk->writeStream($relative, $stream) === false) {
                    throw new RuntimeException("The payslip file could not be restored: {$relative}");
                }
            } finally {
                fclose($stream);
            }

            $count++;
        }

        return $count;
    }

    private function madeAt(string $path): string
    {
        if (preg_match('/zpis-(\d{4})(\d{2})(\d{2})-(\d{2})(\d{2})(\d{2})\.tar\.gz$/', basename($path), $m) === 1) {
            return "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}";
        }

        return date('Y-m-d H:i', (int) filemtime($path));
    }
}