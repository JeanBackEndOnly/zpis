<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\PayrollEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Phar;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Payroll step X2: the scheduled backup.
 *
 * One file per run, "zpis-20261106-013000.tar.gz", kept in the backup folder (config payroll_reminders.backup.path),
 * with the database ("database.sql", or "database.sqlite" for SQLite) and the payslip files ("payslips/...").
 * Backups older than the retention period are deleted; the newest backup is always kept.
 * When a backup fails, every Admin gets an alert in the bell.
 *
 * Step X4 builds on this: the off-server copy, the written restore steps and the restore test.
 */
class BackupSystem extends Command
{
    protected $signature = 'zpis:backup
                            {--keep= : Days to keep old backups (default: BACKUP_KEEP_DAYS)}
                            {--no-files : Back up the database only, without the payslip files}';

    protected $description = 'Back up the database and the payslip files into one compressed file and delete old backups';

    private const NAME_PATTERN = '/^zpis-\d{8}-\d{6}\.tar\.gz$/';

    /*
    |--------------------------------------------------------------------------
    | Pure helpers (tested without a database)
    |--------------------------------------------------------------------------
    */

    public static function isBackupName(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1;
    }

    /**
     * Which backups are too old. Only files that look like a backup are ever listed, and the newest one is always kept.
     *
     * @param  array<string, int>  $modified  file name => last modified (unix time)
     * @return array<int, string> file names to delete
     */
    public static function expired(array $modified, int $keepDays, int $now): array
    {
        $modified = array_filter($modified, fn ($time, $name) => self::isBackupName((string) $name), ARRAY_FILTER_USE_BOTH);

        if ($modified === []) {
            return [];
        }

        arsort($modified);
        $newest = array_key_first($modified);
        $limit  = $now - max(1, $keepDays) * 86400;

        $old = [];

        foreach ($modified as $name => $time) {
            if ($name !== $newest && $time < $limit) {
                $old[] = (string) $name;
            }
        }

        return $old;
    }

    /*
    |--------------------------------------------------------------------------
    | The backup
    |--------------------------------------------------------------------------
    */

    public function handle(): int
    {
        $dir   = rtrim((string) config('payroll_reminders.backup.path'), '/\\');
        $stamp = now()->format('Ymd-His');
        $work  = $dir . DIRECTORY_SEPARATOR . '.work-' . $stamp;
        $tar   = $dir . DIRECTORY_SEPARATOR . "zpis-{$stamp}.tar";
        $final = $tar . '.gz';

        try {
            if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
                throw new RuntimeException("The backup folder could not be created: {$dir}");
            }

            if (! mkdir($work, 0700, true) && ! is_dir($work)) {
                throw new RuntimeException('The backup work folder could not be created.');
            }

            $database = $this->dumpDatabase($work);

            $archive = new PharData($tar);
            $archive->addFile($database, basename($database));

            $files = $this->option('no-files') ? 0 : $this->addPayslips($archive);

            $archive->compress(Phar::GZ);
            unset($archive);

            if (! is_file($final)) {
                throw new RuntimeException('The backup file could not be written.');
            }

            @unlink($tar);
            $this->cleanWork($work);
            @chmod($final, 0600);

            $removed = $this->prune($dir);

            $this->info(sprintf('Backup done: %s (%s, %d payslip file(s)). Old backups deleted: %d.', basename($final), $this->size($final), $files, $removed));
            Log::info('Backup done: ' . basename($final));

            return self::SUCCESS;
        } catch (Throwable $e) {
            @unlink($tar);
            @unlink($final);
            $this->cleanWork($work);

            Log::error('Backup failed: ' . $e->getMessage(), ['exception' => $e]);
            $this->error('Backup failed: ' . $e->getMessage());
            $this->alertAdmins();

            return self::FAILURE;
        }
    }

    /** @return string path of the dump file inside $work */
    private function dumpDatabase(string $work): string
    {
        $name   = (string) config('database.default');
        $config = (array) config("database.connections.{$name}");
        $driver = (string) ($config['driver'] ?? '');

        if ($driver === 'sqlite') {
            $source = (string) ($config['database'] ?? '');

            if ($source === '' || $source === ':memory:' || ! is_file($source)) {
                throw new RuntimeException('The SQLite database file was not found.');
            }

            $target = $work . DIRECTORY_SEPARATOR . 'database.sqlite';

            if (! copy($source, $target)) {
                throw new RuntimeException('The SQLite database file could not be copied.');
            }

            return $target;
        }

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("Backups are not supported for the \"{$driver}\" database. Use mysql, mariadb or sqlite.");
        }

        $target = $work . DIRECTORY_SEPARATOR . 'database.sql';

        // The password goes in the environment of the process, never on the command line
        $process = new Process([
            (string) config('payroll_reminders.backup.mysqldump', 'mysqldump'),
            '--host=' . ($config['host'] ?? '127.0.0.1'),
            '--port=' . ($config['port'] ?? '3306'),
            '--user=' . ($config['username'] ?? ''),
            '--single-transaction',
            '--quick',
            '--routines',
            '--no-tablespaces',
            '--result-file=' . $target,
            (string) ($config['database'] ?? ''),
        ], null, ['MYSQL_PWD' => (string) ($config['password'] ?? '')], null, 1800);

        $process->run();

        if (! $process->isSuccessful() || ! is_file($target) || filesize($target) === 0) {
            throw new RuntimeException('The database dump failed: ' . trim($process->getErrorOutput()));
        }

        return $target;
    }

    /** Adds every payslip file under "payslips/". @return int files added */
    private function addPayslips(PharData $archive): int
    {
        // The payslips live on the private disk (see PayslipService)
        $root = Storage::disk('local')->path('payslips');

        if (! is_dir($root)) {
            return 0;
        }

        $count    = 0;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $archive->addFile($file->getPathname(), 'payslips/' . $relative);
            $count++;
        }

        return $count;
    }

    private function prune(string $dir): int
    {
        $keep     = $this->option('keep') !== null ? (int) $this->option('keep') : (int) config('payroll_reminders.backup.keep_days', 14);
        $modified = [];

        foreach (glob($dir . DIRECTORY_SEPARATOR . 'zpis-*.tar.gz') ?: [] as $path) {
            $modified[basename($path)] = (int) filemtime($path);
        }

        $removed = 0;

        foreach (self::expired($modified, $keep, time()) as $name) {
            if (@unlink($dir . DIRECTORY_SEPARATOR . $name)) {
                $removed++;
            }
        }

        return $removed;
    }

    private function cleanWork(string $work): void
    {
        if (! is_dir($work)) {
            return;
        }

        foreach (glob($work . DIRECTORY_SEPARATOR . '*') ?: [] as $path) {
            @unlink($path);
        }

        @rmdir($work);
    }

    private function size(string $path): string
    {
        $bytes = (int) filesize($path);

        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
    }

    /** A failed backup must not go unnoticed. */
    private function alertAdmins(): void
    {
        try {
            $admins = User::query()->active()->where('user_role', User::ROLE_ADMIN)->get();

            if ($admins->isEmpty()) {
                return;
            }

            Notification::send($admins, new PayrollEvent([
                'type'       => 'backup_failed',
                'title'      => 'Backup failed',
                'message'    => 'The scheduled backup on ' . now()->format('M j, Y g:i A') . ' did not finish. Check the server log and run "php artisan zpis:backup" again.',
                'severity'   => 'warning',
                'alert_date' => now()->toDateString(),
                'for_self'   => false,
            ]));
        } catch (Throwable $e) {
            Log::error('The backup alert could not be sent: ' . $e->getMessage());
        }
    }
}   