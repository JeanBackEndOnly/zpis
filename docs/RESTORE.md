# ZPIS backup and restore (payroll step X4)

## What is backed up

One file per day, for example `zpis-20261106-013000.tar.gz`, made by `php artisan zpis:backup` at 01:30 (BACKUP_TIME):

| Inside the file | What it is |
|---|---|
| `database.sql` (`database.sqlite` for SQLite) | The whole database: accounts, attendance, payroll, payslip figures, audit log |
| `payslips/...` | Every payslip PDF from the private disk |

After it is written, the file is opened again and checked. It is also copied to the off-server disk (see below).
If the check or the copy fails, every Admin gets an alert in the bell.

**Not inside the backup, on purpose:**

* `.env` and above all **APP_KEY**. The bank account numbers and the SSS, PhilHealth, Pag-IBIG and TIN numbers are
  encrypted with APP_KEY. Without the same key they can never be read again. Keep a copy of `.env` (or at least
  APP_KEY, DB_PASSWORD, FINGERPRINT_MATCHER_TOKEN and ATTENDANCE_KIOSK_KEY) in a safe place that is **not** next to the
  backups, for example printed in the office safe, or in a password manager of the Admin.
* The program code (it is in the repository) and the `fp-matcher` folder.

## Keep (retention)

* On the server: `BACKUP_KEEP_DAYS` days (default 14). The newest backup is never deleted.
* Off the server: `BACKUP_OFFSITE_KEEP_DAYS` days (default 30). The newest copy is never deleted.

## Daily backup needs the scheduler

The backup runs on the Laravel scheduler, so the computer must run this every minute:

```
php artisan schedule:run
```

On Windows (XAMPP): Task Scheduler, a task that repeats every 1 minute, program `C:\xampp\php\php.exe`,
arguments `artisan schedule:run`, start in `C:\xampp\htdocs\zpis-\backend`.
On Linux: `* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1`

Check it with `php artisan schedule:list` (it must show `zpis:backup`), and try it once by hand: `php artisan zpis:backup`.

## Set up the off-server copy (do this once)

A backup that sits on the same computer as the database is lost together with it (fire, theft, a dead disk,
ransomware). Pick one:

1. **Another drive, USB disk or network share** (simplest). In `.env`:
   ```
   BACKUP_OFFSITE_DISK=backup_offsite
   BACKUP_OFFSITE_ROOT=D:\ZPIS-Backups
   ```
   Use a drive that is in a different place, or at least a different physical disk. A USB disk taken home or to
   another office each week is a real off-site copy.
2. **Cloud bucket (S3 compatible).** Fill the `AWS_*` settings and set `BACKUP_OFFSITE_DISK=s3`.
   Needs `composer require league/flysystem-aws-s3-v3 "^3.0"`.

Then run `php artisan zpis:backup`. It must print `Off-server copy done`.

## The restore test (before go-live, and after every change of server)

```
php artisan zpis:restore-test
php artisan zpis:restore-test --offsite
```

It loads the newest backup into a **scratch database** (`zpis_restore_test`, dropped again afterwards) and checks:

1. the backup file opens and has a database file,
2. the database loads without an error,
3. every table of the live system is in the backup,
4. the encrypted numbers can be read with the current APP_KEY,
5. every payslip in the restored database has its PDF in the backup,
6. an off-server copy is set up.

Nothing live is changed. All lines must say PASS (WARN needs a look, FAIL means do not go live). The MySQL user
needs the right to create a database. `--offsite` does the same with the copy on the off-server disk, which proves
that copy works too.

**Go-live rule:** the restore test passes with `--offsite`, once, in front of the Admin, and the date is written down.

## Restore steps

### A. The data is damaged or lost, the server is fine

1. Tell everybody to stop working. (The restore puts the site in maintenance mode by itself.)
2. Find the backup you want: `dir storage\app\backups` (default folder). Normally the newest.
3. Run the test first if you have a minute: `php artisan zpis:restore-test zpis-20261106-013000.tar.gz`
4. Restore:
   ```
   php artisan zpis:restore zpis-20261106-013000.tar.gz
   ```
   Type `RESTORE` when asked. It first makes a safety backup of the current state (so even a wrong restore can be
   undone), then replaces the database and puts the payslip files back.
5. If the backup is older than the latest code: `php artisan migrate`
6. Check: log in as Admin, open Payroll Approvals, open one released payslip as Payroll.
7. Everything entered after the backup time is gone. Attendance from the kiosk after that time must be
   re-entered by HR from the paper or biometric record; payroll periods in progress need to be checked.

### B. The server is lost (new computer)

1. Install the system as in `ZPIS_Installation_Requirements.pdf` (PHP, MySQL, `composer install`).
2. Put the saved `.env` in `backend/` (**same APP_KEY**). Set the database name and password, and the off-server
   settings, so the new server can read the off-server disk.
3. Create the empty database: `CREATE DATABASE zpis_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
4. Restore from the off-server copy:
   ```
   php artisan zpis:restore --offsite --no-safety-backup
   ```
   (Or copy a `zpis-....tar.gz` into `storage/app/backups` and name it: `php artisan zpis:restore zpis-....tar.gz --no-safety-backup`.)
5. `php artisan migrate`, then `php artisan storage:link` if you use it, then repeat check 6 of section A.
6. Start the scheduler again (see above) and run `php artisan zpis:backup` once to prove the new server works.

### C. Only one payslip file is lost

The figures are in the database, so the PDF can be made again: Payroll, All Payslips, reprint. No restore needed.

## Monthly habit

* Run `php artisan zpis:restore-test --offsite` once a month and write the date down.
* Look at the bell: a "Backup failed" or "Off-server backup copy failed" alert means fix it today.
* Check that the off-server drive still has free space.