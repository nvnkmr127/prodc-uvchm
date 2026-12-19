# Module 13: Dashboards, Global Search, Lookups & Unified Reporting — Functional Specification

**Repo:** `prodc-uvchm` (Laravel 11 ERP)
**Scope:** Role-based web dashboards, API dashboards, dynamic widget infrastructure (partial/scaffolded), global search, staff lookup APIs, unified reports & student analytics, middleware, Artisan commands, and database tables.
**Source of Truth:** Actual codebase inspected on disk (no assumptions, no `.env` values read).

---

## 1. Module Overview

Module 13 aggregates cross-domain KPIs, financial/academic analytics, quick navigation search, dropdown reference lookups, and unified reporting across the UVCHM ERP web admin, legacy API endpoints, and the v1 Staff Mobile API (`/api/v1/staff/*`).

The module currently exists in **two overlapping layers**:
1. **Active Production Layer:** Direct Eloquent/DB aggregation inside `Admin\DashboardController`, `Faculty\DashboardController`, `Student\DashboardController`, `Api\CollegeAdminDashboardController`, `Api\DashboardController`, `Api\V1\StaffDashboardController`, `Admin\GlobalSearchController`, `GlobalSearchService`, `StaffLookupController`, and `StaffReportsAnalyticsController`.
2. **Legacy / Partially Scaffolded Dynamic Dashboard Builder:** `Dashboard`, `UserDashboardPreference`, `dashboard_templates`, `DashboardService`, `DashboardDataService`, `DashboardPermissionService`, `WidgetService`, 6 dashboard middleware classes, and 3 `dashboard:*` Artisan commands. Three referenced models (`Widget`, `DashboardWidget`, `WidgetCategory`) do **not** exist in `app/Models/`.

---

## 2. Features & Sub-Features

| Feature Area | Sub-Features | Primary Layer |
|---|---|---|
| **Role-Based Web Dashboards** | Super Admin, College Admin, Accountant, Faculty, Staff, Student dashboards; academic-year-aware caching; birthday widget; enquiry & HR/inventory KPI cards; payment trends | Web (`routes/web.php`) |
| **Faculty Web Portal Dashboard** | Today's schedule, weekly schedule, attendance completion summary, student performance (<75% low performers), upcoming classes, pending attendance tasks & priority level | Web (`faculty.dashboard.main`) |
| **Student Web Portal Dashboard** | Attendance summary + 4-week trend, component-based fee summary, academic summary, today's schedule, upcoming events, notifications, academic progress view | Web (`student.dashboard.main`) |
| **College Admin Dashboard API** | Dashboard payload, my payment data with period-over-period comparison, my activities, attendance chart (daily/weekly/monthly), payment modes, academic metrics, enrollment trends, server time | Web-API & `routes/api.php` & `api_v1_staff.php` |
| **Staff Mobile Dashboard API (v1)** | Unified role dashboard, stats, attendance data, my activities, my payment data, academic metrics, enrollment trends, college-admin view, payment modes, client perf metrics ingestion | API v1 (`/api/v1/staff/*`) |
| **Dynamic Widget Infrastructure** | DB-backed dashboards (`dashboards`), user preferences (`user_dashboard_preferences`), templates (`dashboard_templates`), widget permission checking, widget sync & health Artisan commands | Scaffolded / Partial |
| **Global Search** | Ctrl+K web search across Students, Batches, Courses, Faculty (max 15 sorted by priority); API/v1 search across Students & Courses via `GlobalSearchService` | Web + API + API v1 |
| **Staff Lookup API** | Cached, permission-gated reference dropdown loader for 14 entity types (courses, batches, subjects, terms, classrooms, time_slots, leave_types, academic_years, fee_categories, expense_categories, salary_components, asset_categories, roles, users) | API v1 (`/api/v1/staff/lookups`) |
| **Unified Reports & Analytics** | Attendance, faculty attendance, financial, assets, admissions, referrals (with commission mark-paid / bulk pay), age, address (+ export), students (+ export), certificates (+ status update), student analytics (overview, engagement, lifecycle) | Web + API v1 |
| **Client Telemetry** | Ingestion of frontend navigation timings and `widget-render` durations to the daily `dashboard` log channel | Web-API + API v1 |

---

## 3. Functional Logic (Routes, Controllers & Services)

### 3.1 Web Routes (`routes/web.php`)
| Method | URI | Name | Handler | Middleware |
|---|---|---|---|---|
| `GET` | `/dashboard` | `dashboard` | `Admin\DashboardController@index` | `auth`, `verified` |
| `GET` | `/admin/dashboard` | `admin.dashboard` | `Admin\DashboardController@index` | `auth`, `permission:view backend` |
| `GET` | `/admin/dashboard/college-admin` | `admin.dashboard.college-admin` | `Api\CollegeAdminDashboardController@index` | `auth`, `role:college-admin\|super-admin` |
| `GET` | `/api/dashboard/payment-modes` | — | `Admin\DashboardController@getPaymentModes` ⚠️ | `auth`, `role:college-admin\|super-admin` |
| `GET` | `/admin/global-search` | `admin.global-search` | `Admin\GlobalSearchController@search` | `auth`, `permission:view backend` |
| `GET` | `/faculty/dashboard` | `faculty.dashboard.main` | `Faculty\DashboardController@index` | `auth`, `role:faculty\|staff` |
| `GET` | `/student/dashboard` | `student.dashboard.main` | `Student\DashboardController@index` | `auth`, `role:student` |
| `GET` | `/api/dashboard/stats` | `api.dashboard.stats` | `Api\DashboardController@stats` | `auth` (constructor), `throttle:dashboard-api` |
| `POST` | `/api/dashboard/metrics` | `api.dashboard.metrics` | `Api\DashboardController@storeMetrics` | `auth`, `throttle:dashboard-api` |
| `GET` | `/api/server-time` | `api.server-time` | `Api\CollegeAdminDashboardController@getServerTime` | None on route |
| `GET` | `/api/dashboard/my-payment-data` | `api.dashboard.my-payment-data` | `Api\CollegeAdminDashboardController@getMyPaymentData` | `auth`, `role:college-admin\|super-admin` |
| `GET` | `/api/dashboard/my-activities` | `api.dashboard.my-activities` | `Api\CollegeAdminDashboardController@getMyActivitiesApi` | `auth`, `role:college-admin\|super-admin` |
| `GET` | `/api/dashboard/attendance-data` | `api.dashboard.attendance-data` | `Api\CollegeAdminDashboardController@getAttendanceData` | `auth`, `role:college-admin\|super-admin` |
| `GET` | `/api/admin/permissions/search` | `api.admin.permissions.search` | Closure (`Permission::where('name','like',...)`) | `auth` |
| `GET` | `/api/admin/roles/search` | `api.admin.roles.search` | Closure (`Role::where('name','like',...)`) | `auth` |
| `GET` | `/admin/reports/*` | `admin.reports.*` | Various `*ReportController` (attendance, faculty-attendance, financial, assets, admissions, referrals, age, address, students, certificates) | `auth`, `permission:manage reports` |
| `GET` | `/admin/analytics/student*` | `admin.analytics.student.*` | `StudentAnalyticsController` (`index`, `lifecycle`, `engagement`) | `role_or_permission:super-admin\|view reports\|view analytics\|manage reports` |

*(Note: Feature-specific sub-dashboards also live at `payments/component-dashboard/{student}`, `payment-reminders/dashboard`, `attendance/dashboard`, `notifications/dashboard`, `student/dashboard`, and `student-portal-logs/dashboard`.)*

### 3.2 Legacy API Routes (`routes/api.php`, loaded via `RouteServiceProvider` with prefix `/api`)
| Method | URI | Handler | Middleware |
|---|---|---|---|
| `GET` | `/api/search` | `Api\GlobalSearchController@search` | `auth:sanctum`, `throttle:60,1` |
| `GET` | `/api/students/search` | `Api\StudentController@search` | `auth:sanctum`, `throttle:30,1` |
| `GET` | `/api/dashboard/my-payment-data` | `Api\CollegeAdminDashboardController@getMyPaymentData` | `auth`, `role:college-admin\|super-admin` |
| `GET` | `/api/dashboard/my-activities` | `Api\CollegeAdminDashboardController@getMyActivitiesApi` | `auth`, `role:college-admin\|super-admin` |
| `GET` | `/api/dashboard/attendance-data` | `Api\CollegeAdminDashboardController@getAttendanceData` | `auth`, `role:college-admin\|super-admin` |
| `GET` | `/api/api/dashboard/*` | Same 3 methods (double `/api` prefix!) | `auth`, `role:college-admin\|super-admin` |

### 3.3 Staff Mobile API v1 Routes (`routes/api_v1_staff.php`, prefix `/api/v1/staff`)
Global group middleware in `bootstrap/app.php`: `api`, `auth:sanctum`, `abilities:staff`, `throttle:api-v1-write` (30/min). Read group adds `throttle:api-v1-read` (60/min).

| Method | URI | Name | Handler | Extra Middleware |
|---|---|---|---|---|
| `GET` | `/lookups` | `lookups` | `StaffLookupController@index` | `api-v1-read` |
| `GET` | `/global-search`, `/search` | `global-search`, `search` | `StaffGlobalSearchController@search` | `api-v1-read` |
| `GET` | `/server-time` | `server-time` | `StaffGlobalSearchController@serverTime` | `api-v1-read` |
| `GET` | `/dashboard` | `dashboard` | `StaffDashboardController@index` | `api-v1-read` |
| `GET` | `/dashboard/stats` | `dashboard.stats` | `StaffDashboardController@stats` | `api-v1-read` |
| `GET` | `/dashboard/attendance-data` | `dashboard.attendance-data` | `StaffDashboardController@attendanceData` | `api-v1-read` |
| `GET` | `/dashboard/my-activities` | `dashboard.my-activities` | `StaffDashboardController@myActivities` | `api-v1-read` |
| `GET` | `/dashboard/my-payment-data` | `dashboard.my-payment-data` | `StaffDashboardController@myPaymentData` | `api-v1-read` |
| `GET` | `/college-admin/academic-metrics` | `college-admin.academic-metrics` | `StaffDashboardController@academicMetrics` | `api-v1-read` |
| `GET` | `/college-admin/enrollment-trends` | `college-admin.enrollment-trends` | `StaffDashboardController@enrollmentTrends` | `api-v1-read` |
| `GET` | `/dashboard/college-admin` | `dashboard.college-admin` | `StaffDashboardController@collegeAdmin` | `role:college-admin\|super-admin` |
| `GET` | `/dashboard/payment-modes` | `dashboard.payment-modes` | `StaffDashboardController@paymentModes` | `role:college-admin\|super-admin` |
| `GET` | `/faculty/dashboard` | `faculty.dashboard` | `StaffDashboardController@index` | `role:faculty\|staff` |
| `POST` | `/dashboard/metrics` | `dashboard.metrics` | `StaffDashboardController@storeMetrics` | `api-v1-write` |
| `GET` | `/reports/address`, `/reports/address/export` | `reports.address*` | `StaffReportsAnalyticsController@addressReport/addressExport` | `permission:manage reports` |
| `GET` | `/reports/admissions` | `reports.admissions` | `StaffReportsAnalyticsController@admissionsReport` | `permission:manage reports` |
| `GET` | `/reports/age` | `reports.age` | `StaffReportsAnalyticsController@ageReport` ⚠️ | `permission:manage reports` |
| `GET` | `/reports/students`, `/reports/students/export` | `reports.students*` | `StaffReportsAnalyticsController@studentsReport/studentsExport` | `permission:manage reports` |
| `GET` | `/analytics/student` | `analytics.student` | `StaffReportsAnalyticsController@studentAnalytics` | `role_or_permission:super-admin\|view reports\|view analytics\|manage reports` |
| `GET` | `/analytics/student/engagement`, `/lifecycle` | `analytics.student.*` | `StaffReportsAnalyticsController@studentEngagement/studentLifecycle` | Same |

*(Additional report routes in `api_v1_staff.php` delegate to `StaffAttendanceAdminController`, `StaffFinanceAssetsController`, `StaffDocumentsTemplatesController`, `StaffReferralReportController`, and `StaffTimetableAdminController` under `permission:manage reports`.)*

### 3.4 Key Services
- `DashboardService` (`app/Services/DashboardService.php`): `getDashboardData(User $user)` (5-min cache `dashboard_data_user_{id}`), `getDashboardForUser(User $user)`, `clearUserCache(User $user)`, `getUserPreferences(...)`, `getWidgetData(...)`.
- `DashboardDataService` (`app/Services/DashboardDataService.php`): `getWidgetData(string $widgetType)` supporting 6 financial widget types (`fee_collection_status`, `monthly_revenue`, `defaulter_students`, `pending_payments`, `collection_trends`, `revenue_overview`), powered by `ComponentPaymentService`.
- `DashboardPermissionService` (`app/Services/DashboardPermissionService.php`): `canViewWidget($user, Widget $widget)` checking `is_active`, `required_permissions` (caught via `safeHasPermission`), and `allowed_roles`.
- `WidgetService` (`app/Services/WidgetService.php`): Stub with only `getAllWidgets()` guarded by `class_exists('App\\Models\\Widget')`.
- `GlobalSearchService` (`app/Services/GlobalSearchService.php`): `search(string $searchTerm)` returning `{students: Collection, courses: Collection}` (min 2 chars, limits 5 students / 3 courses).

### 3.5 Artisan Commands
- `dashboard:setup {--force} {--seed}` (`DashboardSetupCommand`): Runs migrations, creates `storage/app/exports`, `storage/app/dashboard-cache`, `public/dashboard-assets`, `resources/views/dashboard/widgets`, calls `dashboard:sync-widgets`, optionally runs 4 seeders (`DashboardPermissionSeeder`, `WidgetCategorySeeder`, `WidgetSeeder`, `DashboardSeeder`), clears caches, runs `dashboard:status`.
- `dashboard:status {--detailed}` (`DashboardStatusCommand`): Checks DB counts (`Dashboard`, `Widget`, `WidgetCategory`, `DashboardWidget`), active widgets, Blade template files in `resources/views/dashboard/widgets`, and cache read/write (`dashboard_health_check`).
- `dashboard:sync-widgets {--clean}` (`DashboardSyncWidgetsCommand`): Scans `resources/views/dashboard/widgets/*.blade.php`, parses `@widget-*` annotations (name, type, category, description, icon, configurable, width, height, config JSON, permissions, cache, refresh), and upserts `Widget` and `WidgetCategory` records.

---

## 4. Business Logic

### 4.1 Role-Based Dashboard Resolution
- **Web (`Admin\DashboardController@index`)** checks roles in strict precedence order: `super-admin` → `college-admin` → `accountant` → `faculty` → `staff` → fallback `studentDashboard`.
  - All 5 non-student roles currently receive the **exact same** `calculateRealDashboardData()` payload cached under `admin_dashboard_data_{academic_year_id|default}` (5 min TTL).
  - Student role resolves `$user->student ?? Student::where('email', $user->email)->first()`, redirects to `/profile` if missing, caches under `student_dashboard_data_{student_id}` (5 min TTL).
- **Dynamic Dashboard (`User::getDefaultDashboard()`)** picks the user's **first** Spatie role (`$user->getRoleNames()->first()`) and finds `Dashboard::where('role_id', $role->id)->where('is_default', true)->where('is_active', true)->first()`.
- **Legacy `App\Http\Controllers\DashboardController`** (unrouted) implements enquiry visibility scoping (`assigned_to_user_id = $user->id`) for `college-admin` (`$isGlobalAdmin = false`), whereas the routed `Admin\DashboardController` does **not** scope enquiries by user.
- **API `getQuickStats()`** switches on `$user->getRoleNames()->first()` for `super-admin`, `college-admin`, `accountant`, `staff`, `student`; returns `[]` for any other role or multi-role mismatch.

### 4.2 Widget Permissions, Caching & Preferences
- **Permissions (`DashboardPermissionService::canViewWidget`):** Widget must be active; user must possess **ALL** `required_permissions` (AND semantics; nonexistent Spatie permissions log a warning and return `false`); if `allowed_roles` is non-empty, user must have **at least one** role (OR semantics).
- **Caching:**
  - `DashboardService`: `dashboard_data_user_{user_id}`, TTL `300s`.
  - `Admin\DashboardController`: `admin_dashboard_data_{academic_year_id|default}`, TTL `5 min`; student `student_dashboard_data_{student_id}`, TTL `5 min`.
  - `Api\CollegeAdminDashboardController`: `api_college_admin_dashboard_user_{user_id}`, `api_college_admin_payment_data_{user_id}_{period}_{compare}`, `api_college_admin_activities_{user_id}`, `api_college_admin_attendance_data_{view}`, `api_college_admin_academic_metrics`, `api_college_admin_enrollment_trends`, all TTL `5 min`.
  - `StaffLookupController`: `staff_lookup:{type}`, TTL `600s` (shared across users, keyed by type only).
  - `DashboardCacheMiddleware`: Key `dashboard_{user_id}_{first_role}_{md5(requestUri)}`, default TTL `300s`. Skips `POST`/`PUT`/`DELETE`, `?refresh`, `?no-cache`, and URIs containing `export` or `realtime`.
- **Preferences (`UserDashboardPreference`):** Stores JSON `layout_preferences`, `widget_preferences`, `filter_preferences`, boolean `is_customized`, and `last_accessed_at` keyed uniquely by `(user_id, dashboard_id)`. Supports `resetToDefault()`.

### 4.3 Global Search Scoping & Ranking
- **Web (`Admin\GlobalSearchController@search`):**
  - Requires `strlen($q) >= 2`; returns empty array otherwise.
  - Queries 4 entity types with fixed priority & limits:
    1. **Student** (priority `1`, limit `8`): matches `name`, `enrollment_number`, `student_mobile`, `father_mobile`, `email`.
    2. **Batch** (priority `2`, limit `5`): matches `name`.
    3. **Course** (priority `3`, limit `4`): matches `name`, `code`.
    4. **Faculty** (priority `4`, limit `3`): `User::role('staff')` matching `name` or `email`. ⚠️ Bug: `orWhere('email', ...)` is ungrouped, so it bypasses `User::role('staff')`!
  - Sorts by `priority` ascending and truncates total results to **15**.
  - Does **not** apply per-type Spatie permission checks (only the parent `permission:view backend` route middleware).
- **API / v1 (`GlobalSearchService::search`):**
  - Trims `$searchTerm`, requires `strlen >= 2`.
  - Queries only **Student** (limit `5`: `name`, `enrollment_number`, `student_mobile`; columns `id, name, enrollment_number`) and **Course** (limit `3`: `name`; columns `id, name`).
  - No ranking/sorting beyond default SQL order; no entity-level permission filtering.

### 4.4 Lookup API (`StaffLookupController@index`)
- Accepts optional comma-separated `?types=courses,batches,...`. If omitted, returns all types the authenticated user is permitted to access.
- Silently ignores unknown types and types whose required permissions the user lacks (does not return 403).
- Reference data is cached globally per type for 10 minutes (`staff_lookup:{type}`), independent of academic year selection.

### 4.5 Unified Reporting & Analytics
- **`StaffReportsAnalyticsController`:**
  - `studentAnalytics()`: counts total, `active`, `graduated`, `dropped` students.
  - `addressReport()` / `studentsReport()`: paginated (1–50 per page, default 25) with optional `search` / `status` filters.
  - `admissionsReport()`: `Admission` grouped by `status` + sum.
  - `ageReport()`: buckets into `under_18`, `18_to_21`, `22_to_25`, `over_25` (⚠️ queries non-existent `date_of_birth` column instead of `dob`).
  - `studentEngagement()`, `studentLifecycle()`, `addressExport()`, `studentsExport()`: direct passthrough to `Admin\*` controllers.

---

## 5. Options & Configurations

- **Cache TTLs (hardcoded):**
  - Dashboard data & widget caches: `300s` (5 minutes).
  - Lookup cache: `600s` (10 minutes).
  - `DashboardCacheMiddleware`: parameterizable, defaults to `300s`.
- **Rate Limiters (`RouteServiceProvider`):**
  - `dashboard-api`: `120 req/min` per user/IP.
  - `widget-data`: `60 req/min` per user/IP.
  - `dashboard-export`: `10 req/min` per user/IP.
  - `reports`: `5 req/min` per user/IP.
  - `api-analytics`: `60 req/min` per user/IP.
  - `api-v1-read`: `60 req/min` per user/IP.
  - `api-v1-write`: `30 req/min` per user/IP.
  - `DashboardThrottleMiddleware`: role-multiplied defaults (`super-admin` 2×, `college-admin` 1.5×, `accountant` 1.2×, `staff` 1×, `student` 0.8×). *(Not aliased in `bootstrap/app.php`.)*
- **Logging (`config/logging.php`):**
  - `dashboard` channel: `daily`, `storage/logs/dashboard.log`, level `env('LOG_LEVEL', 'debug')`, 14-day retention.
- **Maintenance Mode (`DashboardMaintenanceMiddleware`):**
  - Checks `Cache::get('dashboard_maintenance_mode', false)` or `config('dashboard.maintenance_mode', false)`. *(Note: `config/dashboard.php` does not exist.)*
- **Period Filters (`getMyPaymentData`):** `today` (default), `yesterday`, `this_week`, `last_7_days`, `this_month`, `last_30_days`, plus `compare` (default `true`).
- **Attendance Chart Views (`getAttendanceData`):** `daily` (default, 7 days), `weekly`, `monthly`.
- **Timezone:** `StaffGlobalSearchController::serverTime()` explicitly returns `Asia/Kolkata`; `Api\CollegeAdminDashboardController::getServerTime()` returns `config('app.timezone')`.

---

## 6. User Workflows

1. **Web Login → Dashboard:** Authenticated user visits `/dashboard` or `/admin/dashboard` → `Admin\DashboardController@index` resolves role → reads 5-min cache (or queries KPIs, component payments, defaulters, birthdays, HR/inventory/enquiry stats) → renders role Blade view.
2. **Ctrl+K Global Search (Web):** User types ≥2 chars → `GET /admin/global-search?q=...` → returns up to 15 prioritized links across Students, Batches, Courses, Faculty.
3. **Mobile Staff App Bootstrap:** App calls `GET /api/v1/staff/server-time`, `GET /api/v1/staff/lookups?types=...`, and `GET /api/v1/staff/dashboard` (or `/dashboard/stats`, `/dashboard/college-admin`).
4. **Collector Payment Performance Check:** Admin/staff hits `GET /api/v1/staff/dashboard/my-payment-data?period=this_week&compare=true` → compares current period component payments created by `auth()->id()` against prior period → returns totals, count, avg, online %, growth, and chart data.
5. **Widget Sync / Setup (CLI):** Ops runs `php artisan dashboard:setup --seed` or `php artisan dashboard:sync-widgets` → parses Blade widget templates → updates DB registry (currently blocked by missing `Widget` / `WidgetCategory` models).

---

## 7. Input & Output

- **Web Global Search (`GET /admin/global-search`):**
  - Input: `q` (string, min 2 chars).
  - Output: `{ results: [{ type, title, subtitle, url, icon, priority }], total, query }`.
- **API / v1 Global Search (`GET /api/search`, `/api/v1/staff/global-search`, `/api/v1/staff/search`):**
  - Input: `q` (string, min 2 chars).
  - Output (v1 wrapped in `ApiResponse::ok`): `{ success, data: { students: [{id, name, enrollment_number}], courses: [{id, name}] }, error, meta }`.
- **Staff Lookups (`GET /api/v1/staff/lookups`):**
  - Input: `types` (optional comma-separated string).
  - Output (`ApiResponse::ok`): `{ [type]: [{id, name, ...}] }`.
- **Client Metrics (`POST /api/dashboard/metrics`, `/api/v1/staff/dashboard/metrics`):**
  - Input: `metrics` (required array, reads `navigation[0]` and `widget-render`), `session` (optional string, max 100).
  - Output: `{"status":"ok"}` (web API) or `ApiResponse::ok({"recorded": true})` (v1).
- **Widget Data (`Api\DashboardController@getWidgetData`, unrouted):**
  - Input: `widget_id` (required, `exists:widgets,id`), `instance_id` (nullable string), `config` (nullable array).
  - Output: `{ widget_id, widget_name, instance_id, data, last_updated, cache_duration }`.
- **Payment Data (`getMyPaymentData`):**
  - Input: `period` (string, default `today`), `compare` (bool, default `true`).
  - Output: `{ success, period, date_range, total_collected, transactions_count, avg_amount, online_percentage, raw_data, comparison?, growth?, chart_data? }`.
- **Server Time:**
  - `Api\CollegeAdminDashboardController@getServerTime`: `{ timestamp, timezone, unix_timestamp }`.
  - `StaffGlobalSearchController@serverTime`: `ApiResponse::ok({ server_time, timezone: 'Asia/Kolkata' })`.

---

## 8. Validations & Error Handling

- **Validation:**
  - `storeMetrics`: `metrics` (`required|array`), `session` (`nullable|string|max:100`).
  - `getWidgetData`: `widget_id` (`required|exists:widgets,id`), `instance_id` (`nullable|string`), `config` (`nullable|array`).
  - Search endpoints: manual `strlen < 2` guard returning empty results with HTTP 200 (no 422).
  - `StaffReportsAnalyticsController`: `per_page` clamped to `[1, 50]`.
- **Error Handling:**
  - `Admin\GlobalSearchController@search` wraps Batch, Course, and Faculty queries in individual `try/catch` blocks (logs warning and continues) and outer `try/catch` returning HTTP `500` JSON.
  - `Api\CollegeAdminDashboardController@getMyPaymentData` catches `\Exception`, logs trace, and returns HTTP `500` with `$e->getMessage()` exposed in JSON.
  - `DashboardPermissionService::safeHasPermission` catches `PermissionDoesNotExist`, logs warning, returns `false`.
  - `bootstrap/app.php` normalizes all `api/v1/*` exceptions into `ApiResponse::fail(...)` (`VALIDATION_FAILED` 422, `UNAUTHENTICATED` 401, `FORBIDDEN` 403, `NOT_FOUND` 404, `RATE_LIMITED` 429, `HTTP_ERROR`, `SERVER_ERROR` 500).

---

## 9. Roles & Permissions

Exact Spatie roles and permissions referenced across Module 13:

| Scope / Endpoint | Required Role / Permission |
|---|---|
| `/admin/dashboard`, `/admin/global-search` | `permission:view backend` |
| `/admin/dashboard/college-admin`, `/api/dashboard/{my-payment-data,my-activities,attendance-data}`, `/api/v1/staff/dashboard/{college-admin,payment-modes}` | `role:college-admin\|super-admin` |
| `/faculty/dashboard` | `role:faculty\|staff` (`Faculty\DashboardController` constructor checks `role:staff` only!) |
| `/student/dashboard` | `role:student` |
| `/api/v1/staff/*` (all) | `auth:sanctum`, `abilities:staff` |
| `/api/v1/staff/reports/*`, `/admin/reports/*` | `permission:manage reports` |
| `/api/v1/staff/analytics/student*`, `/admin/analytics/student*` | `role_or_permission:super-admin\|view reports\|view analytics\|manage reports` |
| `StaffLookupController` types `courses`, `batches`, `subjects`, `terms`, `classrooms`, `time_slots`, `leave_types`, `academic_years` | Any authenticated staff user (`[]`) |
| `StaffLookupController` types `fee_categories`, `expense_categories` | `manage financials` |
| `StaffLookupController` type `salary_components` | `manage financials` \| `manage hr` \| `manage payroll` |
| `StaffLookupController` type `asset_categories` | `manage inventory` |
| `StaffLookupController` type `roles` | `view roles` \| `manage roles` |
| `StaffLookupController` type `users` | `view users` \| `manage users` |
| `Dashboard` model helpers | `view all dashboards`, `edit dashboards`, role `super-admin` |
| `DashboardAccessMiddleware` *(unregistered)* | `view dashboard` |
| `WidgetPermissionMiddleware` *(unregistered)* | `edit widgets`, `delete widgets` + role `super-admin` |

---

## 10. Dependencies & Integrations

- **Internal Services:** `ComponentPaymentService` (financial KPIs, defaulters, student fee summary), `AcademicYearService` (current academic year on college-admin dashboard), `AnalyticsService` (optional nullable dependency in `DashboardService`).
- **Eloquent Models:** `Student`, `StudentFee`, `Payment`, `Course`, `Batch`, `CourseTerm`, `Subject`, `Classroom`, `TimeSlot`, `Attendance`, `Timetable`, `Enquiry`, `Admission`, `Asset`, `AssetCategory`, `Expense`, `ExpenseCategory`, `FeeCategory`, `LeaveApplication`, `LeaveType`, `SalaryComponent`, `AcademicYear`, `InboundWebhook`, `User`, `Role`, `Permission`.
- **Packages:** `spatie/laravel-permission` (roles/permissions), `laravel/sanctum` (API token & `abilities:staff`), `carbon/carbon` (dates/trends).
- **Infrastructure:** Laravel Cache (5m/10m TTLs, health check key), Monolog `daily` `dashboard` log channel (`storage/logs/dashboard.log`).
- **Missing Integrations:** `App\Models\Widget`, `App\Models\DashboardWidget`, `App\Models\WidgetCategory`, `config/dashboard.php`, and the 4 seeders referenced by `DashboardSetupCommand`.

---

## 11. Database & Data Flow

### Migrations Inspected
| Migration | Table | Columns / Indexes |
|---|---|---|
| `2025_06_30_131105_create_dashboards_table.php` | `dashboards` | `id`, `name`, `role_id` (FK → `roles`, cascade), `timestamps` |
| `2025_07_20_132535_update_dashboards_table_add_new_columns.php` | `dashboards` | Adds `slug` (unique), `layout` (json), `config` (json), `is_active` (bool default `true`), `is_default` (bool default `false`); backfills `slug` via SQL `LOWER(REPLACE(name,' ','-'))` |
| `2025_07_11_111525_create_dashboard_templates_table.php` | `dashboard_templates` | `id`, `name`, `description`, `category` (50, default `'general'`), `layout` (json), `config` (json), `preview_image`, `is_public` (bool), `created_by` (FK → `users`, nullOnDelete), `usage_count` (int), `timestamps`; indexes `(is_public, category)`, `(created_by, is_public)` |
| `2025_07_22_030634_fix_user_dashboard_preferences_table_structure.php` | `user_dashboard_preferences` | `id`, `user_id` (FK → `users`, cascade), `dashboard_id` (FK → `dashboards`, cascade), `layout_preferences` (json), `widget_preferences` (json), `filter_preferences` (json), `is_customized` (bool), `last_accessed_at` (timestamp), `timestamps`; unique `(user_id, dashboard_id)`, index `(user_id, last_accessed_at)` |

*(Note: `widgets`, `dashboard_widgets`, and `widget_categories` tables have no corresponding migrations or models in the inspected list.)*

### High-Level Data Flow
```text
Client (Web Blade / Mobile Staff App)
  │
  ├─► Route Middleware (auth / sanctum / abilities:staff / role / permission / throttle)
  │
  ├─► Controller (Admin\DashboardController | Api\CollegeAdminDashboardController |
  │               StaffDashboardController | StaffLookupController | StaffReportsAnalyticsController)
  │
  ├─► Cache Layer (5m dashboard keys / 10m lookup keys)
  │
  └─► Services (DashboardService, ComponentPaymentService, AcademicYearService, GlobalSearchService)
        └─► MySQL Tables (students, student_fees, payments, attendances, timetables, enquiries,
                          assets, leave_applications, dashboards, user_dashboard_preferences)
```

---

## 12. Edge Cases

- **Student without linked profile:** `Admin\DashboardController@studentDashboard` falls back to email matching; redirects to `/profile` if still missing. `Student\DashboardController@index` uses only `$user->student` (no email fallback) and redirects to `/profile`. `Api\StudentDashboardController@academicProgress` returns 404.
- **No active academic year:** `Api\CollegeAdminDashboardController@getDashboardData` catches `MissingAcademicYearException` and sets `academic_year = 'No Active Year'`.
- **Zero denominators:** Growth percentages, collection rates, and attendance rates guard against division by zero and return `0`.
- **Cross-month/year birthday windows:** `getStudentsWithBirthdayInRange` branches on `$startMonth == $endMonth` to handle month/year rollover using MySQL `DAY(dob)`.
- **Unassigned / single-char search:** Queries shorter than 2 characters return empty arrays instead of scanning full tables.
- **Lookup caching vs academic year:** `staff_lookup:batches` is cached globally for 10 min without user or academic year scoping.
- **Multi-role users:** `User::getDefaultDashboard()` and `Api\DashboardController::getQuickStats()` inspect only `$user->getRoleNames()->first()`, ignoring secondary roles.
- **Non-existent Spatie permissions on widgets:** `DashboardPermissionService::safeHasPermission` catches `PermissionDoesNotExist` and denies access gracefully.
- **Role mismatch on Faculty Dashboard:** Web route permits `role:faculty|staff`, but `Faculty\DashboardController::__construct()` restricts to `role:staff` only — users with only the `faculty` role receive 403.

---

## 13. Existing Functionality Verification

### Feature Checklist
- [x] Role-based web dashboard routing (`super-admin`, `college-admin`, `accountant`, `faculty`, `staff`, `student`)
- [x] Component-based payment KPIs, defaulters, daily/weekly trends, and birthday widgets
- [x] Faculty portal dashboard (schedule, attendance completion, pending tasks, priority calculation)
- [x] Student portal dashboard (attendance trend, component fee summary, academic progress)
- [x] College Admin Dashboard API (`my-payment-data` with comparison, `my-activities`, `attendance-data`, `academic-metrics`, `enrollment-trends`, `server-time`)
- [x] Staff Mobile API v1 dashboard, global search, server time, and cached permission-gated lookups
- [x] Web Ctrl+K global search across Students, Batches, Courses, Faculty
- [x] Unified v1 reports & student analytics routes with Spatie permission enforcement
- [x] Client performance telemetry logging to `storage/logs/dashboard.log`
- [ ] Dynamic DB-backed widget builder & sync commands (blocked by missing models/migrations)
- [ ] Dashboard middleware pipeline (classes exist but are not registered in `bootstrap/app.php`)

### Verified Discrepancies & Gaps
1. **Missing models & tables (`Widget`, `DashboardWidget`, `WidgetCategory`):** Referenced across `DashboardService`, `DashboardPermissionService`, `WidgetService`, `Dashboard`, `Api\DashboardController`, `WidgetPermissionMiddleware`, and all 3 `dashboard:*` commands, but absent from `app/Models/` and migrations. `StaffDashboardController::index()` delegates to `DashboardService::getDashboardData()`, which returns `[]` because `DashboardWidget`/`Widget` do not exist.
2. **Broken route `GET /api/dashboard/payment-modes` (`routes/web.php:192`):** Points to `Admin\DashboardController@getPaymentModes`, which does **not** exist on `Admin\DashboardController`.
3. **Wrong column in `StaffReportsAnalyticsController::ageReport()`:** Queries `date_of_birth`, whereas the actual column on `students` is `dob` (`2025_12_17_095644_add_dob_to_students_table.php`).
4. **Blade responses leaked into v1 API:** `StaffReportsAnalyticsController::studentEngagement()` and `studentLifecycle()` return the raw output of `Admin\StudentAnalyticsController` instead of wrapping JSON in `ApiResponse`.
5. **Method signature mismatches in dynamic dashboard layer:**
   - `DashboardService::getWidgetData()` calls `$this->widgetService->getWidgetData(...)`, which does not exist on `WidgetService`.
   - `Api\DashboardController::getWidgetData()` calls `$this->dataService->getWidgetData($user, $widget, $config)` (3 args), while `DashboardDataService::getWidgetData(string $widgetType)` takes 1 string arg.
6. **Missing import in `DashboardDataService`:** Calls `Carbon::parse(...)` in `getDefaulterStudentsData()` without `use Carbon\Carbon;`.
7. **Unregistered middleware:** None of the 6 classes (`DashboardAccessMiddleware`, `DashboardCacheMiddleware`, `DashboardMaintenanceMiddleware`, `DashboardSecurityMiddleware`, `DashboardThrottleMiddleware`, `WidgetPermissionMiddleware`) are aliased in `bootstrap/app.php`. `DashboardSecurityMiddleware::isSessionCompromised()`, `logSuspiciousActivity()`, and `addSecurityHeaders()` are empty stubs.
8. **Duplicate/unrouted controllers:** `App\Http\Controllers\DashboardController` (1,905 lines) duplicates `Admin\DashboardController` (2,012 lines) and is unrouted; only the unrouted copy scopes enquiries for non-global admins. `Api\FacultyDashboardController` contains only `private` methods and has no routes.
9. **Double-prefix & missing auth anomalies:** `routes/api.php` registers `/api/api/dashboard/*` alongside `/api/dashboard/*`. `GET /api/server-time` in `routes/web.php` has no auth middleware.
10. **Ungrouped `orWhere` in `Admin\GlobalSearchController@search`:** `User::role('staff')->where('name', 'LIKE', ...)->orWhere('email', 'LIKE', ...)` leaks non-staff users (e.g., students/admins) matching by email.
11. **Hardcoded placeholder data in `Student\DashboardController` & `Api\DashboardController`:** Upcoming events, notifications, GPA/rank/credits, performance metrics, and `upcoming_exams` return static sample arrays.
12. **Role mismatch on `Faculty\DashboardController`:** Route middleware allows `role:faculty|staff`, while controller constructor checks `role:staff` only.
13. **Timezone inconsistency:** `StaffGlobalSearchController::serverTime()` hardcodes `Asia/Kolkata`, while `Api\CollegeAdminDashboardController::getServerTime()` uses `config('app.timezone')`.
14. **Exception message leakage:** `Api\CollegeAdminDashboardController@getMyPaymentData` returns raw `$e->getMessage()` in HTTP 500 JSON responses.
15. **Non-existent `config/dashboard.php`:** Referenced by `DashboardMaintenanceMiddleware` (`config('dashboard.maintenance_mode', false)`).
