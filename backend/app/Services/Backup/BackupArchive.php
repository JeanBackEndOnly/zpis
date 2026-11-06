<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\Storage;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Payroll step X4: reads a backup file made by "php artisan zpis:backup".
 *
 * A backup is "zpis-20261106-013000.tar.gz" holding the database ("database.sql", or "database.sqlite" for SQLite)
 * and the payslip files ("payslips/..."). Used by the backup check, the restore test and the real restore.
 */
class BackupArchive
{
    public const DATABASE_FILES = ['database.sql', 'database.sqlite'];

    /**
     * Unpacks a backup into an empty folder (created when missing).
     *
     * @return string the folder
     */
    public static function extract(string $archivePath, string $folder): string
    {
        if (! is_file($archivePath)) {
            throw new RuntimeException("The backup file was not found: {$archivePath}");
        }

        if (! is_dir($folder) && ! mkdir($folder, 0700, true) && ! is_dir($folder)) {
            throw new RuntimeException("The folder could not be created: {$folder}");
        }

        // PharData needs the ".tar.gz" name to be read as a compressed tar
        $archive = new PharData($archivePath);
        $archive->extractTo($folder, null, true);
        unset($archive);

        return $folder;
    }

    /**
     * What is inside an unpacked backup.
     *
     * @return array{database: string, database_file: string, database_bytes: int, payslips: array<int, string>}
     */
    public static function inspect(string $folder): array
    {
        $database = null;

        foreach (self::DATABASE_FILES as $name) {
            if (is_file($folder . DIRECTORY_SEPARATOR . $name)) {
                $database = $name;
                break;
            }
        }

        if ($database === null) {
            throw new RuntimeException('The backup has no database file.');
        }

        $bytes = (int) filesize($folder . DIRECTORY_SEPARATOR . $database);

        if ($bytes === 0) {
            throw new RuntimeException('The database file in the backup is empty.');
        }

        return [
            'database'       => $database === 'database.sqlite' ? 'sqlite' : 'mysql',
            'database_file'  => $folder . DIRECTORY_SEPARATOR . $database,
            'database_bytes' => $bytes,
            'payslips'       => self::payslipFiles($folder),
        ];
    }

    /**
     * Payslip files in an unpacked backup, as paths relative to the private disk ("payslips/2026/...").
     *
     * @return array<int, string>
     */
    public static function payslipFiles(string $folder): array
    {
        $root = $folder . DIRECTORY_SEPARATOR . 'payslips';

        if (! is_dir($root)) {
            return [];
        }

        $files    = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = 'payslips/' . str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }

        sort($files);

        return $files;
    }

    /**
     * Checks a finished backup file: it opens, has a database file that is not empty, and (when the number is given)
     * holds as many payslip files as were added. Throws when something is wrong.
     *
     * @return array{database: string, database_bytes: int, payslips: int}
     */
    public static function verify(string $archivePath, ?int $expectedPayslips = null): array
    {
        $folder = rtrim(dirname($archivePath), '/\\') . DIRECTORY_SEPARATOR . '.verify-' . bin2hex(random_bytes(4));

        try {
            self::extract($archivePath, $folder);
            $info = self::inspect($folder);
        } finally {
            self::deleteFolder($folder);
        }

        if ($expectedPayslips !== null && count($info['payslips']) !== $expectedPayslips) {
            throw new RuntimeException(sprintf(
                'The backup holds %d payslip file(s) but %d were added.',
                count($info['payslips']),
                $expectedPayslips
            ));
        }

        return [
            'database'       => $info['database'],
            'database_bytes' => $info['database_bytes'],
            'payslips'       => count($info['payslips']),
        ];
    }

    /** Newest backup in a folder, or null. */
    public static function newest(string $dir): ?string
    {
        $newest = null;
        $time   = -1;

        foreach (glob(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'zpis-*.tar.gz') ?: [] as $path) {
            if (preg_match('/^zpis-\d{8}-\d{6}\.tar\.gz$/', basename($path)) === 1 && filemtime($path) > $time) {
                $newest = $path;
                $time   = (int) filemtime($path);
            }
        }

        return $newest;
    }

    /**
     * Finds the backup file a command was asked for.
     *  - no name: the newest backup (on the server, or on the off-server disk with $offsite)
     *  - a bare name "zpis-20261106-013000.tar.gz": looked up in the backup folder (or the off-server disk)
     *  - a full path to an existing file
     * A file taken from the off-server disk is downloaded into the backup folder first.
     *
     * @return array{path: string, temporary: bool} temporary = delete the file when done
     */
    public static function locate(?string $file, bool $offsite): array
    {
        $dir = rtrim((string) config('payroll_reminders.backup.path'), '/\\');

        if (! $offsite) {
            if ($file === null || $file === '') {
                $path = self::newest($dir);
            } elseif (is_file($file)) {
                $path = $file;
            } else {
                $path = $dir . DIRECTORY_SEPARATOR . basename($file);
            }

            if ($path === null || ! is_file($path)) {
                throw new RuntimeException('No backup file was found. Run "php artisan zpis:backup" first, or give the file name.');
            }

            return ['path' => $path, 'temporary' => false];
        }

        $diskName = trim((string) config('payroll_reminders.backup.offsite_disk'));

        if ($diskName === '') {
            throw new RuntimeException('There is no off-server disk. Set BACKUP_OFFSITE_DISK in .env.');
        }

        $disk   = Storage::disk($diskName);
        $folder = (string) config('payroll_reminders.backup.offsite_path', 'zpis-backups');
        $name   = null;

        if ($file !== null && $file !== '') {
            $name = basename($file);
        } else {
            $newest = -1;

            foreach ($disk->files($folder) as $candidate) {
                if (preg_match('/^zpis-\d{8}-\d{6}\.tar\.gz$/', basename($candidate)) === 1 && $disk->lastModified($candidate) > $newest) {
                    $name   = basename($candidate);
                    $newest = (int) $disk->lastModified($candidate);
                }
            }
        }

        $remote = ($folder !== '' ? $folder . '/' : '') . (string) $name;

        if ($name === null || ! $disk->exists($remote)) {
            throw new RuntimeException("No backup file was found on the \"{$diskName}\" disk.");
        }

        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException("The backup folder could not be created: {$dir}");
        }

        $local  = $dir . DIRECTORY_SEPARATOR . '.offsite-' . $name;
        $source = $disk->readStream($remote);
        $target = fopen($local, 'wb');

        if (! is_resource($source) || $target === false || stream_copy_to_stream($source, $target) === false) {
            throw new RuntimeException('The backup file could not be downloaded from the off-server disk.');
        }

        fclose($source);
        fclose($target);

        // PharData needs the ".tar.gz" ending, which the temporary name keeps
        return ['path' => $local, 'temporary' => true];
    }

    public static function deleteFolder(string $folder): void
    {
        if (! is_dir($folder)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($folder);
    }
}