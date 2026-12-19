# Module 05: Attendance & Biometric — Micro-Level Functional Specification

> **Repository:** UVCHM College ERP (Laravel 11, PHP 8.2+)  
> **Scope:** Student & faculty attendance tracking, eTimeOffice biometric integration (webhook + API polling), biometric code mapping, attendance caching & analytics, holiday/internship handling, reports/exports, scheduled alerts, and v1 mobile APIs.  
> **Grounded in:** Actual source code inspected across `routes/`, `app/Http/Controllers/`, `app/Services/`, `app/Traits/Attendance/`, `app/Models/`, `app/Mail/`, `app/Events/`, `app/Imports/`, `app/Exports/`, `app/Console/Commands/`, `config/attendance.php`, and `database/migrations/`.

---

## 1. Module Overview

Module 05 manages end-to-end attendance operations for both **students** and **faculty/staff**:

- **Student Attendance:** Daily batch-wise marking, single-student calendar marking, bulk month-wise marking, Excel/CSV import, faculty class-session marking, biometric auto-marking via eTimeOffice, internship-aware absence suppression, and summary reporting.
- **Faculty Attendance:** Biometric punch-pairing (check-in / check-out), dynamic shift-length half-day calculation, custom per-faculty timings, automatic low-login holiday detection (`< 2` unique faculty logins = Holiday), approved leave integration (`excused`), real-time checked-in monitoring, leaderboard, and summary/monthly email reports.
- **Biometric Integration (eTimeOffice):** Both push (webhook) and pull (REST API via `DownloadPunchData` / `DownloadLastPunchData`) ingestion, plus automated code mapping and bulk import/export for unmapped students and faculty.
- **Alerting & Webhooks:** Daily absent webhooks + parent push alerts, low-attendance alerts, mentee 3-day absent streak alerts, faculty missing-attendance alerts, and scheduled morning/evening/monthly faculty summary emails.
- **Analytics & Caching:** `AttendanceCache` table for pre-computed percentages, punctuality, trends, and consecutive absences; `AnalyticsService` for batch comparisons, trend series, biometric scan stats, and live feed metrics.

---

## 2. Features & Sub-Features

| # | Feature | Sub-Features |
|---|---------|--------------|
| 2.1 | **Daily Student Attendance (Admin)** | Date/batch/type filter index, day stats (with internship count), batch create/store (`updateOrCreate`), batch students AJAX, student month lookup, student bulk store |
| 2.2 | **Single Student Attendance Calendar** | Student search (name/enrollment or batch_id), monthly calendar grid with Sunday/holiday/low-attendance-holiday resolution, bulk save per student |
| 2.3 | **Faculty Class Attendance** | Timetable-scoped class attendance form (`create`), batch submit (`store`), bulk update own records (`bulkUpdate`), low-attendance & 3-day consecutive absence admin alerts |
| 2.4 | **Faculty Biometric Attendance Dashboard** | Date range presets (`today`, `yesterday`, `this_week`, `last_week`, `this_month`, `last_month`, `custom`), department/status/search filters, real-time checked-in list, leaderboard, Excel/CSV export |
| 2.5 | **Attendance Import & Export** | Sample XLSX download, CSV/XLS/XLSX import (`AttendancesImport`), today export, custom export (CSV/Excel/PDF), sync logs export, student & faculty summary exports |
| 2.6 | **Attendance Reports** | Student attendance summary report (monthly breakdown, dynamic internship streak detection, distribution buckets, sorting, pagination, Excel export); Faculty attendance summary report (monthly breakdown, single-day view, excused exclusion, Excel export) |
| 2.7 | **Attendance Settings & eTimeOffice Config** | Separate student/faculty timing cutoffs, grace period, weekend toggle, eTimeOffice API credentials/URL/frequency, connection test, auth-format test, data-format test, config validation, setup recommendations |
| 2.8 | **Biometric Ingestion (Webhook & Pull)** | Primary eTimeOffice webhook (`/api/etimeoffice/webhook`, `/attendance`, `/punch-data`), legacy webhook (`/api/biometric/webhook`), deprecated realtime endpoint (`410 Gone`), manual/scheduled API pull (`DownloadPunchData` / `DownloadLastPunchData`), sync history & status |
| 2.9 | **Biometric Code Mapping** | Student & faculty mapping pages, auto-generation via `UnifiedIdentifierService`, bulk update with collision checks, unmapped export, Excel/CSV import, sample download |
| 2.10 | **Parent Contacts & Notification Logs** | Encrypted `primary_phone` with HMAC-SHA256 `primary_phone_hash`, channel preferences (`sms`, `whatsapp`, `email`, `call`), auto-blocking on delivery failures, notification cost/retry tracking |
| 2.11 | **Alerts & Scheduled Summaries** | Daily absent webhook + parent alert, low-attendance alert, mentee 3-day streak alert, faculty missing-attendance alert, faculty morning/evening/monthly summary emails, historical holiday backfill |
| 2.12 | **Attendance APIs (Legacy & V1 Mobile)** | Legacy `/api/attendance/*` endpoints, student/parent `/api/v1/attendance*` endpoints, staff `/api/v1/staff/*` admin/settings/report/mapping proxy endpoints |

---

## 3. Functional Logic

### 3.1 Web Admin Routes (`routes/web.php`)

| Route / Pattern | HTTP | Controller::Method | Notes |
|-----------------|------|--------------------|-------|
| `attendance/single` | GET | `Admin\Attendance\SingleAttendanceController::index` | View `admin.attendance.single.index` |
| `attendance/single/students` | GET | `SingleAttendanceController::getStudents` | Search by `search` or filter by `batch_id`, max 20 active students |
| `attendance/single/calendar` | GET | `SingleAttendanceController::getCalendar` | Renders monthly calendar view with explicit/low-attendance holiday logic |
| `attendance/single/store` | POST | `SingleAttendanceController::store` | Transactional `updateOrCreate` on `(student_id, attendance_date)` |
| `attendance/leaderboard` | GET | `Admin\AttendanceSettingsController::getAttendanceLeaderboard` | Middleware: `permission:view attendance\|manage attendance` |
| `students/{student}/attendance-data` | GET | `StudentController::getAttendanceData` | Student profile attendance tab data |
| `students/{student}/attendance-export/{format}` | POST | `StudentController::exportAttendanceData` | Student profile attendance export |
| `students/biometric-mapping` (+ `/export`, `/import`, `/sample`, `/bulk`, `/auto-generate`) | GET/POST | `StudentController::*` | Uses `BiometricMappingService` |
| `faculty/biometric-mapping` (+ `/export`, `/import`, `/sample`, `/bulk`, `/auto-generate`) | GET/POST | `FacultyController::*` | Uses `FacultyBiometricMappingService` |
| `reports/attendance` (+ `/export`) | GET | `Admin\AttendanceReportController::index` / `export` | Returns Blade or JSON `{html, stats}` on AJAX; exports `StudentAttendanceSummaryExport` |
| `reports/faculty-attendance` (+ `/export`) | GET | `Admin\FacultyAttendanceReportController::index` / `export` | Returns Blade or JSON `{html, stats}` on AJAX; exports `FacultyAttendanceSummaryExport` |
| `admin/attendance/dashboard/absent-students` | GET | `AttendanceSettingsController::getAbsentStudentsAjax` | Live dashboard absent list |
| `admin/attendance/dashboard/recent-activity` | GET | `AttendanceSettingsController::getRecentActivityAjax` | Live dashboard activity |
| `admin/attendance/dashboard/stats` | GET | `AttendanceSettingsController::getTodayStatsAjax` | Live dashboard today stats |
| `admin/attendance/dashboard/mark-present` | POST | `AttendanceSettingsController::markStudentPresent` | Quick single mark present |
| `admin/attendance/dashboard/bulk-mark-present` | POST | `AttendanceSettingsController::bulkMarkPresent` | Quick bulk mark present |
| `daily-attendance` (`index`, `create`, `store`, `show`, `edit`, `update`, `destroy`) | GET/POST/PUT/DELETE | `Admin\DailyAttendanceController::*` | Middleware: `permission:manage attendance` (**Note:** `edit`, `update`, `destroy` are routed but missing from controller!) |
| `daily-attendance/batches/{batch}/students` | GET | `DailyAttendanceController::getBatchStudents` | Active students in batch (JSON) |
| `daily-attendance/student-month/{student}` | GET | `DailyAttendanceController::getStudentMonthAttendance` | Monthly records keyed by `attendance_date` |
| `daily-attendance/student-bulk-store` | POST | `DailyAttendanceController::storeStudentBulkAttendance` | Bulk `updateOrCreate` for one student across multiple dates |
| `attendance/dashboard`, `/dashboard/today`, `/dashboard/weekly` | GET | `AttendanceSettingsController::dashboard` / `getTodayDashboard` / `getWeeklyStats` | Dashboard views and stats |
| `attendance/import` (`show`, `store`, `downloadSample`) | GET/POST | `Admin\AttendanceImportController::*` | Excel/CSV bulk import |
| `attendance/export/today` | GET | `AttendanceSettingsController::exportTodayAttendance` | Middleware: `permission:export attendance` |
| `attendance/test-rules` | POST | `AttendanceSettingsController::testRules` | Test timing rule evaluation |
| `attendance/settings/test-sync`, `trigger-sync` | POST | `AttendanceSettingsController::testSync` / `triggerManualSync` | Sync testing & manual trigger |
| `attendance/settings`, `settings/update` | GET/POST | `AttendanceSettingsController::index` / `update` | Timing rules management |
| `attendance/settings/etimeoffice/*` | GET/POST | `AttendanceSettingsController::*` | Full eTimeOffice CRUD, test connection/auth/format, validate config, recommendations, pull-data, sync, sync-status, sync-history, stats, export (`today`, `custom`, `sync-logs`) |
| `admin/test-direct-sync` | GET | `AttendanceSettingsController::testDirectSync` | Debug route |
| `admin/faculty-attendance` (`index`, `export/{format}`) | GET | `Admin\FacultyAttendanceController::index` / `export` | Faculty attendance dashboard & XLSX/CSV export |
| `data/attendance` (student portal) | GET | `StudentPortalController::getAttendanceData` | Student self-view |

### 3.2 API Routes (`routes/api.php`, `routes/api_v1.php`, `routes/api_v1_staff.php`)

**Biometric Webhooks (`routes/api.php`, unauthenticated):**
- `POST /api/etimeoffice/webhook` (`api.etimeoffice.webhook`) → `Api\BiometricWebhookController::handleETimeOffice`
- `POST /api/etimeoffice/attendance` (`api.etimeoffice.attendance`) → `BiometricWebhookController::handleETimeOffice`
- `POST /api/etimeoffice/punch-data` (`api.etimeoffice.punch-data`) → `BiometricWebhookController::handleETimeOffice`
- `POST /api/biometric/webhook` (`api.biometric.webhook.legacy`) → `BiometricWebhookController::handleBiometric` (redirects to `handleETimeOffice`)
- `POST /api/biometric/realtime` (`api.biometric.realtime.deprecated`) → `BiometricWebhookController::handleRealtime` (returns `410 Gone`)

**Legacy Attendance API (`routes/api.php`, `throttle:100,1`):**
- `GET /api/attendance/today` → `Api\AttendanceController::getTodayAttendance`
- `GET /api/attendance/student/{student}` → `Api\AttendanceController::getStudentAttendance` (Policy `view`)
- `GET /api/attendance/batch/{batch}` → `Api\AttendanceController::getBatchAttendance` (Policy `view`)
- `GET /api/attendance/realtime`, `/live-feed` → `Api\AttendanceController::getRealTimeData` / `getLiveFeed`
- `GET /api/attendance/stats/today`, `/weekly`, `/monthly` → `Api\AttendanceController::getTodayStats` / `getWeeklyStats` / `getMonthlyStats`

**V1 Student & Parent API (`routes/api_v1.php`):**
- `GET /api/v1/attendance/summary` & `GET /api/v1/parent/attendance/summary` → `Api\V1\StudentAttendanceController::summary` (`ApiResponse::ok`)
- `GET /api/v1/attendance` & `GET /api/v1/parent/attendance` → `Api\V1\StudentAttendanceController::monthly` (proxies `StudentApiController::attendance` wrapped in `ApiResponse::ok`)

**V1 Staff API (`routes/api_v1_staff.php`):**
- Under admin/general group: `/attendance*`, `/faculty-attendance*`, `/webhooks/attendance`, `/test-direct-sync`, `/notifications/attendance/settings/test-auth-formats` → `StaffAttendanceAdminController` & `StaffAttendanceSettingsController`
- Under `permission:manage attendance`: `/attendance/import*`, `/attendance/settings/test-sync`, `/attendance/settings/trigger-sync`, `/daily-attendance*` (`index`, `store`, `batch-students`, `show`, `bulk-store`, `student-month`, `update`, `destroy`)
- Under `permission:view attendance`: `/attendance/single*` (`index`, `calendar`, `store`, `students`)
- `permission:view attendance|manage attendance`: `/attendance/leaderboard`
- `permission:manage reports`: `/reports/attendance*`, `/reports/faculty-attendance*`
- Plus `/faculty/biometric-mapping*` (`StaffHrPayrollController`), `/students/biometric-mapping*` & `/students/{student}/attendance-*` (`StaffStudentController`)

### 3.3 Core Service Methods

- **`App\Services\Attendance\AttendanceService`**: `getStudentAttendance()`, `getBatchAttendance()`, `calculateStudentStats()`, `getAbsentStudentsForDate()` (excludes unrecorded/unsynced batches & active internship batches), `bulkUpdateBiometricCodes()`, `autoGenerateBiometricCodes()`, `getLowAttendanceStudents()`.
- **`App\Services\Attendance\FacultyAttendanceService`**: `recordPunch()`, `determineStatus()`, `getUniqueLoginsCount()`, `isWorkingDay()`, `checkAndMarkHoliday()`, `cleanupHolidayIfWorkingDay()`, `updateHistoricalHolidays()`.
- **`App\Services\Attendance\AnalyticsService`**: `getDashboardAnalytics()`, `getTrendAnalysis()`, `getBatchPerformance()`, `getLowAttendanceStudents()`, `getBiometricStats()`, `getRealTimeData()`.
- **`App\Services\Attendance\ValidationService`**: `validateAttendanceData()`, `validateBusinessRules()`, `validateImportData()`.
- **`App\Services\Attendance\NotificationService`**: `send()`, `sendAttendanceNotification()`, `sendParentNotification()`, `sendDailySummary()`.
- **`App\Services\ETimeOfficeService`**: `testConnection()`, `fetchPunchData()`, `fetchIncrementalData()`, `processPunchData()` (handles both students and faculty), `validateConfiguration()`.
- **`App\Services\ETimeOfficeApiPuller`**: `pullAttendanceData()`, `processAttendanceRecords()` (students only), `testConnection()`.
- **`App\Services\BiometricMappingService` & `FacultyBiometricMappingService`**: `getMappingStats()`, `assignBiometricCode()`, `autoGenerateAllCodes()`, `bulkUpdateCodes()`, `generateBiometricCode()`, `exportUnmapped*()`, `importBiometricMappings()`.

### 3.4 Attendance Traits (`app/Traits/Attendance/`)

All four traits operate on `App\Models\Attendance\Attendance` (and `HandlesNotifications` uses `App\Services\Attendance\NotificationService`, distinct from the top-level `App\Services\NotificationService` used by console alerts):

- **`CalculatesMetrics`**: `calculateAttendancePercentage()` (`present`/`late`/`excused` ÷ total), `calculatePunctualityPercentage()` (`present`/`excused` ÷ total), `calculateConsecutiveAbsences()`, `calculateMonthlyTrends()` (`Y-m`, punctuality = `(present - late) / total`), `calculateWeeklyPatterns()` (Mon=1…Sun=7), `calculateRiskLevel()` (`critical`: `< 50%` or `>= 7` consecutive absents; `high`: `< 70%` or `>= 5`; `medium`: `< 85%` or `>= 3`; else `low`), `calculatePerformanceLevel()` (`>= 95` `excellent`, `>= 85` `good`, `>= 75` `satisfactory`, `>= 60` `needs_improvement`, else `critical`), `calculateAttendanceStreak()`, `calculateDailyStats()` (punctuality = `present` only, excluding `excused`), `calculateBatchComparison()`, `calculateImprovementMetrics()` (`improving`/`declining`/`stable`), `calculateSubjectWiseMetrics()`, `calculateLatePatterns()` (`status = late` & `late_minutes > 0`).
- **`HandlesNotifications`**: `sendAttendanceNotification()` (`notify_parents` default `true`, `notify_faculty` default `false`, `notify_admins` default `true` only when `absent` with `>= 3` consecutive absents), `sendBulkNotifications()`, `sendParentNotification()` (via `ParentContact::getNotificationContactsForStudent()` & `getPreferredChannels()`, logs to `NotificationLog` and updates contact success/failure counters), `sendFacultyNotification()` (notifies marking faculty, `assignedBatches`, and `subjects` teachers), `sendAdminNotification()` (roles `['super-admin', 'college-admin']`, priority `high`), `sendLowAttendanceWarning()` (reads `config('attendance.minimum_percentage', 75)`). Notification types: `absence_alert` (`warning`), `late_arrival` (`info`), `attendance_marked` (`success`), `low_attendance_warning` (`warning`), `attendance_update` (`info`).
- **`ManagesAttendance`**: Transactional CRUD with `AttendanceEvent` broadcasts — `markAttendance()` (`created`/`updated`), `bulkMarkAttendance()` (`validateSingleRecord()`, skips duplicates unless `allow_update`, emits `bulk_processed`), `updateAttendance()`, `deleteAttendance()`, `bulkDeleteAttendance()` (`bulk_deleted`), `transferAttendanceToBatch()` (date-filtered `batch_id` move, emits `batch_transferred`).
- **`ValidatesData`**: `validateAttendanceData()` (validates `student_id`, `batch_id`, `subject_id?`, `faculty_id?`, `attendance_date` `before_or_equal:today`, `status` in `present,absent,late,excused`, `notes` max 500, `late_minutes` 0–1440, `biometric_log_id?`, `location?`, `device_id?`, then runs `validateBusinessRules()`), `validateBulkData()` (plus `validateNoDuplicatesInBulk()` against payload & DB), `validateImportData()` (resolves `enrollment_number` → `student_id` & `batch_id`), `validateAttendancePermissions()` (`super-admin`, `college-admin`, `faculty` assigned to batch/subject, or `'manage attendance'`), `validateAttendanceDateConstraints()` (future, `max_past_days`, weekend, `holidays`), `validateStatusTransition()` (all pairwise transitions allowed; enforces `edit_time_limit_hours` unless `admin_override`), `validateBatchStudentCompatibility()` (active student/batch & matching `batch_id`), `validateLateArrival()` (requires `late_minutes > 0` and `<= max_late_minutes` when `late`; forbids for non-late), `validateAttendanceQuota()` (max daily entries per student/date).

### 3.5 Key Console Commands & Mailables

- **`PullETimeOfficeData` (`etimeoffice:pull`)**: Options `--hours=2`, `--from=`, `--to=`, `--empcode=ALL`, `--test`. Instantiates `ETimeOfficeApiPuller`, pulls & processes student punches, writes `Setting` key `etimeoffice_last_sync`, reports today's count via `App\Models\Attendance`.
- **`SyncETimeOfficeData` (`etimeoffice:sync`)**: Options `--mode=incremental|today|yesterday|range`, `--from=`, `--to=`, `--empcode=ALL`, `--test`. Checks `etimeoffice_corporate_id`/`username`/`password`, runs `ETimeOfficeService::testConnection()` & `processPunchData()`, writes `Setting` key `etimeoffice_last_sync_time`.
- **`SendFacultyAttendanceMissingAlerts` (`attendance:faculty-missing-alerts`)**: Uses `Asia/Kolkata`, finds today's `Timetable` rows 15–60 min after `TimeSlot.end_time` with no `App\Models\Attendance` for `(batch_id, today, subject_id?)`, deduplicates via `Cache::add("faculty_missing_att:{$tt->id}:{$today}", 1, endOfDay)`, notifies via `App\Services\NotificationService::notify(..., 'attendance_not_marked', ..., 'faculty')`.
- **`SendFacultyMonthlyAttendanceSummary` (`attendance:faculty-summary-monthly {--month=}`)**: Processes active users with roles `['staff', 'faculty']` for `--month` (`previous`/`last`/`Y-m`/current). Excludes Sundays, explicit `Holiday` rows, `< 2` unique faculty login days (for past dates), and dates before `created_at` or first biometric punch. Computes status counts, `tracked_hours` (DB `working_hours`), and `actual_hours` (`check_out_time - check_in_time`). Emails `FacultyMonthlyAttendanceSummaryMail` to `super-admin` + `config('mail.faculty_report_emails')` (fallback: `config('mail.from.address')`).
- **`SendMenteeAbsentStreakAlerts` (`mentors:absent-streak-alerts`)**: Uses `Asia/Kolkata`, checks active students with `mentor_id`; if last 3 `App\Models\Attendance` records ordered by `attendance_date desc` are all `'absent'`, deduplicates via `Cache::add("mentee_absent_3d:{$student->id}:{$today}", 1, endOfDay)` and notifies mentor via `App\Services\NotificationService::notify(..., 'mentee_absent_streak', ..., 'faculty')`.
- **`UpdateFacultyAttendanceHolidays` (`attendance:update-faculty-holidays {--from=} {--to=}`)**: Defaults to start of current month → today; delegates to `FacultyAttendanceService::updateHistoricalHolidays()` and prints summary table.
- **`FacultyAttendanceSummaryMail`**: Legacy `build()` mailable (`$type`: `'morning'` or `'evening'`, `$attendanceData`, `$dateStr`). Subjects: `"UVCHM Faculty Attendance Morning Summary - {$dateStr}"` (`emails.faculty.attendance_summary_morning`) and `"UVCHM Faculty Checkout Summary - {$dateStr}"` (`emails.faculty.attendance_summary_evening`).
- **`FacultyMonthlyAttendanceSummaryMail`**: Modern `envelope()`/`content()`/`attachments()` mailable (`array $attendanceData`, `string $monthName`). Subject: `"UVCHM Faculty Monthly Attendance Summary - {$monthName}"`, view `emails.faculty.attendance_summary_monthly`, no attachments.

---

## 4. Business Logic

### 4.1 Status Definitions & Present Values
- **Student `Attendance` statuses:** `present`, `absent`, `late`, `excused` (and `holiday` accepted by `SingleAttendanceController::store`; `half_day` accepted only by `StaffAttendanceAdminController::dailyUpdate`).
  - `Attendance::calculateAttendancePercentage()` counts `['present', 'late']` over total records.
  - `AttendanceService::calculateStudentStats()` counts `['present', 'late', 'excused']` over total records.
  - `AttendanceReportController::calculateStudentStats()` counts `present + late` over `present + late + absent + excused`.
  - `StudentAttendanceController::summary()` counts `['present', 'late']` over total records.
- **Faculty `FacultyAttendance` statuses:** `present`, `absent`, `late`, `half_day`, `excused`, `holiday`.
  - `present_value` accessor: `absent`/`excused`/`holiday` = `0.0`; `half_day` = `0.5`; missing `check_out_time` = `1.0` if today, else `0.5`; otherwise `1.0`.
  - `FacultyAttendanceReportController`: excludes `excused` from denominator; formula `(present + late + 0.5 * half_day) / (present + late + half_day + absent) * 100`.

### 4.2 Biometric Punch Pairing (Faculty — `FacultyAttendanceService::recordPunch`)
1. **Dynamic Shift Calculation:** Fetches `attendance_faculty_college_start_time` (default `09:00:00`), `attendance_faculty_present_cutoff_time` (`10:30:00`), `attendance_faculty_late_cutoff_time` (`11:00:00`), and `attendance_college_end_time` (`17:00:00`). If faculty has `custom_check_in_time`, offsets for present/late cutoffs are preserved relative to global start. `halfDayThreshold = max(2.0, expectedHours / 2)`.
2. **First Punch of the Day:**
   - Explicit `out` → creates record with `check_out_time` only, `status = 'absent'`, note `'Missing Check-in'`.
   - `in` / `auto` → evaluates `determineStatus()`: `< start` = `present` (Early arrival); `<= present_cutoff` = `present`; `<= late_cutoff` = `late` (`late_minutes` computed vs `college_start_time`); `> late_cutoff` = `half_day`.
3. **Double-Punch Protection:** Ignores any punch within **300 seconds (5 minutes)** of existing `check_in_time` or `check_out_time`.
4. **Direction Resolution (`AUTO`):** If no existing check-in → treat as IN. Otherwise, if punch > existing check-in AND (`punch >= shiftMidpoint` OR `minutesSinceCheckIn > 60`) → treat as OUT; else treat as IN (ignored if later than existing check-in). If punch < existing check-in → treat as IN (updates check-in earlier).
5. **Working Hours & Final Status:** On OUT, `working_hours = round(diffInMinutes / 60, 2)`. If original check-in was `absent` → stays `absent`; if `workingHours < halfDayThreshold` → `half_day`; else original status (upgrades `half_day` → `late` if `workingHours >= expectedHours`).
6. **Holiday Auto-Cleanup:** After recording a punch, calls `cleanupHolidayIfWorkingDay()` — if unique logins `>= 2`, restores punched holiday rows and deletes empty placeholder holiday rows.

### 4.3 Student Biometric Punch Processing (Divergent Implementations!)
- **`BiometricWebhookController::handleETimeOffice`:** Uses `college_start_time` (default `09:00`) + `late_threshold_minutes` (default `15`). `<= start` = `present`, `<= start + threshold` = `late`, `> limit` = `absent`. Subsequent `OUT` or later punch updates `check_out_time`.
- **`ETimeOfficeApiPuller::determineAttendanceStatus`:** Same `college_start_time` (`09:00`) + `late_threshold_minutes` (`15`) rules; updates `check_out_time` only if `direction === 'OUT'` and later than `check_in_time`.
- **`ETimeOfficeService::processPunchData`:** Always marks students `present` (no cutoff check) and delegates faculty punches to `FacultyAttendanceService::recordPunch(..., 'AUTO', 'etimeoffice-api')`.
- **`AttendanceSettingsController::determineAttendanceStatus`:** Uses `office_start_time` (`09:00`) + `late_threshold_minutes` (`30`); marks `present`, `late`, or `present` (never `absent`).
- **`Api\AttendanceController::determineAttendanceStatus`:** Uses separate `student`/`faculty` `attendance_*` keys with defaults `09:30`/`11:00`/`11:30`/`17:00` (student) and `09:00`/`10:30`/`11:00`/`17:00` (faculty), plus weekend check (`weekend_enabled`).

### 4.4 Biometric Code Lookup Fallback
- **Student:** Exact `biometric_employee_code` → enrollment number fallback (`$code`, `UVCHM-$code`, `UV-$code`, `ENR-$code`, digits-only). Auto-populates `biometric_employee_code` on match.
- **Faculty:** `User::role('staff')` exact `biometric_employee_code` → `employee_id` fallback (`$code`, `EMP-$code`, `FAC-$code`, `STAFF-$code`, digits-only). Auto-populates on match.

### 4.5 Holiday & Internship Handling
- **Faculty Working Day vs Holiday (`< 2` Logins Rule):** A date with `< 2` unique active faculty logins (with `check_in_time`, `check_out_time`, or status in `present`/`late`/`half_day`) is treated as a `Holiday`. `checkAndMarkHoliday()` explicitly creates/updates `holiday` rows for all active faculty. `FacultyAttendanceController::getWorkingDays()` also respects `settings.working_days` (default Mon–Sat) and `holidays` table.
- **Student Low-Attendance Holiday (`< 10` Students Rule):** In `SingleAttendanceController::getCalendar` and `AttendanceReportController`, past non-Sunday, non-explicit-holiday dates with `< 10` distinct student punches are treated as effective holidays.
- **Daily Absent Batch Guard:** `AttendanceService::getAbsentStudentsForDate()` excludes batches marked `is_on_internship = 1` (after `internship_start_date`) AND excludes unrecorded/unsynced batches (`presentCount < max(3, ceil(activeCount * 0.20))` when `activeCount >= 5`, or `< 1` otherwise).
- **Dynamic Internship Streak (Report):** `AttendanceReportController` marks a batch as being on internship during any streak of `>= 10` consecutive working days where `batchPresentCount <= threshold` (`2` if batchSize > 10, `1` if > 5, else `0`).

### 4.6 Caching
- `AttendanceCache` stores pre-computed student metrics (`total_classes`, `present_classes`, `absent_classes`, `late_classes`, `excused_classes`, `attendance_percentage`, `punctuality_percentage`, `trend_direction`, `consecutive_absents`, `analytics_data`) with a **6-hour TTL** (`expires_at = now()->addHours(6)`).
- Trend direction threshold: `> +2%` = `improving`, `< -2%` = `declining`, else `stable`.
- Status buckets: `>= 90%` Excellent, `>= 80%` Good, `>= 75%` Satisfactory, `< 75%` Poor (note: `AttendanceReportController` & `FacultyAttendanceReportController` use `>= 90`, `75–89.9`, `60–74.9`, `< 60`).
- Alert deduplication uses `Cache::add()` (until `endOfDay()` in `Asia/Kolkata`) for `mentee_absent_3d:{student_id}:{date}` and `faculty_missing_att:{timetable_id}:{date}`, and `Setting` key `absent_webhook_sent_{Y-m-d}` for daily absent webhooks.

### 4.7 Scheduled Jobs & Alert Schedules (`routes/console.php`)

| Command | Schedule | Timezone / Guard | Purpose |
|---------|----------|------------------|---------|
| `etimeoffice:auto-sync --range=today` | Every minute, Mon–Sat, 09:00–18:00 | `withoutOverlapping(10)`, only when `etimeoffice_enabled === '1'` | Pulls today's punches from eTimeOffice via `AttendanceSettingsController::pullETimeOfficeData` |
| `attendance:send-daily-absent-webhook` | Every 30 minutes | `withoutOverlapping()`, `runInBackground()`, time >= `attendance_student_present_cutoff_time`, `presentCount >= 10`, once per day | Sends `attendance.daily_absent` webhooks + `StudentParentAlertService::absentToday()` |
| `attendance:faculty-summary morning` | Daily at 11:00 | Skips Sunday; skips if `< 2` faculty logins | Emails morning faculty attendance summary to `super-admin` + `mail.faculty_report_emails` |
| `attendance:faculty-summary evening` | Daily at 18:00 | Skips Sunday; skips if `< 2` faculty logins | Emails evening check-out summary |
| `attendance:faculty-summary-monthly` | Last day of month at 21:00 | — | Emails monthly faculty attendance & hours summary |
| `attendance:faculty-missing-alerts` | Every 15 minutes | `Asia/Kolkata`; 15–60 min after `TimeSlot.end_time` | Push/notification to faculty when class attendance is not marked |
| `mentors:absent-streak-alerts` | Daily at 18:30 | `Asia/Kolkata`, skips Sunday | Notifies mentor if active mentee has 3 consecutive `absent` records |
| `attendance:send-low-attendance-alerts` | **Not scheduled** (manual only) | — | Checks active students below `minimum_attendance_percentage` (default 75%) |
| `attendance:update-faculty-holidays` | **Not scheduled** (manual only) | `--from=`, `--to=` | Backfills `holiday` status for historical dates with `< 2` faculty logins |
| `etimeoffice:pull` / `etimeoffice:sync` | **Not scheduled** (manual only) | `--hours`, `--from`, `--to`, `--mode`, `--empcode`, `--test` | CLI manual pull/sync commands |

---

## 5. Options & Configurations

Stored in `settings` table (plus `config('mail.faculty_report_emails')` and `config('notifications.rates')`):

| Key | Default | Used By |
|-----|---------|---------|
| `attendance_student_college_start_time` | `09:30:00` | `AttendanceSettingsController`, `Api\AttendanceController` |
| `attendance_student_present_cutoff_time` | `11:00:00` | `AttendanceSettingsController`, `Api\AttendanceController`, `SendDailyAbsentAlerts` |
| `attendance_student_late_cutoff_time` | `11:30:00` | `AttendanceSettingsController`, `Api\AttendanceController` |
| `attendance_faculty_college_start_time` | `09:00:00` | `FacultyAttendanceService`, `AttendanceSettingsController`, `Api\AttendanceController` |
| `attendance_faculty_present_cutoff_time` | `10:30:00` | `FacultyAttendanceService`, `AttendanceSettingsController`, `Api\AttendanceController` |
| `attendance_faculty_late_cutoff_time` | `11:00:00` | `FacultyAttendanceService`, `AttendanceSettingsController`, `Api\AttendanceController` |
| `attendance_college_end_time` | `17:00:00` | `FacultyAttendanceService`, `AttendanceSettingsController`, `Api\AttendanceController` |
| `attendance_grace_period_minutes` | `10` | `AttendanceSettingsController`, `Api\AttendanceController` |
| `attendance_weekend_enabled` | `0` (`false`) | `AttendanceSettingsController`, `Api\AttendanceController` |
| `working_days` (JSON array) | `["monday",...,"saturday"]` | `FacultyAttendanceController::getWorkingDays` |
| `minimum_attendance_percentage` | `75` | `SendLowAttendanceAlerts`, `Faculty\AttendanceController` |
| `college_start_time` | `09:00` | `BiometricWebhookController`, `ETimeOfficeApiPuller` (legacy key!) |
| `office_start_time` | `09:00` | `AttendanceSettingsController::determineAttendanceStatus` (legacy key!) |
| `late_threshold_minutes` | `15` / `30` | `BiometricWebhookController` & `ETimeOfficeApiPuller` (15), `AttendanceSettingsController` (30) |
| `etimeoffice_enabled` | `false` (`'0'`) | `routes/console.php`, `ETimeOfficeAutoSync`, `AttendanceSettingsController` |
| `etimeoffice_api_url` | `https://api.etimeoffice.com/api` | `ETimeOfficeService`, `ETimeOfficeApiPuller`, `AttendanceSettingsController` |
| `etimeoffice_corporate_id` | `''` | All eTimeOffice clients |
| `etimeoffice_username` | `''` | All eTimeOffice clients |
| `etimeoffice_password` | `''` | All eTimeOffice clients |
| `etimeoffice_sync_frequency` | `15` (min 5, max 1440) | `AttendanceSettingsController` (note: scheduler runs every minute regardless!) |
| `etimeoffice_last_sync` / `_time` / `_record` | `null` | Various sync commands/services (inconsistent key names) |
| `biometric_auto_generate_codes` | `false` | `AttendanceSettingsController` |

### `config/attendance.php`

| Config Key | Env Var | Default |
|------------|---------|---------|
| `attendance.rules.grace_period_minutes` | — (hardcoded) | `10` |
| `attendance.rules.late_threshold_minutes` | — (hardcoded) | `15` |
| `attendance.import_export.max_import_size` | `ATTENDANCE_MAX_IMPORT_SIZE` | `10000` |
| `attendance.import_export.allowed_import_formats` | — (hardcoded) | `['csv', 'xlsx']` |
| `attendance.import_export.export_chunk_size` | `ATTENDANCE_EXPORT_CHUNK_SIZE` | `1000` |
| `attendance.security.edit_time_limit_hours` | `ATTENDANCE_EDIT_TIME_LIMIT` | `24` |

> **Missing keys referenced by traits:** `attendance.minimum_percentage` (`75`), `attendance.security.max_past_days` (`30`), `attendance.weekend_working_enabled` (`false`), `attendance.holidays` (`[]`), `attendance.max_late_minutes` (`120`), and `attendance.max_daily_entries` (`1`) are not defined in `config/attendance.php` and always fall back to their inline defaults.

---

## 6. User Workflows

1. **Daily Biometric Auto-Sync:** ETimeOffice hardware pushes to `/api/etimeoffice/webhook` OR scheduler runs `etimeoffice:auto-sync --range=today` every minute (Mon–Sat, 09:00–18:00) → resolves student/faculty by `biometric_employee_code` (with fallback & auto-populate) → writes `BiometricLog` (faculty webhook path) and `Attendance` / `FacultyAttendance`.
2. **Manual Daily Batch Attendance (Admin):** Admin opens `daily-attendance/create` → selects batch & date → loads students via `getBatchStudents` → submits `daily-attendance` (`store`) → `updateOrCreate` per student.
3. **Single Student Calendar Correction (Admin):** Admin searches student on `attendance/single` → loads month grid (`getCalendar`) showing existing statuses, Sundays, explicit holidays, and `< 10`-punch holidays → edits cells → submits `store` inside DB transaction.
4. **Faculty Class Marking:** Faculty opens timetable class form (`Faculty\AttendanceController::create`) → submits batch statuses (`store`) → triggers low-class-attendance (< 80% or > 5 absent), individual low-attendance, and 3-absences-in-7-days admin notifications.
5. **Bulk Excel/CSV Import:** Admin downloads sample (`attendance/import/sample`), fills rows, uploads to `attendance/import` (`store`) → `AttendancesImport` runs row validation and `updateOrCreate` per student/date.
6. **Biometric Mapping Onboarding:** Admin visits `students/biometric-mapping` or `faculty/biometric-mapping` → exports unmapped list, uses `auto-generate`, bulk edits in UI, or imports XLSX/CSV.
7. **Absent Alert Dispatch:** Every 30 min after `attendance_student_present_cutoff_time`, if `presentCount >= 10` and not yet sent today → `SendDailyAbsentAlerts` dispatches HMAC-signed `attendance.daily_absent` webhooks and triggers `StudentParentAlertService::absentToday()`.
8. **Faculty Attendance & Payroll Monitoring:** Admin views `admin/faculty-attendance` with date range/department/status filters → inspects real-time checked-in list & leaderboard → exports CSV/XLSX; `super-admin` receives 11:00, 18:00, and month-end 21:00 email summaries.

---

## 7. Input & Output

- **Webhook Input (`POST /api/etimeoffice/webhook`):** `{Empcode (required), PunchDate (required), LogDateTime?, Direction?, DeviceId?}`. Response: `{Result: 'OK'|'Error', Status, Message, Data?}` (`200`, `400`, `404`, `500`).
- **Daily Attendance Store:** `{batch_id, attendance_date|date, attendances|attendance: [{student_id, status, remarks?}]}`. Redirect or JSON `{success, message}`.
- **Single Attendance Store:** `{student_id, attendance: [{date, status (present|absent|late|excused|holiday)}]}`. JSON `{message}`.
- **Student Bulk Store:** `{student_id, batch_id, subject_id?, attendances: [{date, status, remarks?}]}`. JSON `{success, message}`.
- **eTimeOffice Pull Data:** `{date_range (enum), start_date?, end_date?, employee_codes[]?, test_mode?}`. JSON `{success, message, data: {total_records, processed_records, created_records, updated_records, skipped_records, errors, ...}}`.
- **V1 Student Attendance API:** Standard envelope `{success, data, error, meta}` via `ApiResponse::ok`.
- **Exports (10 classes in `app/Exports/`):** `AttendanceExport`, `AttendanceSampleExport`, `AttendanceTemplateExport`, `FacultyAttendanceExport`, `FacultyAttendanceSummaryExport`, `StudentAttendanceSummaryExport`, `TodayAttendanceExport`, `SyncLogsExport`, `UnmappedFacultyExport`, `UnmappedStudentsExport`.
- **Imports (3 classes in `app/Imports/`):** `AttendancesImport`, `BiometricMappingImport`, `FacultyBiometricMappingImport`.

---

## 8. Validations & Error Handling

- **ValidationService:** Validates `student_id` (exists), `batch_id` (exists & matches student), `subject_id` (nullable exists), `attendance_date` (date, not future in business rules), `status` (`present,absent,late,excused`), `check_in_time` / `check_out_time` (`H:i:s`, out > in), `notes` (max 500), and duplicate date checks.
- **Biometric Mapping:** Regex `/^[a-zA-Z0-9\-]+$/` and uniqueness across `students.biometric_employee_code` or `users.biometric_employee_code`; empty string clears code.
- **Controller Validation:** `AttendanceSettingsController::update` intentionally removed `start < present < late` ordering validation. `AttendanceImportController::store` catches `Maatwebsite\Excel\Validators\ValidationException` and concatenates row failures into flash error.
- **Error Handling Patterns:** Most controllers wrap logic in `try/catch`, log with `Log::error(...)`, and return either `ErrorHandler::handleApiException()` / `response()->json(..., 4xx/5xx)` or redirect/view with flash `error`.
- **Security Note:** `BiometricWebhookController::handleETimeOffice` logs full `$request->all()` payload and has no webhook signature/IP authentication.

---

## 9. Roles & Permissions

From `database/migrations/2025_08_03_172848_create_attendance_permissions.php`:
- Permissions created & granted to `admin` and `super-admin`:
  - `view attendance`
  - `manage attendance`
  - `take attendance`
  - `edit attendance`
  - `delete attendance`
  - `export attendance`

Route / Controller enforcement:
- `DailyAttendanceController`: `role:admin|super-admin` AND `permission:manage attendance`.
- `SingleAttendanceController` & `/api/v1/staff/attendance/single*`: `permission:view attendance`.
- `AttendanceSettingsController::index`, `testETimeOfficeConnection`, `triggerManualSync`, `testSync`: `$this->authorize('manage attendance settings')`.
- `AttendanceSettingsController` route group: `role:super-admin|admin|college-admin|staff` (sub-route `attendance/export/today` adds `permission:export attendance`).
- `AttendanceSettingsController::getAttendanceLeaderboard`: `permission:view attendance|manage attendance`.
- `FacultyAttendanceController::index` / `export`: `role:super-admin|college-admin|staff` AND `$this->authorize('view attendance')`.
- `Faculty\AttendanceController::create`: checks `$timetable->user_id === Auth::id()`; `bulkUpdate` scopes by `faculty_id = Auth::id()`.
- `Api\AttendanceController::getStudentAttendance` / `getBatchAttendance`: policy check `$user->cannot('view', $student|$batch)`.
- V1 Staff reports: `permission:manage reports`.
- `BiometricWebhookController`: **unauthenticated** (by design for device push).

---

## 10. Dependencies & Integrations

- **External Biometric System:** eTimeOffice REST API (`GET {apiUrl}/DownloadPunchData`, `GET {apiUrl}/DownloadLastPunchData`) using Basic Auth `base64("{corporateId}:{username}:{password}:true")`.
- **Internal Modules & Services:** `UnifiedIdentifierService` (biometric ID generation), `AcademicYearService`, `NotificationService` (`app/Services/NotificationService.php`), `StudentParentAlertService` (FCM/push alerts), `LeaveApplication` (approved leaves in faculty dashboard), `Holiday` model, `Batch` (`is_on_internship`, `internship_start_date`), `Timetable` / `TimeSlot` / `Subject`, `Webhook` / `WebhookCall` (outbound HMAC-SHA256 webhooks).
- **Packages:** `maatwebsite/excel` (imports/exports), `barryvdh/laravel-dompdf` (PDF export), Laravel Broadcasting (`ShouldBroadcast` events), Spatie Permission.
- **Broadcast Events (`app/Events/Attendance/`):** `AttendanceEvent` (`attendance.updates`, `attendance.{batch_id}`, `student.{student_id}`), `BiometricEvent` (`biometric.updates`, `biometric.device.{id}`, `student.{student_id}`), `AnalyticsEvent`, `NotificationEvent`.

---

## 11. Database & Data Flow

### Primary Tables
- **`attendances`:** `student_id`, `batch_id`, `subject_id`, `time_slot_id`, `faculty_id`, `attendance_date`, `status` (`enum: present, absent, late, excused`), `marked_at`, `marked_by`, `notes`, `biometric_log_id`, `late_minutes`, `location`, `device_id`, timestamps. (Later migrations simplified/added columns such as `check_in_time`.)
- **`faculty_attendances`:** `faculty_id` (FK `users`), `attendance_date`, `check_in_time`, `check_out_time`, `working_hours` (decimal 4,2), `status` (varchar 20, default `absent`), `late_minutes`, `notes`, `device_id`, `biometric_log_id`, `marked_at`, `marked_by`, timestamps. Unique `(faculty_id, attendance_date)`.
- **`biometric_logs`:** `device_id`, `device_manufacturer`, `device_location`, `employee_code`, `scan_datetime`, `scan_type` (`enum: in, out, break_in, break_out, unknown`), `raw_data` (json), `processed` (bool), `sync_status` (`enum: pending, success, failed, ignored`), `processing_notes`, `failure_reason`, `student_id`, `attendance_id`, timestamps. Composite index `duplicate_scan_check (employee_code, device_id, scan_datetime)`.
- **`biometric_devices`:** Device registry table (`2025_07_18_120414_create_biometric_devices_table.php`).
- **`attendance_caches`:** Pre-computed student stats cache (6-hour TTL).
- **`parent_contacts`:** Encrypted `primary_phone`, HMAC-SHA256 `primary_phone_hash`, `notification_preferences` (json), `contact_attempts`, `delivery_failures`, `blocked_until`, `verified_at`.
- **`etimeoffice_sync_logs` (`App\Models\ETimeOfficeSyncLog`):** `sync_type` (`manual|auto|scheduled|webhook`), `date_range_type`, `date_range_start`, `date_range_end`, `employee_codes` (json), `test_mode`, `status` (`running|success|failed|partial`), record counters, `errors` (json), timing & user audit fields. Scopes: `recent($days = 7)`, `successful()`, `failed()`. Accessors: `formatted_duration`, `success_rate`, `formatted_date_range`. Helpers: `createSyncLog()`, `completeSyncLog()`.
- **Related columns on other tables:** `students.biometric_employee_code`, `users.biometric_employee_code` (plus `custom_check_in_time`, `custom_check_out_time`), `payslips` biometric fields, `holidays` table.

### Data Flow
`Biometric Device / eTimeOffice API` → `BiometricWebhookController` or `etimeoffice:auto-sync` → `biometric_logs` (faculty webhook) + `attendances` / `faculty_attendances` → `AttendanceEvent` (broadcast) → `AttendanceReportController` / `FacultyAttendanceController` / `AttendanceCache` → `SendDailyAbsentAlerts` / `SendFacultyAttendanceSummary` / `StudentAttendanceController`.

---

## 12. Edge Cases

- **Faculty first punch is `OUT`:** Recorded with `check_out_time` only and `status = 'absent'` (`Missing Check-in`).
- **Faculty single punch (missing checkout):** `present_value` returns `1.0` for today (assumed still in campus) and `0.5` for past dates.
- **Invalid IN-after-OUT punch pair:** Clears `check_out_time` and `working_hours` on `FacultyAttendance`.
- **Double punches within 5 minutes:** Ignored in `FacultyAttendanceService::recordPunch()`.
- **Low-login faculty holiday reversal:** If a day initially marked `holiday` (`< 2` logins) receives a second punch, `cleanupHolidayIfWorkingDay()` restores punched rows and deletes placeholder holiday rows.
- **Unsynced / internship student batches:** Excluded from `SendDailyAbsentAlerts` via the `max(3, ceil(activeCount * 0.20))` presence threshold and `is_on_internship` flag.
- **Students with no historical attendance:** Excluded from absent alerts (`has('attendances')`) and ignored in `AttendanceReportController` (`is_null($firstBiometricUse)`).
- **Future dates:** Never counted as absent in student/faculty reports or calendars.
- **Custom faculty shift timings:** Offset of global `present_cutoff` and `late_cutoff` is shifted relative to `custom_check_in_time`.

---

## 13. Existing Functionality Verification

### Feature Checklist
- [x] Daily student attendance list, create, store, batch students AJAX, student month & bulk store
- [x] Single student monthly calendar with holiday/Sunday/low-attendance resolution
- [x] Faculty class-session attendance form, submit, bulk update, and admin alerts
- [x] Faculty biometric attendance dashboard, leaderboard, real-time checked-in list, CSV/XLSX export
- [x] eTimeOffice webhook (primary + legacy) and deprecated realtime endpoint (`410`)
- [x] eTimeOffice API pull/sync (`ETimeOfficeService`, `ETimeOfficeApiPuller`, `etimeoffice:auto-sync`, `:pull`, `:sync`)
- [x] Biometric code mapping (students & faculty: auto-generate, bulk update, import/export/sample)
- [x] Student & faculty summary reports with monthly breakdown and Excel export
- [x] Daily absent webhook + faculty morning/evening/monthly summary + missing attendance + mentee streak alerts
- [x] V1 Student/Parent attendance summary & monthly APIs
- [x] Attendance traits (`CalculatesMetrics`, `HandlesNotifications`, `ManagesAttendance`, `ValidatesData`), `ETimeOfficeSyncLog` model, `config/attendance.php`, and faculty summary mailables

### Discrepancies, Bugs & Gaps Found in Code
1. **Duplicate parent alert dispatches (Bug):**
   - `SendDailyAbsentAlerts.php` calls `app(StudentParentAlertService::class)->absentToday((int) $studentId)` **twice** in a row.
   - `SendLowAttendanceAlerts.php` calls `app(StudentParentAlertService::class)->lowAttendance($student)` **twice** in a row.
2. **Import vs Sample Template Mismatch (Bug):**
   - `AttendanceImportController::downloadSample()` emits headers `Date`, `Enrollment Number`, `Status` with sample value `Late`.
   - `AttendancesImport::rules()` requires `attendance_date` and `status` in `present,absent` (rejects `Late` and `Date` header).
3. **Missing Controller Methods for Routed Actions (Bug):**
   - `routes/web.php` maps `daily-attendance/{id}/edit`, `PUT daily-attendance/{id}`, and `DELETE daily-attendance/{id}` to `DailyAttendanceController@edit/update/destroy`, which do not exist on the controller.
4. **V1 Staff API Envelope Violations (Architecture Gap):**
   - `StaffAttendanceAdminController` and `StaffAttendanceSettingsController` proxy directly to web controllers returning Blade views (`view(...)`), redirects, or file downloads instead of `{success, data, error, meta}` JSON via `ApiResponse`.
   - `StaffAttendanceAdminController::dailyUpdate` validates `status` as `in:present,absent,late,half_day`, whereas `attendances` schema enum & `ValidationService` use `present,absent,late,excused` (no `half_day`).
5. **Dual `Attendance` Model Namespaces:** Both `App\Models\Attendance` and `App\Models\Attendance\Attendance` exist and are mixed across controllers/services/commands (with `AttendanceEvent` firing only from `App\Models\Attendance\Attendance`).
6. **Divergent Student Biometric Timing Logic & Setting Keys:** `BiometricWebhookController` and `ETimeOfficeApiPuller` read `college_start_time` + `late_threshold_minutes` (15, marking very late as `absent`); `ETimeOfficeService` always marks `present`; `AttendanceSettingsController::determineAttendanceStatus` reads `office_start_time` + `late_threshold_minutes` (30, never `absent`); `Api\AttendanceController` reads `attendance_student_*` keys.
7. **Inconsistent `etimeoffice_last_sync*` Keys:** Code writes/reads three different keys (`etimeoffice_last_sync`, `etimeoffice_last_sync_time`, `etimeoffice_last_sync_record`).
8. **Scheduler Frequency vs Setting:** `routes/console.php` runs `etimeoffice:auto-sync` every minute regardless of `etimeoffice_sync_frequency`.
9. **Unscheduled Commands:** `attendance:send-low-attendance-alerts` and `attendance:update-faculty-holidays` are not registered in `routes/console.php`.
10. **Unredacted Webhook Logging:** `BiometricWebhookController::handleETimeOffice` logs full `$request->all()` payloads with no webhook auth/signature verification.
11. **Hardcoded Placeholder Analytics:** `AnalyticsService::getDashboardAnalytics()` returns hardcoded overview figures (`total_students: 100, present_today: 85, absent_today: 15, attendance_percentage: 85.0`).
12. **Carbon 3 Signed Diff Bugs:**
    - `ValidatesData::validateStatusTransition()` uses `now()->diffInHours($attendance->marked_at)` — negative for past `marked_at` in Carbon 3, so `> $timeLimit` never blocks late edits.
    - `ETimeOfficeSyncLog::completeSyncLog()` uses `now()->diffInSeconds($this->started_at)` — yields negative `duration_seconds` for completed syncs.
13. **Inconsistent Metric & Validation Logic in Traits:**
    - `CalculatesMetrics::calculatePunctualityPercentage()` counts `['present', 'excused']`, whereas `calculateDailyStats()` counts `present` only (excluding `excused`).
    - `ValidatesData::validateAttendanceData()` runs `validateAttendanceQuota()` unconditionally (default `1`/day per student), blocking multi-subject entries and updates on the same day.
14. **Missing `config/attendance.php` Keys:** Traits reference `minimum_percentage`, `security.max_past_days`, `weekend_working_enabled`, `holidays`, `max_late_minutes`, and `max_daily_entries`, none of which exist in `config/attendance.php`.
15. **Faculty Role Filter Mismatch:** `SendFacultyMonthlyAttendanceSummary` includes roles `['staff', 'faculty']`, while biometric lookup (`ETimeOfficeService`, `BiometricWebhookController`) queries `User::role('staff')` only. Also, `SendFacultyMonthlyAttendanceSummary` uses `Carbon::now()`/`Carbon::today()` (app timezone) rather than explicit `'Asia/Kolkata'`.
