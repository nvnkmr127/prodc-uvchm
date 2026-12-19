# Module 15: System Settings, Backups, Health Monitoring, Logs & App Distribution

**Application:** UVCHM College ERP (Laravel 11, PHP 8.2+)  
**Source Scope:** Settings management, dynamic runtime config middleware, database/code/settings backups & Google Drive OAuth sync, system/cron/backup health checks, log pruning & rotation, Staff APK distribution, and public Google Play compliance pages.  
**Last Inspected From Code:** `routes/web.php`, `routes/api_v1_staff.php`, `routes/console.php`, `app/Http/Controllers/Admin/*`, `app/Http/Controllers/PublicPlayPagesController.php`, `app/Http/Controllers/StaffAppDownloadController.php`, `app/Http/Controllers/Api/V1/System/StaffSystemAdminController.php`, `app/Services/BackupService.php`, `app/Models/Setting.php`, `app/Helpers/*`, `app/Http/Middleware/*`, `app/Console/Commands/*`, `app/Providers/*`, `config/backup.php`, `config/health.php`, `config/horizon.php`, `config/pulse.php`, and `database/migrations/*`.

---

## 1. Module Overview

Module 15 provides the operational control plane for the UVCHM ERP:

1. **Dynamic Application Settings:** Centralized key-value configuration stored in the `settings` table with group organization (`general`, `college`, `academic`, `financial`, `email`, `attendance`, `sms`, `security`, `api`, `facebook_leads`, `backup`, `mobile_apps`), optional encryption (`Crypt::encrypt`/`Crypt::decrypt`), caching (1-hour TTL), JSON export/import, maintenance mode toggling, cache clearing, DB table optimization, and runtime config override via global HTTP middleware (`ApplyDynamicSettings`).
2. **Backup & Disaster Recovery:** Multi-layered backup system combining custom PHP/PDO SQL dumps (`BackupService::createDatabaseBackup`), `ZipArchive` code backups (`BackupService::createCodeBackup`), JSON settings backups, scheduled `mysqldump` with PHP fallback in `routes/console.php`, `spatie/laravel-backup` (`backup:run`), retention-based cleanup, and OAuth 2.0 Google Drive upload/listing/deletion.
3. **Health Monitoring & Diagnostics:** Multiple overlapping health checks covering database connectivity/latency, storage/disk usage, PHP memory usage, cache round-trip, failed queue jobs, backup freshness, cron heartbeat, and `spatie/laravel-health` checks (`UsedDiskSpaceCheck`, `DatabaseCheck`, `DebugModeCheck`, `CacheCheck`, `PingCheck`).
4. **Log Rotation, Pruning & Viewer:** Daily scheduled log rotation (> 50 MB) and rotated-file cleanup (> 30 days) in `routes/console.php`, manual `logs:prune` Artisan command (default 15 days), and installed `opcodesio/log-viewer` package (`^3.24`).
5. **Public Google Play Compliance & App Links:** Unauthenticated `/privacy`, `/delete-account` (with OTP-verified `AccountDeletionRequest` creation), and `/.well-known/assetlinks.json` for `com.uvchm.student` and `com.uvchm.staff`.
6. **Staff App APK Distribution:** Authenticated `/staff-app` download page serving `mobile_staff_latest_version` and `staff_apk_url` (direct HTTP(S) URL or signed R2/storage URL via `SignedFile::url(..., 300)`).

---

## 2. Features & Sub-Features

### 2.1 System Settings Management
- **Tabbed Settings UI:** 12 configured groups in `SettingController::getSettingGroups()`.
- **Password/Secret Preservation:** Placeholder `***ENCRYPTED***` and empty submissions preserve existing encrypted values.
- **Image Logo Resizing:** Uploaded images (`college_logo`) are resampled via GD to max 150px height, saved as PNG with alpha transparency under `storage/app/public/settings/`.
- **Cache Clearing:** Clears Laravel `cache`, `config`, `route`, `view`, and individual/tagged settings cache keys.
- **Default Seeding & Group Reset:** Seed missing/empty defaults across all groups (`seedDefaults`) or reset a single group (`resetDefaults` / `resetGroupToDefaults`).
- **Database Optimization:** Removes duplicate `settings.key` rows (keeping newest `updated_at`), backfills blank `group`/`type`, runs `OPTIMIZE TABLE settings` on MySQL.
- **Maintenance Mode Toggle:** Calls `artisan up` or `artisan down --secret=admin-access`.
- **SMTP Test Email:** Dynamically applies mail settings from `settings` table and sends a plain-text test message via `Mail::raw()`.
- **System Info Dashboard:** Reports application, PHP/server, DB table/record count, cache, queue, mail, college, academic, financial, required PHP extensions, last backup, and disk usage.
- **Settings Export / Import:** JSON export (masks encrypted values as `[ENCRYPTED]`) and JSON import (2 MB max, optional overwrite).
- **CLI Management:** `settings:manage` Artisan command (`list`, `get`, `set`, `delete`, `export`, `import`, `backup`, `restore`, `clear-cache`).

### 2.2 Dynamic Runtime Configuration & Diagnostics Middleware
- **`ApplyDynamicSettings` (Global Middleware):** Cached 60-minute runtime override of `app.name`, `app.url`, `app.debug` (non-production only), `app.timezone`, `date_default_timezone_set()`, `mail.*`, `session.lifetime`, and `session.driver`.
- **`TrustProxies` (Global Middleware):** Trusts `*` proxies with `HEADER_X_FORWARDED_*` and `HEADER_X_FORWARDED_AWS_ELB` for LiteSpeed/cPanel HTTPS detection.
- **`CsrfDebugMiddleware` (Web Middleware Group):** Logs session/cookie/token/header diagnostics on every `POST`/`PUT`/`PATCH`/`DELETE` request to diagnose 419 errors.
- **`VerifyCsrfToken` (Web Middleware Group):** Standard Laravel CSRF protection with empty `$except`.

### 2.3 Backup & Google Drive Sync
- **Manual Backups (Web UI & API):** Database (`.sql`), code (`.zip`), settings (`.json`), or combined (`both`).
- **Automated Backups (Scheduler):** Daily DB backup (`mysqldump` → PHP fallback), weekly code backup (Sundays 03:00), weekly `spatie/laravel-backup` (`backup:run` Sundays 02:45), daily Google Drive DB upload (11:30).
- **Google Drive OAuth 2.0:** Popup authorization flow (`DRIVE_FILE` scope, `offline` access, `consent` prompt), token exchange, automatic refresh-token rotation, connection test, folder auto-discovery/creation, duplicate-file skip, file listing, and remote deletion.
- **Restore Operations:** MySQL CLI restore from `.sql` (`BackupService::restoreDatabaseBackup`) and JSON settings restore.
- **Cleanup & Retention:** `cleanupBackups()` (web), `backup:clean` closure (weekly scheduler), `settings:backup --clean`, `backup:code` auto-cleanup, and `config/backup.php` Spatie retention strategy.
- **Diagnostics & Monitoring:** `backup:diagnose` (with `--fix`), `backup:health-check` (with `--notify`), `backup:monitor` (with `--notify`, `--detailed`), `backup:upload-all`, `backup:upload-database`.

### 2.4 Health Monitoring
- **Admin Comprehensive Health Check:** `SystemHealthController::performHealthCheck()` checks DB latency, storage space, cache read/write, PHP memory, base disk space, and `failed_jobs` count; triggers `NotificationService::sendSystemAlert()` on `critical`/`warning`.
- **Simple Health Check:** `SystemHealthController::simpleHealthCheck()` (DB, storage, cache; method exists, **no route bound**).
- **Settings Health Check:** `SettingController::healthCheck()` (DB PDO, cache, storage writability).
- **Scheduled Hourly Health Check:** `checkSystemHealth()` closure in `routes/console.php`.
- **Artisan Health Commands:** `system:health-check`, `health:check`, `cron:health-check` (with `--detailed` and `App\Jobs\TestCronHealthJob`).
- **Spatie Laravel Health:** Configured in `config/health.php` and registered in `AppServiceProvider::boot()`.

### 2.5 Log Rotation & Pruning
- **Scheduled Log Rotation:** Daily at 04:00 rotates `scheduler.log` and `laravel.log` when > 50 MB and deletes `*.log.*` older than 30 days.
- **Manual Log Pruning:** `php artisan logs:prune --days=15` deletes `.log` files in `storage/logs` older than `--days`.
- **Log Viewer Package:** `opcodesio/log-viewer` `^3.24` installed and auto-discovered (`LogViewerServiceProvider`).

### 2.6 Public Google Play Compliance & Staff App Distribution
- **Privacy Policy:** `GET /privacy` → `public.privacy` Blade view.
- **Account Deletion Flow:** `GET /delete-account`, `POST /delete-account/request-otp` (throttled via `throttle:otp-request`), `POST /delete-account` (verifies 6-digit OTP via `OtpService`, inserts `AccountDeletionRequest`).
- **Android Asset Links:** `GET /.well-known/assetlinks.json` returns `delegate_permission/common.handle_all_urls` for `com.uvchm.student` and `com.uvchm.staff`.
- **Staff App Download Page:** `GET /staff-app` (authenticated) renders `staff-app.download` with version and APK download link.

---

## 3. Functional Logic

### 3.1 Web Routes (`routes/web.php`)

| Method | URI | Name | Controller@Method | Middleware |
|---|---|---|---|---|
| `GET` | `/privacy` | `public.privacy` | `PublicPlayPagesController@privacy` | web |
| `GET` | `/delete-account` | `public.delete-account` | `PublicPlayPagesController@deleteAccountForm` | web |
| `POST` | `/delete-account/request-otp` | `public.delete-account.request-otp` | `PublicPlayPagesController@requestDeleteOtp` | web, `throttle:otp-request` |
| `POST` | `/delete-account` | `public.delete-account.submit` | `PublicPlayPagesController@submitDeleteAccount` | web |
| `GET` | `/.well-known/assetlinks.json` | `public.assetlinks` | `PublicPlayPagesController@assetLinks` | web |
| `GET` | `/staff-app` | `staff-app.download` | `StaffAppDownloadController@show` | web, `auth` *(registered twice on lines 177–178)* |
| `GET` | `/admin/settings` | `admin.settings.index` | `Admin\SettingController@index` | `permission:manage settings` |
| `POST` | `/admin/settings/update` | `admin.settings.update` | `Admin\SettingController@update` | `permission:manage settings` |
| `GET` | `/admin/settings/export` | `admin.settings.export` | `Admin\SettingController@export` | `permission:manage settings` |
| `POST` | `/admin/settings/import` | `admin.settings.import` | `Admin\SettingController@import` | `permission:manage settings` |
| `GET` | `/admin/settings/system-info` | `admin.settings.system-info` | `Admin\SettingController@systemInfo` | `permission:manage settings` |
| `GET\|POST` | `/admin/settings/health-check` | `admin.settings.health-check` | `Admin\SettingController@healthCheck` | `permission:manage settings` |
| `POST` | `/admin/settings/test-email` | `admin.settings.test-email` | `Admin\SettingController@testEmail` | `permission:manage settings` |
| `POST` | `/admin/settings/clear-cache` | `admin.settings.clear-cache` | `Admin\SettingController@clearCache` | `permission:manage settings` |
| `POST` | `/admin/settings/reset-defaults` | `admin.settings.reset-defaults` | `Admin\SettingController@resetDefaults` | `permission:manage settings` |
| `POST` | `/admin/settings/toggle-maintenance` | `admin.settings.toggle-maintenance` | `Admin\SettingController@toggleMaintenance` | `permission:manage settings` |
| `POST` | `/admin/settings/seed-defaults` | `admin.settings.seed-defaults` | `Admin\SettingController@seedDefaults` | `permission:manage settings` |
| `POST` | `/admin/settings/optimize` | `admin.settings.optimize` | `Admin\SettingController@optimizeDatabase` | `permission:manage settings` |
| `POST` | `/admin/settings/create-backup` | `admin.settings.create-backup` | `Admin\SettingController@createBackup` | `permission:manage settings` |
| `GET` | `/admin/system/health` | `admin.system.health` | `Admin\SystemHealthController@performHealthCheck` | `permission:manage settings` |
| `GET` | `/admin/backups` | `admin.backups.index` | `Admin\BackupController@index` | `permission:manage settings` |
| `POST` | `/admin/backups` | `admin.backups.store` | `Admin\BackupController@store` | `permission:manage settings` |
| `GET` | `/admin/backups/create` | `admin.backups.create` | `Admin\BackupController@index` | `permission:manage settings` |
| `DELETE` | `/admin/backups/{id}` | `admin.backups.destroy` | `Admin\BackupController@destroy` | `permission:manage settings` |
| `GET` | `/admin/backups/download/{fileName}` | `admin.backups.download` | `Admin\BackupController@download` | `permission:manage settings` |
| `POST` | `/admin/backups/manual` | `admin.backups.manual` | `Admin\BackupController@createManualBackup` | `permission:manage settings` |
| `POST` | `/admin/backups/test` | `admin.backups.test` | `Admin\BackupController@createManualBackup` | `permission:manage settings` |
| `POST` | `/admin/backups/cleanup` | `admin.backups.cleanup` | `Admin\BackupController@cleanupBackups` | `permission:manage settings` |
| `PUT` | `/admin/backups/settings` | `admin.backups.settings.update` | `Admin\BackupController@updateSettings` | `permission:manage settings` |
| `POST` | `/admin/backups/restore/database` | `admin.backups.restore.database` | `Admin\BackupController@restoreDatabase` | `permission:manage settings` |
| `POST` | `/admin/backups/restore/settings` | `admin.backups.restore.settings` | `Admin\BackupController@restoreSettings` | `permission:manage settings` |
| `POST` | `/admin/backups/gdrive/authorize` | `admin.backups.gdrive.authorize` | `Admin\BackupController@authorizeGoogleDrive` | `permission:manage settings` |
| `GET` | `/admin/backups/gdrive/callback` | `admin.backups.gdrive.callback` | `Admin\BackupController@handleGoogleDriveCallback` | `permission:manage settings` |
| `GET` | `/admin/backups/gdrive/test` | `admin.backups.gdrive.test` | `Admin\BackupController@testGoogleDriveConnection` | `permission:manage settings` |
| `GET` | `/admin/backups/gdrive/list` | `admin.backups.gdrive.list` | `Admin\BackupController@listGoogleDriveBackups` | `permission:manage settings` |

*Note:* `BackupController::uploadToGoogleDrive()` and `SettingController::getPublicSettings()`, `getSetting()`, `updateSetting()`, `deleteSetting()`, `getStatistics()`, `resetGroupToDefaults()` exist on the controllers but are not wired in `routes/web.php` lines 870–960.

### 3.2 Staff API v1 Routes (`routes/api_v1_staff.php`)
All grouped under `auth:sanctum`, `abilities:staff`, and `permission:manage settings`, handled by `App\Http\Controllers\Api\V1\System\StaffSystemAdminController`:

- `GET /settings` → `settings()` (returns `ApiResponse::ok` of `id`, `key`, `value`, `group`)
- `POST /settings/update` → delegates to `SettingController::update()`
- `POST /settings/clear-cache` → delegates to `SettingController::clearCache()`
- `POST /settings/create-backup` → delegates to `SettingController::createBackup()`
- `GET /settings/export` → delegates to `SettingController::export()`
- `GET|POST /settings/health-check` → delegates to `SettingController::healthCheck()`
- `POST /settings/import` → delegates to `SettingController::import()`
- `POST /settings/optimize` → delegates to `SettingController::optimizeDatabase()`
- `POST /settings/reset-defaults` → delegates to `SettingController::resetDefaults()`
- `POST /settings/seed-defaults` → delegates to `SettingController::seedDefaults()`
- `GET /settings/system-info` → delegates to `SettingController::systemInfo()`
- `POST /settings/test-email` → delegates to `SettingController::testEmail()`
- `POST /settings/toggle-maintenance` → delegates to `SettingController::toggleMaintenance()`
- `GET /system/health` → delegates to `SystemHealthController::performHealthCheck()`

*(No `/backups/*` routes are exposed in `routes/api_v1_staff.php`.)*

### 3.3 Scheduled Tasks (`routes/console.php`)

| Schedule | Name | Command / Closure | Output Log |
|---|---|---|---|
| Daily at `11:00` | `database-backup-daily` | Closure: `mysqldump` with PHP PDO chunked fallback (`withoutOverlapping(15)`) | `storage/logs/database-backups.log` |
| Daily at `11:30` | `database-upload-gdrive` | Closure: uploads newest `backup_daily_*.sql` from last 3h to Google Drive | `storage/logs/scheduler.log` |
| Sundays at `02:45` | `full-backup-weekly` | `backup:run` (Spatie) | `storage/logs/full-backups.log` |
| Sundays at `03:00` | `code-backup-weekly` | Closure: `ZipArchive` of `app`, `config`, `database/migrations`, `database/seeders`, `routes`, `resources/views` | `storage/logs/scheduler.log` |
| Hourly | `system-health-monitor` | Closure: `checkSystemHealth()` (DB + disk usage) | `storage/logs/scheduler.log` |
| Every 15 min | `scheduler-heartbeat` | Closure: writes `storage/app/scheduler-heartbeat.txt` & `cache(['last_schedule_run' => now()], +10m)` | `storage/logs/scheduler.log` (hourly) |
| Weekly | `backup-cleanup-weekly` | Closure: deletes `storage/app/backups/*` older than `backup_retention_days` (default 30) | `storage/logs/scheduler.log` |
| Daily at `08:00` | `backup-health-check` | `backup:health-check --notify` | `storage/logs/backup-health.log` |
| Daily at `04:00` | `log-rotation-daily` | Closure: rotates `scheduler.log` & `laravel.log` > 50 MB; deletes `*.log.*` > 30 days | `storage/logs/scheduler.log` |

*Docblock vs. Code Discrepancy:* The summary comment at `routes/console.php:895-904` claims settings backup at `01:00`, settings upload at `01:30`, DB backup at `02:00`, and DB upload at `02:30`. In actual code, settings backup/upload are **not scheduled**, DB backup runs at **`11:00`**, and DB upload runs at **`11:30`**.

### 3.4 Artisan Commands Inventory (`app/Console/Commands/`)

| Command Signature | Class | Purpose |
|---|---|---|
| `backup:code {--storage=*}` | `BackupCode` | Creates local code ZIP; optionally uploads to Google Drive; prunes `code_backup_*.zip`; emails `backup_notification_email`. |
| `backup:database {--storage=*} {--type=daily}` | `BackupDatabase` | Creates DB backup via `BackupService` if `auto_backup=1`; supports comma-separated `--storage=local,gdrive`. |
| `backup:health-check {--notify}` | `BackupHealthCheck` | Checks `auto_backup`, newest Spatie `.zip` age (>1 day), disk usage (>80%); emails `notification_email`. |
| `backup:monitor {--notify} {--detailed}` | `BackupMonitorCommand` | Checks Spatie DB/files backup freshness (25h / 4d), disk (>90% / >95%), permissions, and config. Email sending is **commented out**. |
| `settings:backup {--force} {--clean}` | `BackupSettings` | Calls `backup_settings()` helper; `--clean` deletes `settings-backup-*.json` older than `backup_retention_days`. |
| `backup:diagnose {--fix}` | `BackupSystemDiagnostic` | Audits settings, backup dir, recent files, Google Drive creds, cron cache heartbeat, logs, and runs a test DB backup. `--fix` creates dir & enables defaults. |
| `college:backup {type} {--notify} {--clean}` | `CollegeBackupCommand` | Wrapper around `backup:run` (`database`, `files`, `full`). Email sending is **commented out**. |
| `cron:health-check {--detailed}` | `CronHealthCheck` | Checks scheduler access/cache, failed/pending jobs, 9 log files, DB counts, file permissions. Also declares `App\Jobs\TestCronHealthJob` in the same file. |
| `logs:prune {--days=15}` | `LogsPruneCommand` | Deletes `*.log` files in `storage/logs` older than `--days`. |
| `settings:manage {action} {key?} {value?} ...` | `ManageSettings` | CLI CRUD, export, import, backup, restore, and cache clear for `settings`. |
| `health:check` | `RunHealthCheck` | Basic DB/cache/logs writability check. Notification branch is an empty stub. |
| `system:health-check {--notify}` | `SystemHealthCheck` | Calls `SystemHealthController::performHealthCheck()`; falls back to `simpleHealthCheck()`. `--notify` option is unused (controller always notifies). |
| `backup:upload-all {--recent}` | `UploadAllBackups` | Uploads `.sql`, `.zip`, `.json` from `storage/app/backups` to Google Drive (`--recent` = last 24h). |
| `backup:upload-database {--recent} {--all}` | `UploadDatabaseBackups` | Uploads `.sql` from `storage/app/backups` to Google Drive (`--recent` = last 24h). |

---

## 4. Business Logic

### 4.1 Dynamic Settings Loading, Caching & Override
1. **Autoloaded Helpers:** `composer.json` loads **both** `app/Helpers/helpers.php` and `app/Helpers/settings.php` (in that order). Because both wrap functions in `if (! function_exists(...))`, **`helpers.php` always wins** for `settings_table_available()`, `setting()`, `settings()`, `update_setting()`, and `clear_settings_cache()`. Only `backup_settings()` and `restore_settings()` are executed from `settings.php`.
2. **Per-Key vs. Bulk Caching:**
   - `setting($key, $default)` caches per key under `setting_{$key}` for 3600s.
   - `Setting::get($key, $default, $useCache)` reads from `all_settings` cache (3600s).
   - `Setting::getByGroup($group)` caches under `settings_group_{$group}` (3600s).
   - `Setting::getPublicSettings()` caches under `public_settings` (3600s).
   - `ApplyDynamicSettings` caches a 15-key snapshot under `app_dynamic_settings` for 60 minutes.
3. **Cache Invalidation:** `Setting::boot()` registers `saved` and `deleted` hooks calling `$setting->clearCache()`, which forgets `all_settings`, `public_settings`, `settings_group_{$group}`, `setting_{$key}`, and flushes cache tags if supported. **Gap:** `$setting->clearCache()` does **not** forget `app_dynamic_settings` (though `SettingController::clearSettingsCache()` and `helpers.php::clear_settings_cache()` do).
4. **Encryption Lifecycle:** `Setting::saving` runs `handleEncryption()`, which encrypts `attributes['value']` using `Crypt::encrypt()` if `is_encrypted` is true and the value is not already a Laravel encrypted JSON payload (`iv`, `value`, `mac`). `getValueAttribute()` calls `Crypt::decrypt()` when `is_encrypted` is true and returns `null` on failure.
5. **Double-Encryption Bug:** `SettingController::update()` and `SettingController::updateSetting()` manually call `encrypt($value)` **before** saving with `is_encrypted => true`. Laravel's `encrypt()` produces an encrypted payload matching `isEncryptedValue()`, so `handleEncryption()` usually skips double-encrypting, **but** it couples controller logic to model internals and creates inconsistency with `Setting::set()`.
6. **Runtime Override (`ApplyDynamicSettings`):** Skipped in console (`app()->runningInConsole()`). Dynamically overrides `app.name`, `app.url`, `app.debug` (only when `config('app.env') !== 'production'`), `app.timezone`, `date_default_timezone_set()`, `mail.*`, `session.lifetime`, and `session.driver`. Maintenance mode inside `ApplyDynamicSettings` is a no-op comment.

### 4.2 Backup Strategies & Retention
- **Four distinct backup mechanisms coexist:**
  1. `BackupService::createDatabaseBackup($type)` → PHP/PDO dump with 1000-row chunking, `disk_free_space >= 100 MB` guard, `backup_{type}_{Y-m-d_H-i-s}.sql` in `storage/app/backups`.
  2. `routes/console.php` daily DB closure → tries `mysqldump --single-transaction --routines --triggers --add-drop-table`, falls back to inline PHP dump (`addslashes()` escaping, less safe than `PDO::quote()`).
  3. `BackupService::createCodeBackup()` / `routes/console.php` weekly code closure → `ZipArchive` creating `code_backup_{Y-m-d_H-i-s}.zip`.
  4. `spatie/laravel-backup` (`backup:run`) → configured in `config/backup.php`, outputs `uvchm-*.zip` with `GzipCompressor` to `storage/app/{APP_NAME}` (note: `BackupService::getLocalBackups()` only scans `storage/app/backups`, **missing Spatie backups**).
- **Retention Policies:**
  - Custom backups (`storage/app/backups`): deleted when `filemtime` is older than `backup_retention_days` (default 30 days).
  - Spatie backups (`config/backup.php`): 7 days all, 16 days daily, 8 weeks weekly, 4 months monthly, 2 years yearly, capped at 5000 MB.

### 4.3 Google Drive Upload
- Uses `google/apiclient` (`^2.18`) with `GoogleDrive::DRIVE_FILE` scope, `offline` access type, and `consent` prompt.
- Credentials and tokens are stored in `settings` (`gdrive_client_id`, `gdrive_client_secret`, `gdrive_access_token`, `gdrive_refresh_token`, `gdrive_folder_name`, `google_drive_folder_id`).
- Upload checks if filename already exists in target folder (`name = '{$fileName}' and parents in '{$folderId}' and trashed = false`) and returns `skipped: true` if found.
- Reads entire file into memory via `file_get_contents($filePath)` with `uploadType => 'multipart'` (memory ceiling for large backups).
- Expired access tokens are refreshed automatically via `fetchAccessTokenWithRefreshToken()`. On refresh failure or OAuth error, both access and refresh tokens are deleted via `Setting::remove()`.

### 4.4 Health Checks & Alerting
- **Thresholds:**
  - `SystemHealthController`: Storage warning > 80%, critical > 90%; Disk (`base_path()`) warning > 85%, critical > 95%; Memory warning > 80%, critical > 90%; Queue warning if `failed_jobs > 10`.
  - `routes/console.php::checkSystemHealth()`: Storage warning > 80%, critical > 90%.
  - `BackupHealthCheck`: Age > 1 day, disk > 80%.
  - `BackupMonitorCommand`: DB backup age > 25h, files backup age > 4d, disk warning > 90%, critical > 95%.
- **Alerting:** `SystemHealthController` calls `NotificationService::sendSystemAlert()` with priority `urgent` (critical) or `high` (warning). `BackupHealthCheck` sends `Mail::raw()` to `notification_email`. `BackupCode` sends `Mail::raw()` to `backup_notification_email`.
- **Spatie Health (`config/health.php`):** Stores results in `EloquentHealthResultStore` (5-day history), throttles notifications to 60 min, checks `UsedDiskSpaceCheck`, `DatabaseCheck`, `DebugModeCheck`, `CacheCheck`, `PingCheck('https://google.com')`.

### 4.5 Log Pruning & Rotation
- `routes/console.php` rotates only `scheduler.log` and `laravel.log` (> 50 MB) daily at `04:00` and removes `*.log.*` older than 30 days.
- `logs:prune` removes any `*.log` file in `storage/logs` whose `mtime` exceeds `--days` (default 15).

### 4.6 Staff App Distribution & Public Play Store Pages
- `PublicPlayPagesController::submitDeleteAccount()` validates Indian 10-digit mobile (`^[6-9][0-9]{9}$`) and 6-digit OTP against `OtpService::verify("delete:{$mobile}", 'account_deletion', $otp)`, then records `AccountDeletionRequest` with `mobile_hash`, `mobile_last4`, `requester_type = 'student'`, `status = 'pending'`.
- `assetLinks()` reads `ANDROID_STUDENT_SHA256` and `ANDROID_STAFF_SHA256` directly via `env()` (note: returns empty array when config is cached!).
- `StaffAppDownloadController::show()` reads `mobile_staff_latest_version` (default `'1.0.0'`) and `staff_apk_url`; if not starting with `http://`/`https://`, signs it for 300 seconds using `App\Support\SignedFile::url()`.

---

## 5. Options & Configurations

### 5.1 Settings Groups (`SettingController::getSettingGroups()`)
1. `general`: `app_name`, `app_tagline`, `timezone`, `date_format`, `time_format`, `maintenance_mode`, `debug_mode`
2. `college`: `college_name`, `college_short_name`, `college_logo`, `college_email`, `college_phone`, `college_fax`, `college_website`, `college_address`, `college_established_year`, `college_affiliation`, `college_accreditation`
3. `academic`: `current_academic_year`, `enrollment_prefix`, `semester_system`, `auto_promotion`, `academic_session_start`, `academic_session_end`, `default_session_duration`, `exam_result_publish`, `data_retention_years`
4. `financial`: `currency_symbol`, `currency_code`, `decimal_places`, `tax_rate`, `late_fee_percentage`, `late_fee_grace_days`, `partial_payment_allowed`, `minimum_partial_amount`, `component_prefix`, `component_footer`, `receipt_footer`
5. `email`: `mail_driver`, `mail_host`, `mail_port`, `mail_username`, `mail_password`, `mail_encryption`, `mail_from_address`, `mail_from_name`, `mail_reply_to`, `email_notifications`, `email_queue_enabled`
6. `attendance`: `minimum_attendance_percentage`, `attendance_grace_period`, `attendance_auto_mark`, `weekend_working`, `holiday_auto_absent`, `attendance_sms_alerts`, `attendance_email_alerts`, `attendance_report_frequency`, `attendance_low_threshold`
7. `sms`: `sms_enabled`, `sms_provider`, `sms_api_key`, `sms_api_secret`, `sms_sender_id`, `sms_api_url`
8. `security`: `password_min_length`, `password_require_uppercase`, `password_require_numbers`, `password_require_symbols`, `session_timeout`, `max_login_attempts`, `lockout_duration`, `two_factor_auth`, `force_password_change`
9. `api`: `api_enabled`, `api_rate_limit`, `api_version`, `webhook_enabled`, `webhook_secret`, `google_calendar_integration`, `google_api_key`
10. `facebook_leads`: `facebook_lead_webhook_token` *(hardcoded default token in source!)*, `fb_lead_*_field`, `fb_lead_default_followup_days`
11. `backup`: `auto_backup`, `backup_frequency`, `backup_retention_days`, `maintenance_window`, `backup_local_enabled`, `backup_gdrive_enabled`, `gdrive_client_id`, `gdrive_client_secret`, `gdrive_refresh_token`, `gdrive_folder_name`, `code_backup_enabled`, `code_backup_interval`, `backup_notification_email`, `backup_compress`, `auto_cleanup`, `backup_notifications`, `notification_email`
12. `mobile_apps`: `mobile_student_min_version`, `mobile_student_latest_version`, `mobile_staff_min_version`, `mobile_staff_latest_version`, `mobile_maintenance_mode`, `attendance_threshold`, `staff_apk_url`

### 5.2 Config Files
- `config/backup.php`: Exists — Spatie Backup config (`uvchm-` prefix, `GzipCompressor`, `local` disk, `monitor_backups` max 1 day / 5000 MB, mail `to` hardcoded to `admin@uvchm.com`).
- `config/health.php`: Exists — Spatie Health config (`EloquentHealthResultStore`, 5-day history, 60-min throttle, `mail` to placeholder `your@example.com`, `json_results_failure_status: 200`).
- `config/horizon.php`: Exists — `name` (`HORIZON_NAME`), `domain` (`HORIZON_DOMAIN`), `path` (`HORIZON_PATH`, default `'horizon'`), `use` (`'default'`), `prefix` (`HORIZON_PREFIX`, slug of `APP_NAME` + `_horizon:`), `middleware` (`['web']`), `waits` (`redis:default => 60`), `trim` (`recent`/`pending`/`completed` = 60 min; `recent_failed`/`failed`/`monitored` = 10080 min), `silenced`/`silenced_tags` empty, `metrics.trim_snapshots` (`job` = 24, `queue` = 24), `fast_termination: false`, `memory_limit: 64`, `defaults.supervisor-1` (`redis`, queue `['default']`, `balance: 'auto'`, `autoScalingStrategy: 'time'`, `maxProcesses: 1`, `memory: 128`, `tries: 1`, `timeout: 60`), `environments.production` (`maxProcesses: 10`, `balanceMaxShift: 1`, `balanceCooldown: 3`), `environments.local` (`maxProcesses: 3`), `watch` list includes `.env`, `app`, `bootstrap`, `config/**/*.php`, `database/**/*.php`, `public/**/*.php`, `resources/**/*.php`, `routes`, `composer.{lock,json}`.
- `config/pulse.php`: Exists — `domain` (`PULSE_DOMAIN`), `path` (`PULSE_PATH`, default `'pulse'`), `enabled` (`PULSE_ENABLED`, `true`), `storage` (`database` driver, keep `7 days`, chunk `1000`, `PULSE_DB_CONNECTION`), `ingest` (`redis` driver, buffer `5_000`, trim lottery `[1, 1_000]`, keep `7 days`, chunk `1000`, `PULSE_REDIS_CONNECTION`), `cache` (`PULSE_CACHE_DRIVER`), `middleware` (`['web', Authorize::class]`). All 10 recorders enabled (`sample_rate: 1`, slow thresholds `1000` ms): `CacheInteractions`, `Exceptions`, `Queues`, `Servers` (`PULSE_SERVER_NAME`, `PULSE_SERVER_DIRECTORIES` default `'/'`), `SlowJobs`, `SlowOutgoingRequests`, `SlowQueries` (ignores `pulse_*`/`telescope_*` tables), `SlowRequests` (ignores `/pulse`, `/telescope`), `UserJobs`, `UserRequests` (ignores `/pulse`, `/telescope`).
- `config/log-viewer.php`: **Does not exist** (uses package defaults; not published).
- `config/settings.php`: **Does not exist**.

### 5.3 Service Providers & View Helpers
- **`App\Providers\DeferredPackagesServiceProvider`** (`DeferrableProvider`): Defers `\Barryvdh\DomPDF\ServiceProvider`, `\Maatwebsite\Excel\ExcelServiceProvider`, and `\Spatie\Backup\BackupServiceProvider`. `provides()`: `dompdf`, `dompdf.options`, `dompdf.wrapper`, `excel`, `command.backup.run`, `command.backup.clean`, `command.backup.list`, `command.backup.monitor`.
- **`App\Providers\HorizonServiceProvider`** (`HorizonApplicationServiceProvider`): `boot()` calls `parent::boot()` with all notification routes (SMS/mail/Slack) commented out; `gate()` defines `viewHorizon` with an **empty** email allowlist (`in_array(optional($user)->email, [])`).
- **`App\Providers\SettingsServiceProvider`**: `boot()` returns early when `runningInConsole() && ! runningUnitTests()`; if `settings` table exists, `loadSettings()` sets `settings.{key}` plus overrides `app.name`, `app.timezone`, and `mail.mailers.smtp.{host,port,username,password,encryption}` (overlapping `ApplyDynamicSettings`); `shareSettingsWithViews()` shares `$publicSettings` (`is_public = true`) and `$appSettings` (`app_name`, `college_name`, `college_logo`, `currency_symbol` `'₹'`, `date_format` `'d-m-Y'`, `timezone` `'Asia/Kolkata'`) with all views. Registers `BackupSettings` command when running in console (unreachable outside unit tests due to the early `return` on line 26).
- **`App\Providers\ViewServiceProvider`**: Registers `View::composer('layouts.theme', ...)` sharing `$allAcademicYears` (ordered by `start_date desc`) and `$selectedAcademicYearId` (from session `selected_academic_year_id`, defaulting to `AcademicYearService::getActiveAcademicYearId()`, catching `MissingAcademicYearException`).
- **`app/Helpers/view_helpers.php`**: Defines global view helpers (each guarded by `function_exists()`): `getEventTypeIcon($eventName)` (11 event→FontAwesome mappings, fallback `'fas fa-bolt'`), `formatEventName($eventName): string`, `isToday($date): bool`, `formatDate($date, $format = 'd M Y'): string`, `formatDateTime($datetime, $format = 'd M Y, h:i A'): string`, `timeAgo($datetime): string`, `formatFileSize($bytes): string` (1024-based `Bytes`..`TB`), and `hasRole($role): bool`.

---

## 6. User Workflows

1. **Update Settings:** Admin opens `/admin/settings?tab=<group>` → modifies fields → submits `POST /admin/settings/update` → password fields skipped if blank or `***ENCRYPTED***` → logo resized to 150px height → unchecked toggles saved as `'0'` → cache cleared → redirected back with updated count.
2. **Connect Google Drive:** Admin saves `gdrive_client_id` & `gdrive_client_secret` → clicks Authorize (`POST /admin/backups/gdrive/authorize`) → redirected to Google consent screen → Google redirects to `GET /admin/backups/gdrive/callback` → exchanges auth code for access/refresh tokens → stores encrypted tokens → tests via `drive->about->get`.
3. **Create & Download Backup:** Admin opens `/admin/backups` → triggers `POST /admin/backups` with `type` (`database`|`code`|`settings`|`both`) → if `backup_gdrive_enabled=1`, immediately uploads to Drive → downloads via `GET /admin/backups/download/{fileName}`.
4. **Restore Backup:** Admin posts `filename` to `POST /admin/backups/restore/database` (executes `mysql` CLI import) or `POST /admin/backups/restore/settings`.
5. **Public Account Deletion (Play Store):** User visits `/delete-account` → enters 10-digit Indian mobile → submits `POST /delete-account/request-otp` (throttled) → receives 6-digit OTP → submits `POST /delete-account` with OTP & optional reason → `AccountDeletionRequest` saved as `pending`.
6. **Staff App Download:** Logged-in staff visits `/staff-app` → sees latest version → clicks download link (direct URL or 5-minute signed URL).

---

## 7. Input & Output

- **`POST /admin/settings/update`:** Form fields matching active tab's `getSettingGroups()` keys + `active_tab`. Redirects back with flash `success`/`error`.
- **`GET /admin/settings/export`:** Downloads `settings-export-YYYY-mm-dd-HH-ii-ss.json` (`exported_at`, `app_version`, `export_version: "2.0"`, `settings` keyed map).
- **`POST /admin/settings/import`:** Multipart `settings_file` (`json`, max 2048 KB), `overwrite_existing` (`boolean`). Redirects back with imported/skipped counts.
- **`POST /admin/settings/test-email`:** `{test_email: email}` → JSON `{success, message}` (422 on failure).
- **`POST /admin/backups`:** `{type: database|code|settings|both}` → JSON `{success, filename?, path?, size?, google_drive_upload?, message}`.
- **`GET /admin/system/health`:** JSON `{success, overall_status, health_data: {timestamp, database, storage, cache, memory, disk, queue, overall_status}}`.
- **`GET /api/v1/staff/settings`:** Envelope `{success: true, data: [{id, key, value, group}], error, meta}`.
- **`GET /.well-known/assetlinks.json`:** JSON array of Android Digital Asset Links statements.

---

## 8. Validations & Error Handling

- `SettingController::import()`: `settings_file => required|file|mimes:json|max:2048`, `overwrite_existing => nullable|boolean`.
- `SettingController::testEmail()`: `test_email => required|email`.
- `SettingController::resetDefaults()`: `group => required|string` (checked against `getSettingGroups()`).
- `BackupController::updateSettings()`: `backup_frequency => required|in:daily,weekly,monthly`, `backup_retention_days => required|integer|min:1|max:365`, `notification_email => nullable|email`.
- `BackupController::store()` / `createManualBackup()`: `type => required|in:database,code,settings,both`.
- `BackupController::authorizeGoogleDrive()`: Validates Client ID regex `/^[0-9]+-[a-zA-Z0-9_]+\.apps\.googleusercontent\.com$/`.
- `PublicPlayPagesController::requestDeleteOtp()` / `submitDeleteAccount()`: `mobile => required|string|regex:/^[6-9][0-9]{9}$/`, `otp => required|string|digits:6`, `reason => nullable|string|max:500`.
- **Error Handling Pattern:** Most admin endpoints wrap logic in `try/catch (\Exception $e)`, log via `\Log::error(...)`, and return JSON `{success: false, message: ...}` (HTTP 500/422) or redirect back with flash `error`. `ApplyDynamicSettings` swallows exceptions with `Log::warning` so requests never crash.

---

## 9. Roles & Permissions

- **Web Admin Settings, Backups & System Health:** All routes require `auth` + Spatie permission **`manage settings`**.
- **Staff API v1 Settings & System Health:** Requires `auth:sanctum` + token ability `staff` + Spatie permission **`manage settings`**.
- **Staff App Download (`/staff-app`):** Requires `auth` (any authenticated user; no role/permission check).
- **Public Play Store Pages & Asset Links:** Unauthenticated (`web` middleware only; OTP request uses `throttle:otp-request`).
- **Log Viewer (`opcodesio/log-viewer`):** No `config/log-viewer.php` published and no `LogViewer::auth(...)` gate registered in `app/Providers/` — relies on package default middleware/authorization.

---

## 10. Dependencies & Integrations

- **Composer Packages:** `google/apiclient:^2.18`, `opcodesio/log-viewer:^3.24`, `spatie/laravel-backup:^9.3`, `spatie/laravel-health:^1.39`, `spatie/laravel-activitylog` (used by `Setting` model).
- **Internal Services:** `App\Services\BackupService`, `App\Services\NotificationService` (health alerts), `App\Services\OtpService` (account deletion OTP), `App\Support\SignedFile` (signed APK URL), `App\Helpers\ErrorHandler`.
- **PHP Extensions:** `gd` (logo resizing), `zip` / `ZipArchive` (code backups), `pdo` / MySQL CLI (`mysqldump`, `mysql`).
- **External Systems:** Google Drive OAuth 2.0 API, SMTP mail server, `https://google.com` (Spatie `PingCheck`), Android App Links verifier.

---

## 11. Database & Data Flow

### 11.1 `settings` Table Evolution
1. `2025_06_19_071921_create_settings_table.php`: Creates `settings` (`id`, `key` unique, `value` text nullable, `timestamps`).
2. `2025_07_08_133358_create_settings_table.php`: Guarded `if (! Schema::hasTable('settings'))` migration that adds `group` (indexed, default `'general'`), `type` (default `'text'`), `description` (nullable text), `is_public` (bool, default false), `is_encrypted` (bool, default false), `validation_rules` (nullable json).
3. `2025_07_15_084429_update_settings_table_structure.php`: Repeats column checks and backfills existing rows.
4. `2025_07_18_120417_add_biometric_fields_to_settings_table.php`: Empty no-op migration.
5. `2025_09_02_220642` & `2025_09_02_231528_update_settings_value_column_type.php`: Duplicate migrations changing `value` to `LONGTEXT` nullable for encrypted payloads.

### 11.2 Other Tables Used
- `activity_log` (Spatie): `Setting` uses `LogsActivity` (`logOnly(['key', 'value', 'group', 'type'])`, `logOnlyDirty()`).
- `account_deletion_requests`: Written by `PublicPlayPagesController::submitDeleteAccount()`.
- `failed_jobs` / `jobs`: Queried by `SystemHealthController::checkQueueHealth()` and `CronHealthCheck`.
- `health_check_result_history_items`: Configured for Spatie `EloquentHealthResultStore`.

### 11.3 Filesystem Paths
- `storage/app/backups/`: Custom DB (`.sql`), code (`.zip`), settings (`.json`) backups.
- `storage/app/{APP_NAME}/`: Spatie backup `.zip` files.
- `storage/app/backup-temp/`: Spatie temp directory.
- `storage/app/public/settings/`: Uploaded college logos.
- `storage/app/scheduler-heartbeat.txt`: Updated every 15 min by scheduler.
- `storage/logs/`: `scheduler.log`, `laravel.log`, `database-backups.log`, `full-backups.log`, `backup-health.log`, `urgent-reminders.log`, `daily-summary-webhook.log`, etc.

---

## 12. Edge Cases

1. **Duplicate Helper Function Definitions:** Both `app/Helpers/helpers.php` and `app/Helpers/settings.php` define `setting()`, `settings()`, `update_setting()`, `clear_settings_cache()`, `settings_table_available()`. Because `helpers.php` is listed first in `composer.json`, `settings.php`'s versions are dead code.
2. **3-Argument `setting()` Calls:** `ApplyDynamicSettings`, `BackupHealthCheck`, `BackupSettings`, and `RunHealthCheck` call `setting('key', false, 'bool')`, but `setting($key, $default = null)` only accepts 2 arguments — the 3rd `'bool'` argument is silently ignored.
3. **Export vs. Import Format Mismatch:** `SettingController::export()` outputs `{exported_at, app_version, export_version: "2.0", settings: {key: {value, group, ...}}}`, whereas `SettingController::import()` loops directly over the decoded root JSON (`foreach ($settings as $key => $value)`) and saves `$value` directly, corrupting imports made from its own exports.
4. **Restore Settings Format Mismatch:** `BackupController::createSettingsBackup()` writes an array of row objects (`Setting::export(null, false)`), whereas `BackupController::restoreSettings()` iterates `foreach ($settings as $key => $value)` calling `Setting::set($key, $value)` — numeric index keys (`0`, `1`, ...) would be inserted as setting keys.
5. **Path Traversal Risk on Backup Download/Delete/Restore:** `BackupController::download($fileName)`, `destroy($id)`, `restoreSettings()`, `uploadToGoogleDrive()`, and `BackupService::restoreDatabaseBackup($filename)` concatenate user input directly onto `storage_path("app/backups/{$filename}")` without `basename()` validation.
6. **Stale `app_dynamic_settings` Cache:** `Setting::clearCache()` does not forget `app_dynamic_settings`, so model-level edits can take up to 60 minutes to reflect in runtime config.
7. **Google Drive Large File OOM:** `BackupService::uploadToGoogleDrive()` loads the full backup file into PHP memory with `file_get_contents()`.
8. **Invalid `mail_password` in `testEmail()`:** `SettingController::testEmail()` uses `Setting::pluck('value', 'key')` (which still triggers accessor decryption on models, or if raw fails returns `null`), and `SettingController::update()` calls `encrypt()` before saving with `is_encrypted => true`.
9. **Wrong `setting()` Call in `CollegeBackupCommand`:** Calls `setting(['last_backup_'.$type => ...])` passing an array as the `$key` parameter (which does not save anything and fails silently).
10. **`backup_settings()` Missing `use Illuminate\Support\Facades\DB`:** In `app/Helpers/settings.php`, `restore_settings()` calls `DB::beginTransaction()` / `DB::commit()` / `DB::rollBack()` without importing `DB` (relies on global class alias).
11. **`assetLinks()` Uses `env()` Directly:** Returns empty `sha256_cert_fingerprints` in production when `php artisan config:cache` is active.
12. **`SettingController::getLastBackupInfo()` Wrong Path:** Scans `base_path('storage/backups')` instead of `storage_path('app/backups')`.
13. **`StaffSystemAdminController` Returns Raw Web Responses:** Several API v1 staff methods delegate directly to `SettingController` / `SystemHealthController` methods that return Laravel `JsonResponse` or Blade/Redirect responses rather than the `{success, data, error, meta}` `ApiResponse` envelope.
14. **Duplicate Route Registration:** `Route::get('/staff-app', ...)` is declared twice in `routes/web.php` (lines 177–178).

---

## 13. Existing Functionality Verification

### Feature Checklist
- [x] Tabbed settings CRUD with 12 groups (`general`, `college`, `academic`, `financial`, `email`, `attendance`, `sms`, `security`, `api`, `facebook_leads`, `backup`, `mobile_apps`)
- [x] Settings encryption/decryption & password placeholder handling
- [x] College logo resize via GD (max 150px height PNG)
- [x] Settings JSON export & import (UI + API + CLI)
- [x] Maintenance mode toggle, cache clear, DB optimize, seed/reset defaults
- [x] System info page & SMTP test email
- [x] Global `ApplyDynamicSettings`, `TrustProxies`, and web `CsrfDebugMiddleware`
- [x] Database, code, and settings backup creation (manual + scheduled)
- [x] `spatie/laravel-backup` config & weekly `backup:run` schedule
- [x] Google Drive OAuth 2.0 auth, callback, token refresh, upload, list, delete
- [x] Backup cleanup/retention & diagnostic commands (`backup:diagnose`, `backup:health-check`, `backup:monitor`)
- [x] System health endpoints & commands (`system/health`, `system:health-check`, `health:check`, `cron:health-check`)
- [x] Spatie Laravel Health checks registered in `AppServiceProvider`
- [x] Daily log rotation (>50 MB) & manual `logs:prune` command
- [x] Public `/privacy`, `/delete-account` (OTP flow), `/.well-known/assetlinks.json`
- [x] Authenticated `/staff-app` APK download page

### Discrepancies & Gaps Found
1. **Security — Hardcoded Default Token:** `facebook_lead_webhook_token` has a literal default secret string in `SettingController::getSettingGroups()`.
2. **Security — Path Traversal in Backup Controller/Service:** `filename`/`id` parameters are not sanitized with `basename()` in download/delete/restore/upload handlers.
3. **Security — Unconfigured `config/log-viewer.php` & Missing Auth Gate:** `opcodesio/log-viewer` is installed with no published config or `LogViewer::auth()` callback in `app/Providers/`.
4. **Security — `CsrfDebugMiddleware` Active in Web Group:** Registered in `app/Http/Kernel.php` despite its docblock saying to remove it after root-cause confirmation; logs session IDs, cookies, and token prefixes on every state-changing web request.
5. **Broken Flows — Export/Import & Settings Backup/Restore Format Mismatches:** `SettingController::import()` and `BackupController::restoreSettings()` expect flat `{key: value}` maps, incompatible with the formats produced by `export()` and `createSettingsBackup()`.
6. **Bug — Duplicate/Dead Migrations & Helpers:** Duplicate `create_settings_table` and `update_settings_value_column_type` migrations, empty `add_biometric_fields_to_settings_table`, and duplicate helper functions shadowed between `helpers.php` and `settings.php`.
7. **Bug — `BackupController::createSettingsBackup()` Missing `Carbon` Import:** Uses `Carbon::now()` without `use Carbon\Carbon;` in `BackupController.php` (throws fatal `Class not found` unless aliased globally).
8. **Bug — `BackupService::createPHPDatabaseBackup()` Missing `DB` Import:** Uses `DB::connection()` without `use Illuminate\Support\Facades\DB;` in `BackupService.php`.
9. **Incomplete Notifications:** Email sending in `BackupMonitorCommand::sendNotifications()`, `CollegeBackupCommand::sendNotification()`, and `RunHealthCheck::handle()` is commented out or stubbed; `config/health.php` still uses `your@example.com`.
10. **Schedule Comment Drift:** `routes/console.php` docblock lists `01:00`/`01:30`/`02:00`/`02:30`, whereas actual schedules are missing (settings) or `11:00`/`11:30` (DB backup/upload).
11. **Missing API v1 Backup Endpoints & Non-Envelope Responses:** `routes/api_v1_staff.php` exposes no `/backups/*` routes, and `StaffSystemAdminController` returns raw web/redirect responses instead of `ApiResponse` envelopes for delegated methods.
12. **Activity Log Leakage:** `Setting::getActivitylogOptions()` logs `value` for all settings (including encrypted/sensitive fields) in `activity_log`.
13. **Horizon Locked Out in Production:** `HorizonServiceProvider::gate()` defines `viewHorizon` with an empty email allowlist (`[]`), blocking all users from `/horizon` in non-local environments, and notification routing hooks are commented out.
14. **Unreachable Command Registration in `SettingsServiceProvider`:** `boot()` returns early when `runningInConsole() && ! runningUnitTests()`, so the later `if ($this->app->runningInConsole()) { $this->commands([BackupSettings::class]); }` block never executes during normal Artisan CLI runs. `SettingsServiceProvider::loadSettings()` also overlaps with `ApplyDynamicSettings` middleware on `app.*` and `mail.mailers.smtp.*` runtime overrides.
15. **`DeferredPackagesServiceProvider` Narrow `provides()` List:** Only 4 Spatie backup command bindings (`run`, `clean`, `list`, `monitor`) plus `dompdf*` and `excel` are listed; other bindings provided by those 3 packages will not trigger deferred loading on their own.
