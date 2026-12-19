# Module 14: Webhooks, Integrations & Public API

## 1. Module Overview

Module 14 provides the UVCHM Laravel 11 ERP's **event-driven integration layer**, **inbound lead/biometric ingestion endpoints**, **dynamic OpenAPI 3.0.3 API documentation**, **mobile app configuration**, **public learning catalog**, and **Google Drive backup integration**.

### Core Capabilities
1. **Outbound Webhooks** — Automatic Eloquent model lifecycle events (via `App\Traits\WebhookEnabled`), scheduled business events (`daily.summary`, `student.birthday`, `attendance.daily_absent`), HMAC-SHA256 signing, delivery logging (`webhook_calls`), manual testing, call replay, failure tracking, and auto-disablement.
2. **Event Discovery & Sync** — Reflection-based discovery of `App\Events\*`, whitelisted Eloquent models, `EventServiceProvider::$listen`, and manual/scheduled events, exposed via Artisan commands (`events:discover`, `webhooks:sync`) and cached for the admin UI.
3. **Dynamic Inbound Webhooks** — Slug-based lead capture endpoints (`/api/v1/webhooks/{slug}`) with timing-safe token authentication, dot-notation and conditional array path mapping (`fields[type=contact].answer.first_name`), 24-hour phone-suffix deduplication, round-robin or fixed counselor assignment, and per-call logging (`inbound_webhook_logs`).
4. **Legacy / Dedicated Inbound Webhooks** — Biometric attendance webhook (`Api\WebhookController::handleBiometric` + `BiometricWebhookController` routes) and Facebook/Pabbly/Zapier external leads endpoint (`/api/webhooks/external-leads`).
5. **Dynamic OpenAPI 3.0.3 Documentation** — Live spec generation from all `api/v1*` routes, middleware metadata, PHPDoc comments, `FormRequest::rules()`, and tokenized inline `$request->validate([...])` extraction served at `/api-docs` and `/api-docs/json`.
6. **Public Mobile App Config & Course Catalog** — Unauthenticated `/api/v1/app-config` and `/api/v1/catalog` endpoints wrapped in the standard `ApiResponse` envelope.
7. **Google Drive Backup Upload** — Artisan command (`backup:upload-gdrive`) using a Google service account to upload database/backup archives with simple (<5 MB) and chunked resumable (5–50 MB) uploads.

---

## 2. Features & Sub-Features

### 2.1 Outbound Webhook Management (Web Admin & Staff API)
- Paginated listing with filters (`event_type`, `status`: `active`/`inactive`/`failing`), date-filtered summary stats.
- Create/edit webhooks with auto-discovered event dropdown, URL uniqueness per `event_name`, timeout (5–120s), failure auto-disable settings.
- Webhook detail view with 30-day daily call stats and last 50 delivery logs.
- One-click active/inactive toggle (resets `consecutive_failures` on reactivation).
- Send test payload with event-specific mock data (`payment.*`, `student.*`, `student.birthday`, `enquiry.*`, `daily.summary`, `attendance.daily_absent`, or generic model event).
- Call log viewer filtered by `status` (`success`/`failed`) and date range (`date_from`, `date_to`).
- Replay any historical `WebhookCall` (creates a new `WebhookCall` record and updates health status).
- Manual trigger and test endpoints for `daily.summary`.
- Unrouted controller methods exist for `bulkAction`, `export`, `analytics`, and `healthCheck`.
- Admin/super-admin system status JSON endpoint (`/admin/webhooks/status`).

### 2.2 Outbound Event Discovery & Lifecycle Dispatch
- Automatic Eloquent event interception via `WebhookEnabled` trait (`created`, `updated`, `deleted`), plus manual `fireBusinessEvent()` / `fireWebhookEvent()`.
- Loop/recursion protection at both trait level (`$firingWebhooks`, `$recursionDepth`) and listener level (`$processingStack`, `$processedEvents`).
- Wildcard (`*`) webhook subscription matching.
- Optimized model-specific payload building for `Payment`, `Student`, `StudentFee`, `StudentConcession`, plus generic fallback for other models.
- Scheduled webhook commands:
  - `webhook:daily-summary` (17:00 Mon–Sat)
  - `webhook:send-birthday` (09:00 daily)
  - `attendance:send-daily-absent-webhook` (every 30 minutes)

### 2.3 Dynamic Inbound Webhooks
- Admin CRUD for slug-based inbound webhook endpoints (`/admin/inbound-webhooks`).
- Automatic `secret_token` (32-char random) and slug generation.
- Visual payload mapping UI showing `last_payload` and configurable `mapping_rules` for 10 enquiry fields.
- Logs viewer (`/admin/inbound-webhooks/{inboundWebhook}/logs`), status toggle, and bulk actions (`activate`, `deactivate`, `delete`).
- Public ingestion endpoint (`POST /api/v1/webhooks/{slug}`) supporting token auth via `Authorization: Bearer`, `X-Webhook-Token`, `X-API-Key`, or body/query `token`, `secret_token`, `api_key`.
- Nested JSON dot-notation and conditional array lookup (`fields[type=contact].answer.first_name`).
- 24-hour duplicate lead suppression using last 10 digits of normalized phone number.
- Course matching by numeric ID, name `LIKE`, or code `LIKE`.
- Assignment via `LeadDistributionService::getNextCounselorId()` (when `auto_assign` is true) or fixed `assigned_to_user_id` falling back to `created_by`.

### 2.4 Dedicated Inbound Webhooks
- **External Leads** (`POST /api/webhooks/external-leads`): Pabbly/Zapier/Facebook Lead Ads ingestion with configurable field-name keys from `settings`, smart key fallbacks, course lookup, round-robin assignment, and `Enquiry` creation.
- **Biometric Attendance** (`App\Http\Controllers\Api\WebhookController::handleBiometric`): HMAC-SHA256 verification via `WebhookSecurityService` against `biometric_api_key` setting, marking student `present` in `attendances`. *(Note: Active routes `/api/etimeoffice/*` and `/api/biometric/webhook` point to `BiometricWebhookController`, not `Api\WebhookController::handleBiometric`.)*

### 2.5 API Documentation (OpenAPI 3.0.3)
- Public Swagger/viewer page at `GET /api-docs` (`resources/views/public/api_docs.blade.php`) backed by `GET /api-docs/json`.
- Authenticated admin viewer at `GET /admin/api-documentation` (`resources/views/admin/api_documentation/index.blade.php`) backed by `GET /admin/api-docs/json`.
- Dynamically inspects all Laravel routes starting with `api/v1`, grouping into tags, extracting auth/role/permission/throttle notes, path params, query params (for reads), request bodies (for writes, auto-switching to `multipart/form-data` for file rules), and `ApiSuccess`/`ApiError` envelope schemas.

### 2.6 App Config & Public Catalog
- `GET /api/v1/app-config`: Returns student/staff min & latest versions, `staff.apk_url`, `maintenance_mode`, and `attendance_threshold` from `settings`.
- `GET /api/v1/catalog`: Lists published `LearningCourse` records with `modules_count`.
- `GET /api/v1/catalog/{course}`: Returns a published course with its `modules.lessons` (`id`, `module_id`, `title`, `type`, `position`, `duration_seconds`, `is_free_preview`).

### 2.7 Google Drive Backup Integration
- `php artisan backup:upload-gdrive` uploads `.zip`, `.gz`, `.tar.gz` archives from `storage/app/UVCHM Portal` to a Google Drive folder (`UVCHM Portal Backups` or `GOOGLE_DRIVE_FOLDER_ID`).
- Supports `--file=`, `--all`, `--recent` (default, last 24h), and `--small-only` (≤ 50 MB).

---

## 3. Functional Logic

### 3.1 Route Map

| Layer | Method & URI | Name | Handler | Middleware |
|---|---|---|---|---|
| Public Web | `GET /api-docs` | `public.api-docs` | Closure (`view('public.api_docs')`) | web |
| Public Web | `GET /api-docs/json` | `public.api-docs.json` | `Api\ApiDocumentationController@json` | web |
| Admin Web | `GET /admin/api-documentation` | `admin.api-documentation.index` | Closure (`view('admin.api_documentation.index')`) | `auth`, `permission:view backend`, `permission:manage settings` |
| Admin Web | `GET /admin/api-docs/json` | `admin.api-documentation.json` | `Api\ApiDocumentationController@json` | `auth`, `permission:view backend`, `permission:manage settings` |
| Admin Web | `GET /admin/webhooks` | `admin.webhooks.index` | `Admin\WebhookController@index` | `auth`, `permission:view backend`, `permission:manage settings` |
| Admin Web | `GET /admin/webhooks/create` | `admin.webhooks.create` | `Admin\WebhookController@create` | same |
| Admin Web | `POST /admin/webhooks` | `admin.webhooks.store` | `Admin\WebhookController@store` | same |
| Admin Web | `GET /admin/webhooks/{webhook}` | `admin.webhooks.show` | `Admin\WebhookController@show` | same (`where('webhook', '[0-9]+')`) |
| Admin Web | `GET /admin/webhooks/{webhook}/edit` | `admin.webhooks.edit` | `Admin\WebhookController@edit` | same |
| Admin Web | `PUT /admin/webhooks/{webhook}` | `admin.webhooks.update` | `Admin\WebhookController@update` | same |
| Admin Web | `DELETE /admin/webhooks/{webhook}` | `admin.webhooks.destroy` | `Admin\WebhookController@destroy` | same |
| Admin Web | `POST /admin/webhooks/{webhook}/test` | `admin.webhooks.test` | `Admin\WebhookController@test` | same |
| Admin Web | `GET /admin/webhooks/{webhook}/logs` | `admin.webhooks.logs` | `Admin\WebhookController@showLogs` | same |
| Admin Web | `POST /admin/webhooks/{webhook}/toggle` | `admin.webhooks.toggle` | `Admin\WebhookController@toggle` | same |
| Admin Web | `POST /admin/webhooks/logs/{call}/replay` | `admin.webhooks.logs.replay` | `Admin\WebhookController@replay` | same (`where('call', '[0-9]+')`) |
| Admin Web | `POST /admin/webhooks/admin/webhooks/test-daily-summary` | `admin.webhooks.admin.webhooks.test-daily-summary` | `Admin\WebhookController@testDailySummary` | same |
| Admin Web | `POST /admin/webhooks/admin/webhooks/send-daily-summary` | `admin.webhooks.admin.webhooks.send-daily-summary` | `Admin\WebhookController@sendDailySummary` | same |
| Admin Web | `resource /admin/inbound-webhooks` | `admin.inbound-webhooks.*` | `Admin\InboundWebhookController` | same |
| Admin Web | `GET /admin/inbound-webhooks/{inboundWebhook}/logs` | `admin.inbound-webhooks.logs` | `Admin\InboundWebhookController@logs` | same |
| Admin Web | `POST /admin/inbound-webhooks/{inboundWebhook}/mapping` | `admin.inbound-webhooks.update-mapping` | `Admin\InboundWebhookController@updateMapping` | same |
| Admin Web | `POST /admin/inbound-webhooks/{inboundWebhook}/toggle` | `admin.inbound-webhooks.toggle` | `Admin\InboundWebhookController@toggle` | same |
| Admin Web | `POST /admin/inbound-webhooks/bulk-action` | `admin.inbound-webhooks.bulk-action` | `Admin\InboundWebhookController@bulkAction` | same |
| Admin Web | `GET /admin/webhooks/status` | (unnamed) | Closure | `auth`, `permission:view backend`, `role:admin|super-admin`, `role:super-admin` |
| Public API | `POST /api/webhooks/external-leads` | `api.webhooks.external-leads` | `Api\WebhookController@handleExternalLeads` | api (no auth) |
| Public API | `POST /api/v1/webhooks/{slug}` | `api.v1.webhooks.dynamic` | `Api\InboundWebhookController@handle` | api (no auth; token check in controller) |
| Public API | `POST /api/etimeoffice/webhook`, `/attendance`, `/punch-data` | `api.etimeoffice.*` | `Api\BiometricWebhookController@handleETimeOffice` | api (no auth) |
| Public API | `POST /api/biometric/webhook` | `api.biometric.webhook.legacy` | `Api\BiometricWebhookController@handleBiometric` | api (no auth) |
| Public API | `POST /api/biometric/realtime` | `api.biometric.realtime.deprecated` | `Api\BiometricWebhookController@handleRealtime` | api (410 Gone) |
| API V1 Public | `GET /api/v1/app-config` | `api.v1.app-config` | `Api\V1\AppConfigController@show` | none |
| API V1 Public | `GET /api/v1/catalog` | `api.v1.catalog.index` | `Api\V1\PublicCatalogController@index` | none |
| API V1 Public | `GET /api/v1/catalog/{course}` | `api.v1.catalog.show` | `Api\V1\PublicCatalogController@show` | none |
| Staff API V1 | `GET /api/v1/staff/webhooks` | `webhooks.index` | `StaffSystemAdminController@webhooks` | `auth:sanctum`, `abilities:staff`, `permission:manage settings` |
| Staff API V1 | `POST /api/v1/staff/webhooks` | `webhooks.store` | `StaffSystemAdminController@storeWebhook` → `Admin\WebhookController@store` | same |
| Staff API V1 | `GET /api/v1/staff/webhooks/{webhook}` | `webhooks.show` | `StaffSystemAdminController@showWebhook` | same |
| Staff API V1 | `PUT|PATCH /api/v1/staff/webhooks/{webhook}` | `webhooks.update` | `StaffSystemAdminController@updateWebhook` → `Admin\WebhookController@update` | same |
| Staff API V1 | `DELETE /api/v1/staff/webhooks/{webhook}` | `webhooks.destroy` | `StaffSystemAdminController@destroyWebhook` → `Admin\WebhookController@destroy` | same |
| Staff API V1 | `GET /api/v1/staff/webhooks/{webhook}/logs` | `webhooks.logs` | `StaffSystemAdminController@webhookLogs` → `Admin\WebhookController@showLogs` | same |
| Staff API V1 | `POST /api/v1/staff/webhooks/{webhook}/test` | `webhooks.test` | `StaffSystemAdminController@testWebhook` → `Admin\WebhookController@test` | same |
| Staff API V1 | `POST /api/v1/staff/webhooks/{webhook}/toggle` | `webhooks.toggle` | `StaffSystemAdminController@toggleWebhook` → `Admin\WebhookController@toggle` | same |
| Staff API V1 | `POST /api/v1/staff/webhooks/logs/{call}/replay` | `webhooks.replay` | `StaffSystemAdminController@replayWebhook` → `Admin\WebhookController@replay` | same |
| Staff API V1 | `POST /api/v1/staff/webhooks/admin/webhooks/send-daily-summary` | `webhooks.send-daily-summary` | `StaffSystemAdminController@sendDailySummaryWebhook` | same |
| Staff API V1 | `POST /api/v1/staff/webhooks/admin/webhooks/test-daily-summary` | `webhooks.test-daily-summary` | `StaffSystemAdminController@testDailySummaryWebhook` | same |

*(Note: Payment webhook resend routes `POST /admin/payments/{payment}/webhook` and `POST /api/v1/staff/payments/{payment}/webhook` and `POST /api/v1/staff/webhooks/attendance` belong to Fees/Payments and Attendance modules respectively.)*

### 3.2 Key Service & Trait Methods
- `WebhookEventDiscoveryService`:
  - `discoverAllEvents()`: merges `discoverFromEventsDirectory()`, `discoverFromModelEvents()` (whitelisted: `Student`, `Payment`, `Enquiry`, `Admission`, `Batch`, `Attendance`, `FeeCategory`, `StudentFee`), `discoverFromEventListeners()` (reflects `EventServiceProvider::$listen`), and 3 manual events (`daily.summary`, `attendance.daily_absent`, `student.birthday`).
  - `syncWithWebhookSystem()`: updates cache keys `webhook_available_events` (7 days) and `discovered_events` (24 hours) and reports `new_events`.
  - `getAvailableEvents()` / `getEventsByCategory()`: cached for 24h under `webhook_available_events_v3` / `webhook_events_by_category_v3`.
- `WebhookPayloadBuilder::buildOptimizedPayload($event)`: builds envelope `{event, event_id, timestamp, app_name, environment, data}` dispatching by model basename to `buildPaymentData`, `buildStudentData`, `buildStudentFeeData`, `buildConcessionData`, or `buildGenericData`. Falls back to `system.error` payload on exception.
- `WebhookSecurityService::verify(Request $request, string $secret)`: reads `X-App-Signature`, computes `hash_hmac('sha256', $request->getContent(), $secret)`, compares via `hash_equals()`.
- `WebhookEnabled` trait (`app/Traits/WebhookEnabled.php`): used by **39 models** (including `Webhook` and `WebhookCall` themselves). Hooks Eloquent `created`, `updated`, `deleted` → `handleWebhookEventSafely()` → dispatches `App\Events\EloquentWebhookEvent`. Exposes `fireBusinessEvent()`, `fireWebhookEvent()`, `addWebhookData()`, `setWebhookData()`, `disableWebhooks()`, `enableWebhooks()`, `withoutWebhooks()`.
- `UniversalWebhookListener::handle($event)`: registered in `EventServiceProvider::$listen` for `EloquentWebhookEvent` and `ReceiptGenerated`. Deduplicates recursion, skips internal patterns (`illuminate.`, `laravel.`, `eloquent.booted`, `eloquent.booting`, `cache.`, `connection.`, `queue.`, `broadcasting.`, and any event name containing `webhook`), builds payload, and POSTs to matching active specific + wildcard (`*`) webhooks.

---

## 4. Business Logic

### 4.1 Outbound Event Discovery & Dispatch
1. When any of the 39 `WebhookEnabled` models is `created`, `updated`, or `deleted`, `bootWebhookEnabled()` calls `handleWebhookEventSafely($eventType)`.
2. The trait checks `$webhooksEnabled`, `$webhookEvents` / `$webhookExcludedEvents`, and the static `$firingWebhooks[$eventKey]` guard.
3. It builds `EloquentWebhookEvent($this, $eventType, class_basename(static::class), $this->getWebhookData())`, capturing authenticated user (`$triggeredBy`), request context (IP, user agent, URL, method, session ID), and model dirty/original attributes.
4. `UniversalWebhookListener::handle()` runs synchronously (does **not** implement `ShouldQueue`).
   - Recursion guard: `$processingStack` prevents re-entrant handling of the same `eventHash`.
   - Duplicate guard for `EloquentWebhookEvent`: skips if `$processedEvents[$eventHash] > 1`.
   - Schedules cleanup via `dispatch(fn() => unset(static::$processedEvents[$eventHash]))->delay(now()->addSeconds(10))`.
   - Fetches `Webhook::active()->forEvent($eventName)` merged with `Webhook::active()->forEvent('*')` (unique by `id`).
   - POSTs JSON payload with `Http::timeout($webhook->timeout_seconds)`, records `WebhookCall` (`success`, `status_code`, `payload`, `response_body`, `execution_time_ms`), and calls `markAsSuccessful()` (resets `consecutive_failures = 0`) or `markAsFailed()` (increments `consecutive_failures`, sets `is_active = false` if `auto_disable_after_failures && consecutive_failures >= max_failures_before_disable`).

### 4.2 Payload Building
- **Payment (`buildPaymentData`)**: Force-loads `student` and `componentItems.studentFee.feeCategory`. Emits `payment` (`id`, `amount`, `formatted_amount` with `₹`, `payment_method`, `payment_date` ISO, `receipt_number`, `status`, `payment_type`), `receipt_urls` (`view`, `download_pdf`), `student`, and `components_paid[]` (when component payment).
- **Student (`buildStudentData`)**: Emits `student` fields + optional `batch` (`id`, `name`, `course_id`).
- **StudentFee (`buildStudentFeeData`)**: Emits `student_fee` (including `getRemainingAmount()`), `student`, and `fee_category`.
- **StudentConcession (`buildConcessionData`)**: Emits `concession`, `student_fee`, and `student`.
- **Generic (`buildGenericData`)**: Emits `id`, `action`, `model_type`, `model_data` (`$model->toArray()`).
- **Scheduled Daily Summary (`SendDailySummaryWebhook::generateDailySummary`)**:
  - Skips Sundays unless `--force`.
  - Payments: `Payment::withoutGlobalScope('academic_year')->whereDate('payment_date', $date)->whereIn('status', ['completed', 'paid'])`.
  - Attendance: Active students in non-internship batches (`is_on_internship = 0`) across all academic years. Computes `present`, `absent` (inferring unmarked students as absent if `totalMarkedAttendance > 0`), `total_students`, and `attendance_percentage`.
- **Scheduled Birthday (`SendBirthdayWebhook`)**: Filters `Student::active()` excluding `graduated`, `dropout`, `completed`, `alumni`, and non-null `dropout_date` matching month/day of `--date` (default today). Fires `$student->fireBusinessEvent('student.birthday', [...])`.

### 4.3 HMAC Signing & Verification
Three inconsistent signing conventions currently exist in the codebase:
1. **`UniversalWebhookListener`, `Admin\WebhookController::test()`, `Admin\WebhookController::replay()`**: Header `X-App-Signature: <raw-hex-hmac-sha256>` using `$webhook->signing_secret`.
2. **`SendDailySummaryWebhook::sendWebhookRequest()`**: Header `X-Webhook-Signature: sha256=<hex-hmac-sha256>` using `$webhook->secret_key ?? $webhook->signing_secret` (note: empty string `''` is falsy, non-null string in `secret_key` takes precedence over `signing_secret`).
3. **`WebhookHealthCheck::runTests()`**: Header `X-App-Signature: <raw-hex-hmac-sha256>` using `$testWebhook->secret_key`.
- **Inbound verification (`WebhookSecurityService`)**: Expects `X-App-Signature` matching raw hex `hash_hmac('sha256', $request->getContent(), $secret)` compared with `hash_equals()`.

### 4.4 Inbound Webhook Processing & Retries
- **Dynamic Inbound (`POST /api/v1/webhooks/{slug}`)**:
  1. Looks up active `InboundWebhook` by `slug` (404 if missing/inactive).
  2. Extracts token in priority order: `Authorization: Bearer <token>` → `X-Webhook-Token` → `X-API-Key` → input `token` → `secret_token` → `api_key`.
  3. If `$webhook->secret_token` is set, checks with `hash_equals()`. Failures increment `failure_count`, log masked token to `inbound-webhooks` channel, insert `InboundWebhookLog` (401), and return 401.
  4. Rejects empty/non-array payload with 400.
  5. Updates `last_called_at` and saves raw `last_payload` for the admin mapping UI.
  6. Maps fields via `mapping_rules` (fallback keys: `full_name`, `phone_number`, `course`, `notes`, `gender`, `dob`, `address`, `qualification`, `referral`, `email`). Supports dot notation (`data.user.name`) and single conditional array lookup (`fields[type=contact].answer.first_name`).
  7. Requires both `student_name` and `phone_number` (422 if missing).
  8. Deduplicates by last 10 numeric digits of `phone_number` in `enquiries` created within the last 24 hours (returns 200 with `"Duplicate lead ignored. Recieved within last 24h."`).
  9. Resolves `course_id` (numeric ID check, then `name LIKE` or `code LIKE`).
  10. Assigns counselor via `LeadDistributionService::getNextCounselorId()` if `auto_assign` is true, else `assigned_to_user_id ?? created_by`.
  11. Creates `Enquiry` with `status = 'New'` and `next_follow_up_date = today + auto_followup_days`. Increments `success_count`, writes `InboundWebhookLog` with `enquiry_id`, returns 201.
- **Retries**: No automated retry queue exists for either outbound (`UniversalWebhookListener` defines `$maxRetries = 3` and `$retryDelay = 10` but never uses them) or inbound webhooks. Failed outbound calls must be manually replayed via `POST /admin/webhooks/logs/{call}/replay`.

### 4.5 Dynamic OpenAPI Spec Generation
- `ApiDocumentationController::json()` iterates `Route::getRoutes()->getRoutes()`, filtering URIs starting with `api/v1`.
- Converts optional params `{id?}` → `{id}` and strips `HEAD`/`OPTIONS`.
- Tags routes: `Public & Webhooks`, `Authentication`, `Staff - <Group>`, or `Student Portal`.
- Determines `security` by presence of `auth:sanctum` middleware.
- Extracts middleware hints (`abilities:`, `role:`, `permission:`, `role_or_permission:`, `throttle:`) into operation `description`.
- Reflects controller method PHPDoc (line 1 = `summary`, rest = `description`).
- Extracts validation rules by instantiating type-hinted `FormRequest` subclasses (`new $className` → `rules()`). Falls back to PHP `token_get_all()` parsing of literal `$request->validate([...])` calls.
- Maps rules to JSON Schema (`integer`, `number`, `boolean`, `array`, `email`, `date`, `binary` triggering `multipart/form-data`, `in:` → `enum`, `nullable`).
- Returns OpenAPI `3.0.3` JSON with two servers (`url('/')` and `https://uvchm.digicloudify.com`), `bearerAuth`, `ApiSuccess`, and `ApiError`.

### 4.6 App Config & Public Catalog
- `AppConfigController::show()` reads 6 keys from `settings` table with safe defaults (`1.0.0`, `''`, `false`, `75`) and returns `ApiResponse::ok(...)`.
- `PublicCatalogController::index()` returns published `LearningCourse` items ordered by `id` with `modules_count`. `show()` checks `is_published` (404 via `ApiResponse::fail('NOT_FOUND', ..., 404)`) and eager-loads `modules.lessons`.

---

## 5. Options & Configurations

| Source | Key / Column | Default | Purpose |
|---|---|---|---|
| `webhooks` | `timeout_seconds` | `30` | HTTP timeout (UI validation 5–120s) |
| `webhooks` | `retry_count` | `0` | Unused retry counter |
| `webhooks` | `consecutive_failures` | `0` | Failures since last success (`>= 3` flagged as `failing` in stats) |
| `webhooks` | `auto_disable_after_failures` | `true` | Auto-deactivate on threshold breach |
| `webhooks` | `max_failures_before_disable` | `10` | Threshold (UI validation 1–50) |
| `webhooks` | `headers` | `null` | JSON array of custom HTTP headers |
| `inbound_webhooks` | `source_name` | `'Web App'` | Default `Enquiry.source` |
| `inbound_webhooks` | `auto_followup_days` | `0` | Days added to today for `next_follow_up_date` |
| `inbound_webhooks` | `auto_assign` | (missing column!) | Round-robin counselor assignment flag |
| `settings` | `biometric_api_key` | `null` | HMAC secret for `Api\WebhookController::handleBiometric` |
| `settings` | `facebook_lead_webhook_token` | env `WEBHOOK_TOKEN` / hardcoded fallback | Token for `/api/webhooks/external-leads` |
| `settings` | `fb_lead_*_field`, `fb_lead_default_followup_days` | `full_name`, `phone_number`, etc., `0` | External leads field mapping |
| `settings` | `mobile_student_min_version`, `mobile_student_latest_version` | `'1.0.0'` | Student app version config |
| `settings` | `mobile_staff_min_version`, `mobile_staff_latest_version`, `staff_apk_url` | `'1.0.0'`, `''` | Staff app version & APK URL |
| `settings` | `mobile_maintenance_mode` | `false` | Boolean maintenance flag |
| `settings` | `attendance_threshold` | `75` | Minimum attendance % |
| `config/logging.php` | `webhook-events` | `single`, `storage/logs/webhook-events.log`, `LOG_WEBHOOK_EVENTS_LEVEL` (`info`) | Outbound webhook logs |
| `config/logging.php` | `inbound-webhooks` | `daily`, `storage/logs/inbound-webhooks.log`, `LOG_INBOUND_WEBHOOKS_LEVEL` (`info`), 30 days | Inbound webhook logs |
| env | `GOOGLE_DRIVE_FOLDER_ID` | `null` | Fallback Drive folder ID for `backup:upload-gdrive` |
| filesystem | `storage/app/google/service-account.json` | required | Google Drive service account credentials |

### Console Commands
- **`events:discover`** (`App\Console\Commands\DiscoverEvents`): Injects `WebhookEventDiscoveryService`, calls `discoverAllEvents()`. Options: `--json` (pretty-printed JSON), `--category=` (case-insensitive substring on category key), `--search=` (substring on key/`name`/`description`), `--type=` (exact match: `eloquent`, `custom`, `annotation`), `--export=` (writes JSON to `storage/exports/{filename}`), `--stats` (table: Total Events, Categories, Auto-discovered, Manual Events), `--validate` (warns on missing `description` or `category.name`, errors if event key fails `/^[a-z0-9._-]+$/`).
- `webhooks:sync` (`--force`, `--dry-run`, `--clean`, `--stats`)
- `webhooks:health-check` (`--test`)
- `webhook:daily-summary` (`--date=`, `--test`, `--force`, `--debug`) — scheduled `17:00` Mon–Sat
- `webhook:send-birthday` (`--date=`) — scheduled `09:00` daily
- **`backup:upload-gdrive`** (`App\Console\Commands\UploadToGoogleDrive`): Authenticates via **service account JSON** (`storage/app/google/service-account.json`, scope `Drive::DRIVE`, app name `'UVCHM Portal Backup'`). Scans `storage/app/UVCHM Portal` for `*.{zip,gz,tar.gz}` (Spatie backup directory). Options: `--file=`, `--all`, `--recent` (default, last 24h), `--small-only` (≤ 50 MB). Always skips files > 50 MB. Finds/creates folder `'UVCHM Portal Backups'` (fallback: `env('GOOGLE_DRIVE_FOLDER_ID')`). Uses multipart upload (`file_get_contents`) for files `< 5 MB` and resumable chunked upload (`Google\Http\MediaFileUpload`, 1 MB chunks, `setDefer(true)`) for `5–50 MB`. Updates existing file if same name already exists in target folder. Appends summary to `storage/logs/gdrive-uploads.log` (`FILE_APPEND | LOCK_EX`) and returns exit code `1` if any upload failed.

---

## 6. User Workflows

1. **Create & Test Outbound Webhook**: Admin navigates to `/admin/webhooks/create` → selects discovered event → enters URL/description → saves (auto-generates `signing_secret` and `secret_key`) → clicks Test → inspects `webhook_calls` log → optionally replays failed calls.
2. **Sync Discovered Events**: Developer/Admin runs `php artisan webhooks:sync --dry-run` to inspect diffs → runs `php artisan webhooks:sync --clean` to update caches and optionally disable webhooks referencing obsolete event names.
3. **Configure Dynamic Inbound Lead Webhook**: Admin creates webhook at `/admin/inbound-webhooks/create` (gets generated `slug` and `secret_token`) → external form posts a sample payload to `POST /api/v1/webhooks/{slug}` → admin opens detail page to view `last_payload` → maps JSON keys to enquiry fields → saves mapping → subsequent posts create `Enquiry` rows automatically.
4. **Explore API Docs**: Any developer opens `/api-docs` (no login) or admin opens `/admin/api-documentation`, which fetches `/api-docs/json` dynamically.
5. **Upload Backups to Google Drive**: Operator runs `php artisan backup:upload-gdrive --recent --small-only` to push archives ≤ 50 MB to Drive and record summary in `storage/logs/gdrive-uploads.log`.

---

## 7. Input & Output

- **Outbound Webhook Payload (`EloquentWebhookEvent`)**: JSON with `event`, `event_id` (`evt_<uniqid>`), `timestamp` (ISO), `app_name`, `environment`, `data`. Sent with headers `X-App-Signature`, `X-Event-Type`, `X-Event-ID`, `X-Webhook-Source`, `User-Agent`, `Content-Type: application/json`, plus custom `headers`.
- **Daily Summary Payload**: JSON with `date`, `report_day`, `report_generated_at`, `payments` (`total_amount`, `total_payers`, `calculation_method`), `attendance` (`present`, `absent`, `total_students`, `attendance_percentage`, `calculation_method`/`notes`), `metadata`. Sent with `X-Webhook-Event: daily.summary`, `X-Webhook-Delivery`, and `X-Webhook-Signature: sha256=...`.
- **Dynamic Inbound (`POST /api/v1/webhooks/{slug}`)**: Any JSON/form payload. Responses: `201 {message, enquiry_id}`, `200` (duplicate), `400` (invalid/empty), `401` (unauthorized with `error` and `tip`), `404` (not found/inactive), `422` (missing name/phone), `500`.
- **External Leads (`POST /api/webhooks/external-leads`)**: JSON/form payload with `X-Webhook-Token` or `token`. Responses: `201 {message, enquiry_id, assigned_to}`, `401`, `422` (echoes `received` payload), `500`.
- **Biometric (`handleBiometric`)**: JSON `{EmployeeCode, LogDateTime}` + `X-App-Signature`. Responses: `200`, `401`, `404`, `422`, `500`.
- **App Config (`GET /api/v1/app-config`)**: `ApiResponse::ok({student, staff, maintenance_mode, attendance_threshold})`.
- **Public Catalog (`GET /api/v1/catalog`, `/catalog/{course}`)**: `ApiResponse::ok(...)` or `404 NOT_FOUND`.
- **OpenAPI Spec (`GET /api-docs/json`)**: OpenAPI `3.0.3` JSON document.

---

## 8. Validations & Error Handling

- **Admin Outbound Store/Update**: `url` required, valid URL, unique per `event_name` (ignoring self on update); `event_name` required, `Rule::in(...)` discovered event keys; `description` nullable string max 500; `timeout_seconds` nullable int 5–120; `is_active` boolean; (update only) `max_failures_before_disable` nullable int 1–50, `auto_disable_after_failures` boolean.
- **Admin Outbound Bulk Action**: `action` in `activate,deactivate,delete,test`; `webhook_ids` required array of existing `webhooks.id`.
- **Admin Inbound Store/Update**: `name` required string max 255; `slug` nullable (store) / required (update) unique on `inbound_webhooks`; `auto_followup_days` required int `min:0`; `auto_assign` boolean (store only); `assigned_to_user_id` nullable exists `users,id`.
- **Error Handling**:
  - `UniversalWebhookListener` catches exceptions per webhook and globally, logs to `webhook-events`, records `status_code = 0` in `webhook_calls`, and calls `markAsFailed()`.
  - `WebhookPayloadBuilder` catches exceptions and emits a `system.error` payload.
  - `ApiDocumentationController` wraps `FormRequest` instantiation in `try/catch (Throwable)` and returns `[]` if construction fails.
  - `Admin\WebhookController` wraps `index`, `create`, `show`, `edit`, `update`, `toggle`, `test`, `replay` in `try/catch` with hardcoded fallback arrays.
  - `InboundWebhookController` logs all failures to `inbound-webhooks` channel (masking tokens with `Str::mask($token, '*', 2, -2)`) and persists `InboundWebhookLog`.

---

## 9. Roles & Permissions

| Area | Exact Spatie Role / Permission |
|---|---|
| Public API docs (`/api-docs`, `/api-docs/json`) | None (public) |
| Public `/api/v1/app-config`, `/api/v1/catalog*` | None (public) |
| Public `/api/webhooks/external-leads`, `/api/v1/webhooks/{slug}` | None (token-checked in controller) |
| Admin Webhooks, Inbound Webhooks, Admin API Docs | `auth` + `permission:view backend` + `permission:manage settings` |
| Admin Webhook Status (`/admin/webhooks/status`) | `auth` + `permission:view backend` + `role:admin\|super-admin` + `role:super-admin` *(double role middleware; effectively `super-admin` only)* |
| Staff API V1 `/api/v1/staff/webhooks*` | `auth:sanctum` + `abilities:staff` + `permission:manage settings` |
| Counselor dropdown in Inbound Webhooks | Users with role `admin`, `super-admin`, `college-admin`, or `counselor` and `status = 'active'` |

---

## 10. Dependencies & Integrations

- **Internal Models**: `Webhook`, `WebhookCall`, `InboundWebhook`, `InboundWebhookLog`, `Enquiry`, `Course`, `Student`, `Payment`, `StudentFee`, `StudentConcession`, `Attendance`, `Setting`, `LearningCourse`, `User`.
- **Internal Services**: `LeadDistributionService` (round-robin counselor assignment), `WebhookEventDiscoveryService`, `WebhookPayloadBuilder`, `WebhookSecurityService`.
- **External Libraries**: `google/apiclient` (`Google\Client`, `Google\Service\Drive`, `Google\Http\MediaFileUpload`) for Google Drive uploads; Laravel HTTP Client (Guzzle) for outbound webhooks.
- **Logging**: Custom `webhook-events` and `inbound-webhooks` channels in `config/logging.php`; `storage/logs/gdrive-uploads.log`; `storage/logs/daily-summary-webhook.log`; `storage/logs/birthday-webhooks.log`.

---

## 11. Database & Data Flow

### Tables
- **`webhooks`**: `id`, `event_name`, `description` (nullable text), `url`, `secret_key` (nullable), `signing_secret` (nullable, renamed from original `secret_key` in `2025_07_13`), `is_active` (default `true`), `retry_count` (default `0`), `timeout_seconds` (default `30`), `headers` (nullable json), `last_called_at`, `last_success_at`, `last_failure_at`, `consecutive_failures` (default `0`), `auto_disable_after_failures` (default `true`), `max_failures_before_disable` (default `10`), `timestamps`. Indexes: `(event_name, is_active)`, `last_called_at`.
- **`webhook_calls`**: `id`, `webhook_id` (FK cascade delete), `success` (bool, default `false`), `status_code` (nullable int), `payload` (json), `response_body` (nullable text), `execution_time_ms` (nullable unsigned int), `timestamps`.
- **`inbound_webhooks`**: `id`, `name`, `slug` (unique), `secret_token` (nullable), `mapping_rules` (nullable json), `last_payload` (nullable json), `is_active` (bool, default `true`), `source_name` (default `'Web App'`), `auto_followup_days` (int, default `0`), `description` (nullable text), `created_by` (nullable FK `users` set null), `assigned_to_user_id` (nullable FK `users` null on delete), `last_called_at`, `success_count` (int, default `0`), `failure_count` (int, default `0`), `timestamps`. *(Note: `2026_03_29_175931_add_auto_assign_to_inbound_webhooks_table.php` is empty — no `auto_assign` column exists in migrations.)*
- **`inbound_webhook_logs`**: `id`, `inbound_webhook_id` (FK cascade delete), `payload` (nullable json), `status_code` (nullable int), `error_message` (nullable text), `ip_address` (nullable), `method` (nullable), `enquiry_id` (nullable FK `enquiries` set null), `timestamps`.

### Data Flow Summary
- **Outbound**: `Model (WebhookEnabled)` → `EloquentWebhookEvent` → `UniversalWebhookListener` → `WebhookPayloadBuilder` → HTTP POST + HMAC → `webhook_calls` + `webhooks` health counters.
- **Inbound**: External Provider → `POST /api/v1/webhooks/{slug}` → Token Check → `last_payload` saved → Mapping + 24h Phone Dedup → Course Match + Counselor Assignment → `enquiries` insert → `inbound_webhook_logs` insert.

---

## 12. Edge Cases

- **Double secret columns**: `Webhook::boot()` auto-fills `secret_key` while `Admin\WebhookController::store()` sets `signing_secret` — a webhook ends up with two different secrets.
- **Wildcard webhooks (`*`)**: `Admin\WebhookController::store()` and `update()` validate `event_name` against `array_keys(Webhook::getAvailableEvents())`, which does **not** include `*`, blocking wildcard creation via the UI even though `UniversalWebhookListener` and `Webhook::scopeForEvent()` support it.
- **Missing `timeout_seconds` on create**: `Admin\WebhookController::store()` validates `timeout_seconds` but omits it from `Webhook::create([...])` (always defaults to `30`).
- **Missing `auto_assign` column**: `2026_03_29_175931_add_auto_assign_to_inbound_webhooks_table.php` has empty `up()`/`down()` methods, yet `InboundWebhook`, `Admin\InboundWebhookController`, and `Api\InboundWebhookController` read/write `auto_assign`.
- **Advanced path syntax**: `resolveAdvancedPath()` only matches a single `[key=value]` condition per dot segment; nested brackets or multiple predicates are unsupported.
- **Duplicate check scope**: `InboundWebhookController::handle()` checks `LIKE "%{$searchSuffix}"` on `enquiries.phone_number` across **all** enquiries from the last 24h regardless of webhook source.
- **Unauthenticated `FormRequest` instantiation**: Any API `FormRequest` whose constructor or `rules()` accesses `$this->user()` will throw and silently yield empty docs in `ApiDocumentationController`.
- **Google Drive >50 MB**: Files over 50 MB are skipped by `backup:upload-gdrive` regardless of flags.
- **Sync listener latency**: Because `UniversalWebhookListener` does not implement `ShouldQueue`, slow/timing-out webhook endpoints block the user's HTTP request up to `timeout_seconds` per webhook.

---

## 13. Existing Functionality Verification

### Feature Checklist
- [x] Outbound webhook CRUD, toggle, test, logs, replay (Web Admin)
- [x] Automatic Eloquent event dispatch via `WebhookEnabled` trait (39 models)
- [x] Reflection-based event discovery (`events:discover`, `webhooks:sync`)
- [x] Scheduled webhooks (`webhook:daily-summary`, `webhook:send-birthday`, `attendance:send-daily-absent-webhook`)
- [x] Dynamic inbound webhooks with mapping UI, dedup, and logs
- [x] External leads webhook (`/api/webhooks/external-leads`)
- [x] Dynamic OpenAPI 3.0.3 spec (`/api-docs`, `/api-docs/json`, `/admin/api-documentation`)
- [x] Mobile app config (`/api/v1/app-config`) & public catalog (`/api/v1/catalog*`)
- [x] Google Drive backup upload (`backup:upload-gdrive`)

### Discrepancies, Bugs & Gaps
1. **Broken Staff API webhook endpoints (`StaffSystemAdminController.php`)**:
   - `webhooks()` queries non-existent columns `name` and `events` on `webhooks`.
   - `showWebhook()` calls `makeHidden(['secret'])` instead of `['secret_key', 'signing_secret']`, **leaking signing secrets**.
   - `storeWebhook`, `updateWebhook`, `destroyWebhook`, `webhookLogs`, etc. delegate directly to `Admin\WebhookController`, returning Blade views/redirects instead of JSON `ApiResponse` envelopes.
   - `routes/api_v1_staff.php` lines 243–244 and `routes/web.php` lines 972–975 have doubled URL prefixes (`/webhooks/admin/webhooks/...`).
2. **Dual secret columns & inconsistent HMAC headers**: Both `secret_key` and `signing_secret` exist (due to `2025_07_13` rename followed by `2025_07_29` re-add). `UniversalWebhookListener`/`test`/`replay`/`WebhookSecurityService` use `X-App-Signature` (raw hex), while `SendDailySummaryWebhook` uses `X-Webhook-Signature: sha256=...` and prefers `secret_key` over `signing_secret`. `WebhookHealthCheck` checks and uses `secret_key`.
3. **Empty migration for `inbound_webhooks.auto_assign`**: `2026_03_29_175931_add_auto_assign_to_inbound_webhooks_table.php` does nothing, causing a schema mismatch with model/controller code.
4. **Bugs in `App\Models\Webhook`**:
   - `getEventInfo()` references undefined variable `$events`.
   - `getSuggestedEvents()` is `static` but calls `$this->getMatchReason(...)`.
   - `scopeHealthy()` compares `consecutive_failures < 'max_failures_before_disable'` as a string literal instead of `whereColumn()`.
5. **Unimplemented retries & synchronous dispatch**: `UniversalWebhookListener` defines `$maxRetries = 3` and `$retryDelay = 10` but never retries and does not implement `ShouldQueue`.
6. **Hardcoded fallback token**: `Api\WebhookController::handleExternalLeads()` falls back to a hardcoded token literal if neither setting nor `WEBHOOK_TOKEN` env var is set.
7. **Unrouted controller actions**: `Admin\WebhookController` defines `bulkAction()`, `export()`, `analytics()`, and `healthCheck()` with no routes registered in `routes/web.php`.
8. **Cache key mismatch in `webhooks:sync`**: `SyncWebhookEvents::clearEventCaches()` forgets `webhook_available_events` and `webhook_events_by_category`, but `WebhookEventDiscoveryService` reads `webhook_available_events_v3` and `webhook_events_by_category_v3`.
9. **Missing `secret_token` masking / rotation UI & unlogged inbound body policy**: `Admin\InboundWebhookController` has no token regeneration endpoint; `InboundWebhookController` persists full raw payloads in both `inbound_webhooks.last_payload` and `inbound_webhook_logs.payload`.
10. **Double role middleware on `/admin/webhooks/status`**: Both `role:admin|super-admin` and `role:super-admin` are attached, making `admin` unable to access it.
11. **`Webhook` and `WebhookCall` use `WebhookEnabled`**: Prevented from looping only by `Str::contains($eventName, 'webhook')` in `UniversalWebhookListener::shouldSkipEvent()`, though the trait still fires `EloquentWebhookEvent` on every webhook log insert.
12. **Path traversal & `env()` issues in `events:discover` and `backup:upload-gdrive`**:
    - `DiscoverEvents::exportResults()` writes to `storage_path("exports/{$filename}")` without `basename()` sanitization.
    - `UploadToGoogleDrive::getBackupFiles()` concatenates `--file=` directly onto `storage_path('app/UVCHM Portal')` without `basename()` sanitization.
    - `UploadToGoogleDrive::getOrCreateBackupFolder()` calls `env('GOOGLE_DRIVE_FOLDER_ID')` directly (returns `null` when `config:cache` is active) and interpolates `$fileName` / `$folderName` into Drive query strings without escaping single quotes.
    - `UploadToGoogleDrive` uses a Google **service account** (`storage/app/google/service-account.json`) and scans `storage/app/UVCHM Portal` (updating duplicate filenames), diverging from Module 15's `BackupService` which uses **OAuth 2.0 tokens** stored in `settings` and scans `storage/app/backups` (skipping duplicates).
