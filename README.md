# ZPIS – Integrated System for Zamboanga Puericulture Center

ZPIS is a web-based HR, attendance and payroll system. Employees clock in with a **fingerprint** (HID U.are.U reader) or **face recognition**, and the system handles schedules, leave, overtime, 201 files, payroll computation and payslips.

## Contents

- [Features](#features)
- [Architecture](#architecture)
- [Repository layout](#repository-layout)
- [Requirements](#requirements)
- [Quick start (local)](#quick-start-local)
- [Fingerprint reader setup](#fingerprint-reader-setup)
- [Configuration reference](#configuration-reference)
- [Scheduled jobs and artisan commands](#scheduled-jobs-and-artisan-commands)
- [Backup and restore](#backup-and-restore)
- [Testing](#testing)
- [Troubleshooting](#troubleshooting)
- [Production notes](#production-notes)
- [Further documentation](#further-documentation)

## Features

- **Roles:** Admin, HR, Payroll, Head and Employee, each with its own portal and navigation.
- **Biometric attendance:** fingerprint (U.are.U + Python matcher) and face recognition (face-api, with liveness check), plus an attendance kiosk mode.
- **Attendance:** daily time records (DTR), edits with audit trail, inconsistency checks, attendance lock for approved payroll periods.
- **Schedules:** templates, batches, employee schedules and schedule change requests.
- **Leave and overtime:** requests, Head endorsement, HR/Admin approval, yearly leave credits.
- **Personnel:** employee profiles, 201 files, departments, units/sections, positions, announcements, audit log.
- **Payroll:** pay profiles, periods, adjustments, deductions and loans, computation engine, run workspace, approvals, reports, dashboard and activity log.
- **Payslips:** PDF payslips served through a permission check, released only after approval; employees are notified when a new payslip is available.
- **Security:** Sanctum token login, idle logout, encrypted government and bank numbers, HTTPS/HSTS, kiosk key and optional IP allow-list.
- **Operations:** daily verified backups with off-server copy and a restore test.

## Architecture

```
 Reader PC (Chrome/Edge)                       Server
┌──────────────────────────┐        ┌─────────────────────────────────────┐
│ U.are.U reader           │        │ Laravel 13 API  (backend/)          │
│ HID Authentication       │        │   ├─ MySQL / MariaDB  (zpis_db)     │
│ Device Client (:52181)   │        │   └─ calls ──► fp-matcher (Flask,   │
│ React app  (frontend/)  ─┼─ API ─►│               OpenCV, 127.0.0.1:5000)│
└──────────────────────────┘        └─────────────────────────────────────┘
```

The browser cannot read a USB reader on its own. It talks to the HID DigitalPersona agent on the PC that holds the reader, sends the scan to Laravel, and Laravel asks the matcher who the finger belongs to.

## Repository layout

| Folder | Runs on | What it is |
|---|---|---|
| `backend/` | Server | Laravel 13 API, Sanctum auth, MySQL, payroll engine, scheduled jobs |
| `frontend/` | Built once, served by the server | React 19 + Vite + TypeScript + Tailwind 4 |
| `fp-matcher/` | Same PC as Laravel | Python Flask + OpenCV fingerprint matching service (waitress) |
| `docs/` | – | `RESTORE.md` backup and restore guide |
| `ZPIS_Installation_Requirements.pdf` | – | Full install guide |
| `ZPIS_Payroll_Navs_Features_and_Build_Steps.pdf` | – | Payroll navigation, features and build order by role |

## Requirements

**Server**

| Software | Version |
|---|---|
| PHP | 8.3+ with `openssl`, `pdo_mysql`, `mbstring`, `fileinfo`, `curl`, `tokenizer`, `xml`, `ctype`, `zip` |
| Composer | 2.x |
| MySQL / MariaDB | MySQL 8+ / MariaDB 10.6+ (SQLite is not suitable for several users) |
| Node.js + npm | 22 LTS (20.19 minimum, required by Vite 8) |
| Python | 3.10 – 3.12, 64-bit (fingerprint matcher) |
| Web server | Apache or Nginx pointing at `backend/public` (`php artisan serve` is fine for local testing) |

**Reader PC** (kiosk or enrollment desk): Windows 10/11, Chrome or Edge, the HID Authentication Device Client (DigitalPersona Lite Client), and a U.are.U reader.

## Quick start (local)

Examples use Windows PowerShell. Run the steps in order.

### 1. Database

Create an empty MySQL database `zpis_db` and a user `zpis_user` with a password.

### 2. Backend (Laravel)

```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
```

Edit `.env`: set `DB_PASSWORD` and `APP_URL`. For your own computer use `APP_ENV=local`, `APP_DEBUG=true`, `SESSION_SECURE_COOKIE=false` and `FORCE_HTTPS=false`.

Generate the biometric secrets:

```powershell
php -r "echo bin2hex(random_bytes(24));"   # FINGERPRINT_MATCHER_TOKEN
php -r "echo bin2hex(random_bytes(32));"   # ATTENDANCE_KIOSK_KEY
```

```env
FINGERPRINT_MATCHER_URL=http://127.0.0.1:5000/identify
FINGERPRINT_MATCHER_TOKEN=<48-character token>
ATTENDANCE_KIOSK_KEY=<64-character key>
ATTENDANCE_KIOSK_ALLOWED_IPS=        # optional, e.g. 192.168.1.0/24
```

Then:

```powershell
php artisan migrate --force
php artisan config:clear
npm install --ignore-scripts
npm run build
php artisan serve
```

`composer run setup` does install, key, migrate and build in one go. Sample data is optional; the seeder refuses to run in production unless `SEED_ALLOW_PRODUCTION=true`.

### 3. Fingerprint matcher (leave this window open)

```powershell
cd fp-matcher
python -m venv venv
venv\Scripts\activate
pip install -r requirements.txt
set MATCHER_TOKEN=<same token as FINGERPRINT_MATCHER_TOKEN>
python app.py
```

Check <http://127.0.0.1:5000/health>; it should show `{"status":"ok"}`. On Mac/Linux use `python3` and `source venv/bin/activate`, and `export MATCHER_TOKEN=...`.

The matcher listens on `127.0.0.1` only, so it must run on the same computer as Laravel. Optional self-test: `python test_service.py`. See [`fp-matcher/README.md`](fp-matcher/README.md) for limits and tuning.

### 4. Frontend (React)

```powershell
cd frontend
npm install
npm run dev
```

`frontend/.env` must point at the backend:

```env
VITE_API_URL=http://127.0.0.1:8000/api
VITE_FACE_LIVENESS=on
```

For production, use your real API address, run `npm run build`, and serve the `dist/` folder from your web server.

### 5. Test

Open the frontend in Chrome or Edge on the reader PC, log in, then use **Enroll** or the attendance kiosk and scan a finger.

## Fingerprint reader setup

Do this on every PC that has the reader plugged in.

1. Run the **HID Authentication Device Client** installer as Administrator (Windows 10/11) and restart if asked.
2. Plug in the U.are.U reader **after** the install. In Device Manager it should show no yellow warning.
3. Confirm the agent is running (Windows Services or system tray).
4. Open <https://127.0.0.1:52181/get_connection> once in the browser and accept the local certificate.
5. Use Chrome or Edge and open ZPIS from there.
6. Close other DigitalPersona or HID tools. Only one program or page can use the reader at a time.

No SDK is needed for the web page. The two DigitalPersona scripts are already in `frontend/public/vendor`.

**Test the reader alone first:** with the frontend running, open `/fp-test.html` (for example <http://localhost:5173/fp-test.html>), press **Start** and place a finger. If a scan is logged, the reader, agent and browser all work.

## Configuration reference

### Backend (`backend/.env`)

| Key | Purpose |
|---|---|
| `APP_URL`, `APP_ENV`, `APP_DEBUG`, `APP_TIMEZONE` | Basics (timezone defaults to `Asia/Manila`) |
| `DB_*` | MySQL connection (`zpis_db` / `zpis_user`) |
| `SANCTUM_TOKEN_EXPIRATION_MINUTES` | Login token lifetime (default 480) |
| `SESSION_SECURE_COOKIE`, `FORCE_HTTPS`, `HSTS_MAX_AGE`, `TRUSTED_PROXIES` | HTTPS and cookie hardening |
| `FINGERPRINT_MATCHER_URL`, `FINGERPRINT_MATCHER_TOKEN` | Link to the matcher; token must equal `MATCHER_TOKEN` |
| `ATTENDANCE_KIOSK_KEY`, `ATTENDANCE_KIOSK_ALLOWED_IPS` | Kiosk authentication and optional IP allow-list |
| `FACE_MATCH_THRESHOLD` | Face recognition strictness (default 0.5) |
| `ATTENDANCE_LATE_GRACE_MINUTES`, `ATTENDANCE_TIMEOUT_AFTER_MINUTES`, `ATTENDANCE_LATE_CHECKOUT_HOURS`, `ATTENDANCE_MAX_SHIFT_HOURS` | Attendance rules |
| `PAYROLL_CUTOFF_REMINDER_DAYS`, `PAYROLL_TABLE_REMINDER_DAYS` | Payroll reminder timing |
| `BACKUP_ENABLED`, `BACKUP_TIME`, `BACKUP_KEEP_DAYS`, `BACKUP_OFFSITE_DISK`, `BACKUP_OFFSITE_KEEP_DAYS` | Backups |

### Frontend (`frontend/.env`)

| Key | Purpose |
|---|---|
| `VITE_API_URL` | Backend API base URL |
| `VITE_FACE_LIVENESS` | `on` / `off` – face liveness check |
| `VITE_FACE_MODELS_URL` | Self-hosted face model files (default: cdn.jsdelivr.net, needs internet on first use) |
| `VITE_IDLE_LOGOUT_MINUTES` | Auto-logout after inactivity |

### Fingerprint matcher (environment variables)

`MATCHER_TOKEN` (required), `MIN_INLIERS` (default 15), `MAX_REQUEST_MB`, `MAX_IMAGE_SIDE`, `MAX_IMAGE_PIXELS`, `MAX_IMAGE_KB`, `MAX_CANDIDATES`, `MAX_SAMPLES`, `THREADS`. Details in [`fp-matcher/README.md`](fp-matcher/README.md).

## Scheduled jobs and artisan commands

The scheduler must run every minute:

```bash
# Linux
* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
```

On Windows (XAMPP), create a Task Scheduler task that repeats every minute: program `C:\xampp\php\php.exe`, arguments `artisan schedule:run`, start in the `backend` folder. Verify with `php artisan schedule:list`.

| Command | What it does |
|---|---|
| `zpis:backup` | Daily database and payslip backup |
| `zpis:restore` | Restore from a backup |
| `zpis:restore-test` | Load newest backup into a scratch DB and verify it |
| `attendance:check-inconsistencies` | Flag attendance records that look wrong |
| `leave:grant-yearly-credits` | Grant yearly leave credits |
| `payroll:mark-absences` | Mark absences for payroll |
| `payroll:send-reminders` | Cut-off and payroll-table reminders |

## Backup and restore

A verified backup (`zpis-YYYYMMDD-HHMMSS.tar.gz`, containing the database and all payslip PDFs) is made daily at `BACKUP_TIME` (01:30) and copied to an off-server disk when configured.

> **Keep `.env` safe, separate from the backups.** Bank, SSS, PhilHealth, Pag-IBIG and TIN numbers are encrypted with `APP_KEY`. Without the same key they can never be read again. Also keep `DB_PASSWORD`, `FINGERPRINT_MATCHER_TOKEN` and `ATTENDANCE_KIOSK_KEY`.

```bash
php artisan zpis:backup
php artisan zpis:restore-test
php artisan zpis:restore-test --offsite
```

**Go-live rule:** the restore test must pass with `--offsite`, once, in front of the Admin, and the date written down. Full guide: [`docs/RESTORE.md`](docs/RESTORE.md).

## Testing

```bash
cd backend
php artisan test
```

Backend tests cover attendance, payroll, policies and security. For the frontend, `npm run lint` and `npm run build` (which type-checks) should pass.

## Troubleshooting

| Problem | Likely cause and fix |
|---|---|
| "No reader or agent found" | HID agent not running, or the certificate for port 52181 was not accepted. Start it, then open `https://127.0.0.1:52181/get_connection` once. |
| Reader detected but no scan | Another page or program holds the reader. Close other ZPIS tabs and DigitalPersona tools. |
| Matcher returns 503 | `MATCHER_TOKEN` is not set on the matcher. Set it and restart `python app.py`. |
| Matcher returns 401 / Laravel cannot reach it | Tokens differ, or the matcher is not running. Fix, then `php artisan config:clear`. |
| Valid finger not recognised | Tune `MIN_INLIERS` (lower if real matches are missed, higher if wrong people match). Re-enroll with clean, dry fingers. |
| Kiosk is refused | `ATTENDANCE_KIOSK_KEY` missing in `.env`, or the PC's IP is not in `ATTENDANCE_KIOSK_ALLOWED_IPS`. |
| Login or cookies fail on local http | Set `SESSION_SECURE_COOKIE=false` (local testing only). |
| Face scanner will not start | Needs camera permission, a secure page (localhost or https), and internet for the models unless self-hosted. |

## Production notes

- Set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `FORCE_HTTPS=true`.
- Point Apache/Nginx at `backend/public` and serve the built `frontend/dist`.
- Run the matcher as a service on the same machine as Laravel (never bind it to `0.0.0.0` unless the port is firewalled).
- Run `php artisan schedule:run` every minute and set up the off-server backup copy.
- Never use `ALLOW_NO_TOKEN=1` on the matcher outside a quick local test.

## Further documentation

- [`ZPIS_Installation_Requirements.pdf`](ZPIS_Installation_Requirements.pdf) – installation requirements and reader setup
- [`ZPIS_Payroll_Navs_Features_and_Build_Steps.pdf`](ZPIS_Payroll_Navs_Features_and_Build_Steps.pdf) – payroll navs and build steps by role
- [`docs/RESTORE.md`](docs/RESTORE.md) – backup and restore
- [`fp-matcher/README.md`](fp-matcher/README.md) – matcher limits and tuning
