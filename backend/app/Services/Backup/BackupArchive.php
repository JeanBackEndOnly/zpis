<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\Storage;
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
     * Unpacks a backup into a folder (created when missing).
     *
     * The file is read straight from the disk with a small gzip + tar reader. PHP's Phar classes are NOT used
     * here: Phar keeps archives in a cache for the whole PHP process, so reading a file that was just written
     * by Phar in the same process (the backup check, the tests) can return stale or empty content, and on
     * Windows it keeps the file locked. A damaged or cut-short file is reported as an error.
     *
     * @return string the folder
     */
    public static function extract(string $archivePath, string $folder): string
    {
        clearstatcache();

        if (! is_file($archivePath)) {
            throw new RuntimeException("The backup file was not found: {$archivePath}");
        }

        if (! is_dir($folder) && ! mkdir($folder, 0700, true) && ! is_dir($folder)) {
            throw new RuntimeException("The folder could not be created: {$folder}");
        }

        $gz = gzopen($archivePath, 'rb');

        if ($gz === false) {
            throw new RuntimeException('The backup file could not be opened.');
        }

        try {
            $longName = null;

            while (true) {
                $header = self::readBytes($gz, 512);

                // End of the archive: nothing left, or an empty block
                if (strlen($header) < 512 || trim($header, "\0") === '') {
                    break;
                }

                $type = $header[156];
                $size = (int) octdec(trim(substr($header, 124, 12), " \0"));

                if ($type === 'L') {
                    // GNU long file name: the data is the name of the next entry
                    $longName = rtrim(self::readBytes($gz, self::padded($size)), "\0");

                    continue;
                }

                $name = rtrim(substr($header, 0, 100), "\0");
                $prefix = rtrim(substr($header, 345, 155), "\0");

                if ($longName !== null) {
                    $name     = $longName;
                    $longName = null;
                } elseif ($prefix !== '' && substr($header, 257, 5) === 'ustar') {
                    $name = $prefix . '/' . $name;
                }

                if ($type === '0' || $type === "\0") {
                    self::extractFile($gz, self::safePath($folder, $name), $size);
                } elseif ($type === '5') {
                    $dir = self::safePath($folder, $name);

                    if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
                        throw new RuntimeException("The folder could not be created: {$dir}");
                    }
                } else {
                    // Anything else (extended headers, links): skip its data
                    self::skip($gz, self::padded($size));
                }
            }
        } finally {
            gzclose($gz);
        }

        clearstatcache();

        return $folder;
    }

    /** @param resource $gz */
    private static function extractFile($gz, string $target, int $size): void
    {
        if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0700, true) && ! is_dir(dirname($target))) {
            throw new RuntimeException('The folder could not be created: ' . dirname($target));
        }

        $out = fopen($target, 'wb');

        if ($out === false) {
            throw new RuntimeException("The file could not be written: {$target}");
        }

        try {
            $left = $size;

            while ($left > 0) {
                $chunk = gzread($gz, min(65536, $left));

                if ($chunk === false || $chunk === '') {
                    throw new RuntimeException('The backup file is damaged: it ends too early.');
                }

                fwrite($out, $chunk);
                $left -= strlen($chunk);
            }
        } finally {
            fclose($out);
        }

        self::skip($gz, self::padded($size) - $size);
    }

    /** Size rounded up to whole 512-byte tar blocks. */
    private static function padded(int $size): int
    {
        return (int) (ceil($size / 512) * 512);
    }

    /**
     * Reads up to $length bytes (fewer only at the end of the file).
     *
     * @param  resource  $gz
     */
    private static function readBytes($gz, int $length): string
    {
        $data = '';

        while (strlen($data) < $length) {
            $chunk = gzread($gz, $length - strlen($data));

            if ($chunk === false || $chunk === '') {
                break;
            }

            $data .= $chunk;
        }

        return $data;
    }

    /** @param resource $gz */
    private static function skip($gz, int $length): void
    {
        while ($length > 0) {
            $chunk = gzread($gz, min(65536, $length));

            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('The backup file is damaged: it ends too early.');
            }

            $length -= strlen($chunk);
        }
    }

    /** Joins a name from the archive to the folder, refusing anything that would leave the folder. */
    private static function safePath(string $folder, string $name): string
    {
        $name = ltrim(str_replace('\\', '/', $name), './');
        $name = trim($name, '/');

        if ($name === '' || str_contains($name, '..') || str_contains($name, ':') || str_starts_with($name, '/')) {
            throw new RuntimeException('The backup has an unsafe file name.');
        }

        return rtrim($folder, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $name);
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

        // The temporary copy keeps the ".tar.gz" ending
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