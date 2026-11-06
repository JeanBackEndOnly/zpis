<?php

/*
|--------------------------------------------------------------------------
| Payroll scheduled jobs (step X2)
|--------------------------------------------------------------------------
| The settings of the jobs that run on the scheduler (php artisan schedule:run every minute):
|   payroll:mark-absences   daily absence marker
|   payroll:send-reminders  cut-off reminder and payroll table reminder
|   zpis:backup             scheduled backup (+ off-server copy, step X4)
|   zpis:restore-test       restore test into a scratch database (step X4)
|   zpis:restore            real restore (step X4)
*/

return [

    /*
    | Cut-off reminder: Payroll and the Heads are reminded this many days before the last day of an open
    | payroll period, and once more on that day.
    */
    'cutoff_days_before' => (int) env('PAYROLL_CUTOFF_REMINDER_DAYS', 2),

    /*
    | Table reminder: while a contribution, tax or pay-rate table has nothing effective for the coming period,
    | Admin and Payroll are reminded again after this many days.
    */
    'table_resend_days' => (int) env('PAYROLL_TABLE_REMINDER_DAYS', 7),

    'backup' => [
        // Turn the daily backup off (for example while a server-level backup is used instead)
        'enabled'   => (bool) env('BACKUP_ENABLED', true),

        // Time of the daily backup (server time, HH:MM)
        'time'      => env('BACKUP_TIME', '01:30'),

        // Backups older than this many days are deleted (the newest backup is always kept)
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),

        // Where the backups are kept. Not inside "public": a backup must never be reachable from the web.
        'path'      => env('BACKUP_PATH', storage_path('app/backups')),

        // The mysqldump program (full path if it is not on the server's PATH)
        'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),

        // Step X4: the mysql program used to load a backup back in (restore and restore test).
        // XAMPP on Windows: C:\xampp\mysql\bin\mysql.exe
        'mysql'     => env('BACKUP_MYSQL', 'mysql'),

        /*
        | Step X4: the off-server copy. After every backup the file is also copied to this disk, so one broken or
        | stolen server does not take the backups with it. Name any disk of config/filesystems.php:
        |   backup_offsite  a folder on another drive, a USB disk or a network share (set BACKUP_OFFSITE_ROOT)
        |   s3              a cloud bucket (AWS_* settings)
        | Empty = no off-server copy (the system then warns in the restore test).
        */
        'offsite_disk'      => env('BACKUP_OFFSITE_DISK'),

        // Folder inside that disk
        'offsite_path'      => trim((string) env('BACKUP_OFFSITE_PATH', 'zpis-backups'), '/\\'),

        // Off-server copies older than this many days are deleted (the newest copy is always kept)
        'offsite_keep_days' => (int) env('BACKUP_OFFSITE_KEEP_DAYS', 30),

        // The restore test takes a copy of the database under this name and drops it again
        'restore_test_database' => env('BACKUP_RESTORE_TEST_DATABASE', 'zpis_restore_test'),
    ],
];