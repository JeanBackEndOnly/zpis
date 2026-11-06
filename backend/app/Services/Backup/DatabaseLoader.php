<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Payroll step X4: loads a database file from a backup, into the live database (restore) or into a scratch
 * copy (restore test). MySQL and MariaDB use the "mysql" program; SQLite is a plain file copy.
 */
class DatabaseLoader
{
    /** Name of the temporary connection used to look inside a restored copy */
    public const SCRATCH_CONNECTION = 'zpis_restore_test';

    public static function driver(): string
    {
        $name = (string) config('database.default');

        return (string) config("database.connections.{$name}.driver");
    }

    /** @return array<string, mixed> */
    public static function liveConfig(): array
    {
        $name = (string) config('database.default');

        return (array) config("database.connections.{$name}");
    }

    /** A database name that is safe to put in a SQL statement. */
    public static function assertSafeName(string $name): void
    {
        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $name) !== 1) {
            throw new RuntimeException('The restore test database name may only have letters, numbers and underscores.');
        }
    }

    /** Imports a .sql file into one MySQL database. */
    public static function importMysql(string $sqlFile, string $database): void
    {
        $config = self::liveConfig();
        $input  = fopen($sqlFile, 'rb');

        if ($input === false) {
            throw new RuntimeException('The database file could not be opened.');
        }

        // The password goes in the environment of the process, never on the command line
        $process = new Process([
            (string) config('payroll_reminders.backup.mysql', 'mysql'),
            '--host=' . ($config['host'] ?? '127.0.0.1'),
            '--port=' . ($config['port'] ?? '3306'),
            '--user=' . ($config['username'] ?? ''),
            '--default-character-set=utf8mb4',
            $database,
        ], null, ['MYSQL_PWD' => (string) ($config['password'] ?? '')], $input, 1800);

        try {
            $process->run();
        } finally {
            fclose($input);
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException('The database could not be loaded: ' . trim($process->getErrorOutput()));
        }
    }

    /** Makes an empty scratch database (an old one with the same name is dropped first). Never the live database. */
    public static function createScratchMysql(string $name): void
    {
        self::assertSafeName($name);

        if ($name === (string) (self::liveConfig()['database'] ?? '')) {
            throw new RuntimeException('The restore test database must not be the live database. Change BACKUP_RESTORE_TEST_DATABASE.');
        }

        DB::statement("DROP DATABASE IF EXISTS `{$name}`");
        DB::statement("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    public static function dropScratchMysql(string $name): void
    {
        self::assertSafeName($name);

        if ($name === (string) (self::liveConfig()['database'] ?? '')) {
            return;
        }

        DB::statement("DROP DATABASE IF EXISTS `{$name}`");
    }

    /**
     * Opens a connection to a restored copy ($database = scratch database name, or the .sqlite file path).
     *
     * @return string the connection name
     */
    public static function openScratch(string $database): string
    {
        config([
            'database.connections.' . self::SCRATCH_CONNECTION => array_merge(self::liveConfig(), ['database' => $database]),
        ]);

        DB::purge(self::SCRATCH_CONNECTION);

        return self::SCRATCH_CONNECTION;
    }

    public static function closeScratch(): void
    {
        DB::purge(self::SCRATCH_CONNECTION);
    }
}