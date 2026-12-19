# Module 12: Notifications, Announcements & Communications — Micro-Level Functional Specification

> **Repository:** UVCHM College ERP (Laravel 11, PHP 8.2+)
> **Scope:** In-app notifications (web & mobile), real-time broadcasting (Pusher/Echo), FCM push notifications, device token lifecycle, announcements (immediate & scheduled), WhatsApp & SMS integrations, automated webhooks (birthday & daily summary), and notification cleanup.
> **Source of truth:** Actual PHP/route/config/migration files inspected directly from the repository. No `.env` or secret files were read.

---

## 1. Module Overview

Module 12 provides **two parallel notification architectures** plus **multi-channel outbound messaging**:

1. **Web Admin / Legacy System Notification Stack**
   - Stored in `system_notifications` via `App\Models\SystemNotification`.
   - Audience targeting via JSON columns (`sent_to_roles`, `sent_to_users`) and optional `user_id`.
   - Read state tracked per record in a JSON array (`read_by`).
   - Optionally broadcasts real-time events via `App\Events\RealTimeNotification` (when `config('app.broadcasting_enabled', false)` is `true`).
   - Managed through `Admin\NotificationController`, `Admin\NotificationManagementController`, and `Admin\NotificationSettingsController`.

2. **Mobile & Modern Unified Notification Stack**
   - Stored in Laravel's polymorphic `notifications` table via `Illuminate\Notifications\DatabaseNotification`.
   - Dispatched via `NotificationService::notify()`, which writes the inbox row and queues `App\Jobs\SendPush` (`ShouldQueueAfterCommit`) to Firebase Cloud Messaging (FCM HTTP v1) via `App\Services\Push\FcmSender`.
   - Respects per-recipient polymorphic `NotificationPreference` rows (with unmutable categories) and `Asia/Kolkata` quiet hours (21:00–07:00).
   - Tracks device registrations and push enablement in `device_tokens` (`App\Models\DeviceToken`).
   - Consumed by both Student (`/api/v1/...`) and Staff (`/api/v1/staff/...`) APIs via `Api\V1\NotificationController` and `Api\V1\StaffDeviceController`.

3. **Targeted Announcements**
   - Stored in `announcements` (`App\Models\Announcement`).
   - Supports immediate or scheduled dispatch (`send_at` parsed in `Asia/Kolkata`, stored UTC).
   - Targets students (by `batches`, `courses`, or `all`, excluding `status = 'dropout'`) and staff/users (by Spatie `roles` or `all`).
   - Managed via `Admin\AnnouncementWebController`, `Api\V1\StaffAnnouncementController`, and scheduled command `announcements:send-due`.

4. **Student & Parent Event Alerts**
   - `App\Services\Push\StudentParentAlertService` sends dual-audience alerts (`absent`, `low_attendance`, `fee_due`, `payment_receipt`) to both the `Student` and all active `ParentContact` records.

5. **External Outbound Communications & Webhooks**
   - **WhatsApp Cloud API**: `App\Services\WhatsAppService` (payment reminder & OTP templates).
   - **SMS**: `App\Services\SMSService` implementing `App\Contracts\OtpSmsFallback` (transactional reminders & OTP fallback).
   - **Scheduled Webhooks**: `webhook:daily-summary` (Mon–Sat 17:00) and `webhook:send-birthday` (daily 09:00).

---

## 2. Features & Sub-Features

| Feature Area | Sub-Features | Primary Entry Points |
|---|---|---|
| **Web User Notifications** | Inbox listing with filters (`category`, `type`, `priority`), recent unread dropdown (top 5), unread count badge, single/bulk mark-as-read, detail view (auto-marks read), preferences/dashboard/settings views | `Admin\NotificationController` |
| **Admin Notification Management** | Management dashboard (KPIs + category/priority breakdowns), filtered list (`category`, `priority`, `type`, `date_from`, `date_to`, `unread_only`), detail view, test notification runner (`all`, `financial`, `academic`, `system`, `attendance`), CSV export (unrouted), bulk mark-all-read (unrouted) | `Admin\NotificationManagementController` |
| **Notification Settings & Preferences** | Global settings (`email_notifications`, `sms_notifications`, `push_notifications`, `sound_notifications`, `fee_reminder_days`, `minimum_attendance_percentage`), user-level preferences CRUD, reset to defaults | `Admin\NotificationSettingsController` |
| **Mobile/API Notifications** | Cursor-paginated inbox (`unread` filter), unread count, dashboard summary (count + 10 recent), mark single read (by path param or body), mark all read, push preference read/update (with unmutable category enforcement) | `Api\V1\NotificationController` |
| **Device Token Lifecycle** | Register/reassign FCM token per `(tokenable, device_id, app)`, unregister FCM token (logout/opt-out), list own staff devices, revoke own staff device, admin list/revoke staff devices with activity log + push alert | `Api\V1\NotificationController`, `Api\V1\StaffDeviceController` |
| **Announcements** | List paginated announcements (with creator), create immediate or scheduled announcement targeting `all` / `batches` / `courses` / `roles`, selectable push channel, push delivery stats (sent/delivered/failed/active/notifications_off), minute-level scheduler for due announcements | `Admin\AnnouncementWebController`, `Api\V1\StaffAnnouncementController`, `SendScheduledAnnouncements` |
| **Real-Time Broadcasting** | Broadcast `notification.new` to public `notifications`, private `user.{userId}`, and private `role.{role}` channels | `App\Events\RealTimeNotification`, `routes/channels.php` |
| **Push Delivery (FCM v1)** | OAuth2 RS256 JWT assertion cached 55 min, FCM HTTP v1 message send with Android priority/channel/badge/collapse tag, auto-cleanup of `UNREGISTERED` tokens, `notification_logs` auditing | `App\Jobs\SendPush`, `App\Services\Push\FcmSender` |
| **Student & Parent Alerts** | Dual push/in-app alerts for `absentToday`, `lowAttendance`, `feeDue`, `paymentRecorded` | `App\Services\Push\StudentParentAlertService` |
| **WhatsApp Messaging** | Meta Graph API template send for `payment_reminder` and `otp_verification`, India (+91) phone normalization | `App\Services\WhatsAppService` |
| **SMS Messaging** | Transactional SMS reminder & OTP fallback (`OtpSmsFallback`), 10-digit Indian phone normalization | `App\Services\SMSService` |
| **Automated Webhooks & Maintenance** | Daily summary webhook (payments + attendance, Mon–Sat 17:00), student birthday webhook (daily 09:00), notification table cleanup (daily 04:00) | `SendDailySummaryWebhook`, `SendBirthdayWebhook`, `routes/console.php` |

---

## 3. Functional Logic

### 3.1 Web Routes (`routes/web.php`)

#### Authenticated User Notification Group (Duplicate — lines 220–227)
| Method & URI | Route Name | Action | Notes |
|---|---|---|---|
| `GET /notifications` | `notifications.index` | `Admin\NotificationController@index` | Filterable paginated inbox |
| `GET /notifications/recent` | `notifications.recent` | `Admin\NotificationController@recent` | JSON, top 5 unread + count |
| `POST /notifications/mark-read` | `notifications.mark-read` | `Admin\NotificationController@markAsRead` | **Mismatch:** method expects `$id` path parameter |
| `POST /notifications/mark-all-read` | `notifications.mark-all-read` | `Admin\NotificationController@markAllAsRead` | JSON bulk mark read |
| `GET /notifications/dashboard` | `notifications.user-dashboard` | `Admin\NotificationController@dashboard` | Renders `admin.notifications.dashboard` |
| `GET /notifications/settings` | `notifications.settings` | `Admin\NotificationController@settings` | Renders `admin.notifications.settings` |

#### Authenticated & Verified User Notification Group (`['auth', 'verified']`, lines 1290–1305)
| Method & URI | Route Name | Action |
|---|---|---|
| `GET /notifications` | `notifications.index` | `Admin\NotificationController@index` |
| `GET /notifications/{notification}` | `notifications.show` | `Admin\NotificationController@show` (`[0-9]+`) |
| `GET /notifications/unread-count` | `notifications.unread-count` | `Admin\NotificationController@getUnreadCount` |
| `GET /notifications/recent` | `notifications.recent` | `Admin\NotificationController@recent` |
| `POST /notifications/{notification}/read` | `notifications.mark-as-read` | `Admin\NotificationController@markAsRead` (`[0-9]+`) |
| `POST /notifications/mark-all-read` | `notifications.mark-all-read` | `Admin\NotificationController@markAllAsRead` |
| `GET /notifications/preferences` | `notifications.preferences` | `Admin\NotificationController@preferences` |
| `POST /notifications/preferences` | `notifications.preferences.update` | `Admin\NotificationController@updatePreferences` |

#### Admin Notification Settings (lines 889–891, `permission:manage settings`)
| Method & URI | Route Name | Action |
|---|---|---|
| `GET .../notifications/settings` | `notifications.settings` | `Admin\NotificationSettingsController@index` |
| `POST .../notifications/settings` | `notifications.settings.update` | `Admin\NotificationSettingsController@update` |

#### Admin Notification Management (`prefix('admin/notifications')`, `['auth', 'permission:view backend']`, lines 1308–1341)
| Method & URI | Route Name | Action | Extra Middleware |
|---|---|---|---|
| `GET /admin/notifications` | `admin.notifications.dashboard` | `NotificationManagementController@dashboard` | — |
| `GET /admin/notifications/list` | `admin.notifications.index` | `NotificationManagementController@index` | — |
| `GET /admin/notifications/{notification}` | `admin.notifications.show` | `NotificationManagementController@show` | `[0-9]+` |
| `GET /admin/notifications/admin-unread-count` | `admin.notifications.admin-unread-count` | Closure returning `SystemNotification::getUnreadCountForUser(auth()->id())` | — |
| `POST /admin/notifications/test` | `admin.notifications.test` | `NotificationManagementController@sendTestNotification` (**missing method** — controller defines `testNotifications`) | `permission:manage settings` |
| `GET /admin/notifications/settings` | `admin.notifications.settings` | `NotificationSettingsController@index` | `permission:manage settings` |
| `POST /admin/notifications/notifications/settings/update` | `admin.notifications.notifications.settings.update` | `NotificationSettingsController@update` (**double prefix**) | `permission:manage settings` |
| `POST /admin/notifications/settings/preferences` | `admin.notifications.settings.preferences` | `NotificationSettingsController@updateUserPreferences` | `permission:manage settings` |
| `POST /admin/notifications/settings/reset` | `admin.notifications.settings.reset` | `NotificationSettingsController@resetPreferences` | `permission:manage settings` |

#### Admin Announcements (`prefix('admin/announcements')`, `['auth', 'permission:send announcements']`, lines 1343–1346)
| Method & URI | Route Name | Action |
|---|---|---|
| `GET /admin/announcements` | `admin.announcements.index` | `Admin\AnnouncementWebController@index` |
| `POST /admin/announcements` | `admin.announcements.store` | `Admin\AnnouncementWebController@store` |

#### Other Related Web Routes
- `POST /students/{student}/reset-device` → `StudentController@resetDevice` (line 474).
- `DELETE /users/{user}/devices/{device}` → `UserController@revokeDevice` (`permission:manage users`, line 829).
- `POST /admin/webhooks/test-daily-summary` & `POST /admin/webhooks/send-daily-summary` → `WebhookController` (lines 972–976).
- `POST test-notification` → stub closure returning `{"success": true, "message": "Test notification sent!"}` (`auth`, lines 1528–1530).

### 3.2 Student / Parent / Learner API Routes (`routes/api_v1.php`)

| Method & URI | Route Name | Action |
|---|---|---|
| `POST /api/v1/.../device/fcm-token` | `device.fcm-token.store` | `Api\V1\NotificationController@registerFcmToken` |
| `DELETE /api/v1/.../device/fcm-token` | `device.fcm-token.destroy` | `Api\V1\NotificationController@unregisterFcmToken` |
| `GET /api/v1/notifications` | `notifications.index` | `Api\V1\NotificationController@index` |
| `GET /api/v1/notifications/unread-count` | `notifications.unread-count` | `Api\V1\NotificationController@unreadCount` |
| `GET /api/v1/notification-preferences` | `notification-preferences.show` | `Api\V1\NotificationController@preferences` |
| `POST /api/v1/notifications/{id}/read` | `notifications.read` | `Api\V1\NotificationController@markRead` |
| `POST /api/v1/notifications/read-all` | `notifications.read-all` | `Api\V1\NotificationController@markAllRead` |
| `PUT /api/v1/notification-preferences` | `notification-preferences.update` | `Api\V1\NotificationController@updatePreferences` |

### 3.3 Staff API Routes (`routes/api_v1_staff.php`)

| Method & URI | Route Name | Action | Middleware |
|---|---|---|---|
| `GET /api/v1/staff/devices` | `devices.index` | `StaffDeviceController@myDevices` | `auth:sanctum` + staff |
| `DELETE /api/v1/staff/devices/{device}` | `devices.destroy` | `StaffDeviceController@revokeMyDevice` | `auth:sanctum` + staff |
| `GET /api/v1/staff/users/{user}/devices` | `users.devices.index` | `StaffDeviceController@userDevices` | `permission:manage users` |
| `DELETE /api/v1/staff/users/{user}/devices/{device}` | `users.devices.destroy` | `StaffDeviceController@revokeUserDevice` | `permission:manage users` |
| `POST /api/v1/staff/devices/fcm-token` | `devices.fcm-token.store` | `NotificationController@registerFcmToken` | `auth:sanctum` + staff |
| `DELETE /api/v1/staff/devices/fcm-token` | `devices.fcm-token.destroy` | `NotificationController@unregisterFcmToken` | `auth:sanctum` + staff |
| `GET /api/v1/staff/notifications` | `notifications.index` | `NotificationController@index` | `auth:sanctum` + staff |
| `GET /api/v1/staff/notifications/dashboard` | `notifications.dashboard` | `NotificationController@dashboard` | `auth:sanctum` + staff |
| `GET /api/v1/staff/notifications/recent` | `notifications.recent` | `NotificationController@recent` | `auth:sanctum` + staff |
| `GET /api/v1/staff/notifications/unread-count` | `notifications.unread-count` | `NotificationController@unreadCount` | `auth:sanctum` + staff |
| `GET /api/v1/staff/notifications/preferences` | `notifications.preferences.show` | `NotificationController@preferences` | `auth:sanctum` + staff |
| `GET /api/v1/staff/notification-preferences` | `notification-preferences.show` | `NotificationController@preferences` | `auth:sanctum` + staff |
| `POST /api/v1/staff/notifications/{id}/read` | `notifications.read` | `NotificationController@markRead` | `auth:sanctum` + staff |
| `POST /api/v1/staff/notifications/mark-read` | `notifications.mark-read` | `NotificationController@markReadFromBody` | `auth:sanctum` + staff |
| `POST /api/v1/staff/notifications/read-all` | `notifications.read-all` | `NotificationController@markAllRead` | `auth:sanctum` + staff |
| `POST /api/v1/staff/notifications/mark-all-read` | `notifications.mark-all-read` | `NotificationController@markAllRead` | `auth:sanctum` + staff |
| `POST /api/v1/staff/notifications/preferences` | `notifications.preferences.update` | `NotificationController@updatePreferences` | `auth:sanctum` + staff |
| `PUT /api/v1/staff/notification-preferences` | `notification-preferences.update` | `NotificationController@updatePreferences` | `auth:sanctum` + staff |
| `GET /api/v1/staff/announcements` | `announcements.index` | `StaffAnnouncementController@index` | `permission:send announcements` |
| `POST /api/v1/staff/announcements` | `announcements.store` | `StaffAnnouncementController@store` | `permission:send announcements` |
| `GET /api/v1/staff/push/stats` | `push.stats` | `StaffAnnouncementController@pushStats` | `permission:manage settings` |

*(Additional admin proxy routes for system notification settings/list/test and daily summary webhooks are mapped to `StaffSystemAdminController` at lines 202–244.)*

### 3.4 Broadcast Channels (`routes/channels.php`)
- `user.{userId}`: `(int) $user->id === (int) $userId`
- `role.{role}`: `$user->hasRole($role)`
- `notifications`: `auth()->check()`

### 3.5 Scheduled Commands (`routes/console.php`)
| Command / Closure | Schedule | Timezone | Purpose |
|---|---|---|---|
| `announcements:send-due` (`SendScheduledAnnouncements`) | Every minute | `Asia/Kolkata` | Calls `AnnouncementService::dispatchDue()` |
| `webhook:daily-summary` (`SendDailySummaryWebhook`) | Daily 17:00, Mon–Sat (`days([1..6])`), `withoutOverlapping()` | App default | Sends payments + attendance summary to active `daily.summary` / `*` webhooks |
| `webhook:send-birthday` (`SendBirthdayWebhook`) | Daily 09:00 | App default | Fires `student.birthday` business event for active students with matching DOB |
| Notification cleanup closure | Daily 04:00 | App default | Deletes `SystemNotification` where `created_at < 3 days`, `user_id IS NOT NULL`, `read_by IS NOT NULL`; force-deletes all older than 30 days |
| `mentoring:send-reminders` | Every 15 minutes | `Asia/Kolkata` | Push reminders 1 hour before mentoring sessions |

### 3.6 Key Service Methods
- **`App\Providers\NotificationServiceProvider`**:
  - `register()` binds `App\Services\NotificationService` as a singleton in the service container (`$this->app->singleton(NotificationService::class, fn ($app) => new NotificationService)`). `boot()` is empty.
- **`App\Services\NotificationService`**:
  - `send(array $data)` — validates/sanitizes, creates `SystemNotification`, optionally dispatches `RealTimeNotification`.
  - `sendAcademicNotification($type, $data)` — supports `new_admission`, `low_attendance`, `batch_assigned` (default fallback for unknown types).
  - `sendSystemAlert($message, $priority = 'normal', $data = [])` — targets `['super-admin']`, sound enabled for `urgent`/`high`.
  - `processAttendanceNotification($student, $attendanceData = [])` — checks `low_attendance_threshold` setting (default 75), triggers `sendLowAttendanceNotification()`.
  - `notify(iterable|Model $recipients, string $type, string $title, string $body, array $data = [], string $channel = 'account', ?string $category = null, bool $mobilePush = true)` — creates `DatabaseNotification` (UUID) for each recipient and queues `SendPush::dispatch(...)->afterCommit()` if push is enabled.
  - `isPushEnabledFor(Model $recipient, string $category)` — unmutable categories always return `true`; otherwise defaults to `true` if no row exists.
  - `quietHoursReleaseTime(string $channel)` — returns next 07:00 `Asia/Kolkata` if current hour is `>= 21` or `< 7`, unless channel is in `exempt_channels`.
- **`App\Services\AnnouncementService`**:
  - `createAndMaybeDispatch(User $creator, array $data)` — parses `send_at` in `Asia/Kolkata` → stores UTC; dispatches immediately if `send_at` is null or `<= now()`.
  - `dispatchAnnouncement(Announcement $announcement)` — idempotent check on `sent_at !== null`, resolves unique recipients, calls `NotificationService::notify()`, updates `sent_at` and `recipients_count`.
  - `dispatchDue()` — queries due announcements (`sent_at IS NULL`, `send_at IS NOT NULL`, `send_at <= now()`), dispatches each in `send_at` order.
  - `pushStats()` — aggregates `NotificationLog` counts (`channel = 'push'`) and `DeviceToken` active vs `notifications_enabled = false` counts.
- **`App\Services\Push\FcmSender`**:
  - `send(...)` — fetches cached OAuth2 access token (RS256 JWT, 55-min cache keyed by `md5($clientEmail)`), posts to FCM v1 endpoint (`timeout(10)`), converts all `data` values to strings, classifies `404` / `UNREGISTERED` / `NOT_FOUND` as `unregistered = true`.
- **`App\Services\Push\StudentParentAlertService`**:
  - `absentToday(int $studentId)`, `lowAttendance(Student $student)`, `feeDue(Student $student, ?string $dueDate = null)`, `paymentRecorded(Student $student, ?string $receiptNumber = null)`.
  - Calls `notifyBoth()` which notifies the `Student` and all active `ParentContact` records (`is_active = true`), swallowing exceptions with `Log::warning`.
- **`App\Services\WhatsAppService`**:
  - `sendPaymentReminder(string $phoneNumber, string $message, array $data = [])` — sends Meta Graph API `payment_reminder` template (`en`).
  - `sendOtp(string $phoneNumber, string $code)` — sends `otp_verification` template (`en`).
- **`App\Services\SMSService`**:
  - `sendPaymentReminder(string $phoneNumber, string $message)` — HTTP `GET` to `$apiUrl` with `authkey`, `mobiles`, `message`, `sender`, `route=4`, `country=91`.
  - `sendOtp(string $phoneNumber, string $code)` — delegates to `sendPaymentReminder()` with 5-minute validity message.

---

## 4. Business Logic

### 4.1 Multi-Channel Routing
| Channel | Mechanism | Recipient Types | Triggered By |
|---|---|---|---|
| **In-App (Web)** | `system_notifications` table (`SystemNotification`) | Users & Spatie roles | `NotificationService::send()`, `sendAcademicNotification()`, `sendSystemAlert()`, `processAttendanceNotification()` |
| **Real-Time (Pusher/WS)** | `RealTimeNotification` event (`notification.new`) | Public `notifications`, private `user.{id}`, private `role.{role}` | `NotificationService::send()` when `config('app.broadcasting_enabled', false)` is `true` |
| **In-App (Mobile)** | `notifications` table (`DatabaseNotification`) | Any morphable model (`Student`, `ParentContact`, `User`) | `NotificationService::notify()` |
| **Push (FCM HTTP v1)** | Queued `SendPush` job → `FcmSender` | Any morphable with active `DeviceToken` (`fcm_token IS NOT NULL`, `revoked_at IS NULL`) | `NotificationService::notify()` when `$mobilePush === true` and `isPushEnabledFor()` is `true` |
| **WhatsApp** | Meta Cloud API template POST | Phone number (normalized to `91` + 10 digits) | `WhatsAppService::sendPaymentReminder()`, `sendOtp()` (called by `OtpService`) |
| **SMS** | HTTP GET transactional SMS (`route=4`) | 10-digit Indian phone number | `SMSService::sendPaymentReminder()`, `sendOtp()` (`OtpSmsFallback`) |
| **Email** | *Not implemented in `NotificationService`* | Student email (logged only) | `NotificationService::sendEmailNotification()` (stub) |
| **Outbound Webhooks** | HTTP POST with optional `X-Webhook-Signature: sha256=...` HMAC | Active `Webhook` records (`daily.summary`, `*`, `student.birthday`) | `SendDailySummaryWebhook`, `SendBirthdayWebhook` |

### 4.2 Preference Enforcement
- **Mobile push (`NotificationService::isPushEnabledFor`)**:
  - Checks `config('push.unmutable_categories')` (`urgent`, `fees`, `attendance`, `alerts`, `account`). If matched, push **cannot be muted** (always returns `true`).
  - `Api\V1\NotificationController::updatePreferences()` forcibly persists `enabled = true` for any category in `unmutable_categories`.
  - For mutable categories, defaults to `true` when no `NotificationPreference` record exists.
  - Queried polymorphically on `(notifiable_type, notifiable_id, notification_type='push', category)`.
- **Quiet Hours (`NotificationService::quietHoursReleaseTime`)**:
  - Active between **21:00 and 07:00** in `Asia/Kolkata`.
  - Non-exempt push jobs are delayed until `07:00` (`addDay()` if hour ≥ 21, same day if hour < 7).
  - Exempt channels: `config('push.quiet_hours.exempt_channels', ['urgent', 'alerts'])`.
- **Web Admin Settings (`Admin\NotificationSettingsController`)**:
  - Global toggles (`email_notifications`, `sms_notifications`, `push_notifications`, `sound_notifications`) and thresholds (`fee_reminder_days`, `minimum_attendance_percentage`) are persisted via `update_setting()`.
  - `low_attendance_threshold` (default `75`) is read by `NotificationService::processAttendanceNotification()` (note: different key name than `minimum_attendance_percentage` in `NotificationSettingsController`).

### 4.3 Device Token Lifecycle
1. **Registration (`registerFcmToken`)**:
   - Infers `app` as `'staff'` if `$user instanceof User`, else `'student'`.
   - **Single-owner invariant**: clears `fcm_token = null` on any *other* `(tokenable_type, tokenable_id, device_id, app)` holding the same token.
   - `updateOrCreate` on `(tokenable_type, tokenable_id, device_id, app)`, sets `notifications_enabled` (default `true`), `last_seen_at = now()`, `revoked_at = null`.
2. **Unregistration (`unregisterFcmToken`)**:
   - Sets `fcm_token = null` for matching owner + `app` (and optional `device_id`).
3. **Self/Admin Revocation (`StaffDeviceController::revokeDevice`)**:
   - Deletes the linked Sanctum `PersonalAccessToken` if `token_id` is set.
   - Updates `revoked_at = now()` and `token_id = null`.
   - Admin revocation additionally writes a Spatie activity log (`'Signed out staff device'`) and sends a push/in-app alert on channel `'alerts'` (`type: 'device_signed_out'`).
4. **Invalid Token Cleanup (`SendPush`)**:
   - If FCM responds with HTTP `404`, error code `UNREGISTERED`, or status `NOT_FOUND`, `SendPush` **hard-deletes** the `DeviceToken` row.

### 4.4 Announcement Targeting & Scheduling
- Audience JSON structure: `{ all?: bool, batches?: int[], courses?: int[], roles?: string[] }`.
- When `all = true`, targets all `Student` records where `status != 'dropout'` plus **all** `User` records.
- Otherwise unions:
  - `Student` in `batches` (`whereIn('batch_id', ...)->where('status', '!=', 'dropout')`)
  - `Student` in `courses` (`whereIn('course_id', ...)->where('status', '!=', 'dropout')`)
  - `User::role($roles)->get()`
- Recipients are deduplicated in memory by `"{morphClass}:{id}"`.
- `send_at` is interpreted as `Asia/Kolkata` and stored as UTC. If null or in the past, dispatches immediately. Otherwise `announcements:send-due` picks it up every minute.

### 4.5 Alert Deduplication & Throttling
- **Announcements**: `dispatchAnnouncement()` checks `if ($announcement->sent_at !== null)` before sending, preventing double-dispatch on sequential runs. No database row lock / atomic `UPDATE ... WHERE sent_at IS NULL` is used.
- **Notifications / `StudentParentAlertService`**: No built-in deduplication or rate-limiting window in `NotificationService::notify()` or `StudentParentAlertService`. Every call creates a new `DatabaseNotification` and queues a new `SendPush`.
- **FCM Collapsing**: `SendPush` passes `$type` as Android `collapseTag` (`android.notification.tag`), so newer pushes of the same type can replace older ones in the OS notification tray on the device.
- **Queue Retries**: `SendPush` configures `$tries = 3` and `$backoff = [60, 300, 900]` seconds.

---

## 5. Options & Configurations

### `config/push.php`
All 14 channels (8 student + 6 staff), Firebase credentials, quiet hours, and unmutable categories are defined as arrays returned by `config/push.php`:

| Key | Value / Default | Description |
|---|---|---|
| `firebase.project_id` | `env('FIREBASE_PROJECT_ID')` | Firebase project ID for FCM v1 URL |
| `firebase.client_email` | `env('FIREBASE_CLIENT_EMAIL')` | Service account email (`iss` claim) |
| `firebase.private_key` | `env('FIREBASE_PRIVATE_KEY')` | RSA private key for JWT signing (`\n` unescaped) |
| `quiet_hours.start` | `'21:00'` | Quiet hours start |
| `quiet_hours.end` | `'07:00'` | Quiet hours end |
| `quiet_hours.timezone` | `'Asia/Kolkata'` | Timezone for quiet hours |
| `quiet_hours.exempt_channels` | `['urgent', 'alerts']` | Channels bypassing quiet hours |
| `unmutable_categories` | `['urgent', 'fees', 'attendance', 'alerts', 'account']` | Cannot be disabled by users |
| `channels` (Student) | `urgent` (`high`/`sound:true`), `attendance` (`high`/`sound:true`), `fees` (`high`/`sound:true`), `classes` (`default`/`sound:true`), `learning` (`low`/`sound:false`), `placements` (`default`/`sound:true`), `announcements` (`default`/`sound:true`), `account` (`default`/`sound:true`) | Android channel definitions & priority mapping |
| `channels` (Staff) | `calls` (`high`/`sound:true`), `approvals` (`high`/`sound:true`), `admissions` (`high`/`sound:true`), `faculty` (`default`/`sound:true`), `alerts` (`high`/`sound:true`), `updates` (`low`/`sound:false`) | Staff Android channel definitions |

### `config/services.php`
| Key | Default | Description |
|---|---|---|
| `sms.api_url` | `'https://api.textlocal.in/send/'` | SMS gateway URL |
| `sms.api_key` | `env('SMS_API_KEY')` | SMS auth key |
| `sms.sender_id` | `'COLLEGE'` | SMS sender ID |
| `sms.test_number` | `'9999999999'` | Test number |
| `whatsapp.api_url` | `'https://graph.facebook.com/v17.0'` | Meta WhatsApp Graph API base URL |
| `whatsapp.api_token` | `env('WHATSAPP_API_TOKEN')` | Bearer token |
| `whatsapp.phone_number` | `env('WHATSAPP_PHONE_NUMBER')` | Sender phone number |
| `whatsapp.test_number` | `'919999999999'` | Test number |

### Database Settings Keys (`settings` table via `setting()` / `update_setting()`)
- `email_notifications` (bool, default `true`)
- `sms_notifications` (bool, default `false`)
- `push_notifications` (bool, default `true`)
- `sound_notifications` (bool, default `true`)
- `fee_reminder_days` (int, 1–30, default `7`)
- `minimum_attendance_percentage` (int, 50–100, default `75`)
- `low_attendance_threshold` (read in `NotificationService::processAttendanceNotification()`, default `75`)

### Notification Sound Files (`NotificationService::$defaultSounds`)
`success`: `/sounds/success.mp3`, `error`: `/sounds/error.mp3`, `warning`: `/sounds/warning.mp3`, `info`: `/sounds/notification.mp3`, `urgent`: `/sounds/urgent-alert.mp3`, `payment`: `/sounds/payment-success.mp3`.

---

## 6. User Workflows

1. **Mobile App Push Setup**
   1. Authenticated student/parent/staff logs in and calls `POST .../device/fcm-token` (or `/staff/devices/fcm-token`).
   2. Server clears that FCM token from any previous owner/device and upserts `device_tokens`.
   3. User optionally adjusts mutable push categories via `PUT /notification-preferences`.
   4. On logout, app calls `DELETE .../device/fcm-token` to clear `fcm_token`.

2. **Sending an Announcement (Web or Staff API)**
   1. Staff with `send announcements` permission opens `/admin/announcements` or calls `POST /api/v1/staff/announcements`.
   2. Selects title, body, channel, audience (`all`, `batches`, `courses`, `roles`), and optional `send_at` (`Asia/Kolkata`).
   3. If `send_at` is omitted or in the past, `AnnouncementService` immediately writes `DatabaseNotification` rows and queues `SendPush` jobs (`afterCommit`, delayed if quiet hours).
   4. If scheduled in the future, `announcements:send-due` runs every minute and dispatches when due.

3. **Reading & Managing Inbox Notifications**
   - **Web**: User views dropdown (`/notifications/recent`), opens `/notifications`, clicks item (`/notifications/{id}` auto-marks read), or clicks Mark All Read.
   - **Mobile**: App fetches `GET /notifications` (cursor-paginated, optional `?unread=1`), badge via `GET /notifications/unread-count`, marks read via `POST /notifications/{id}/read` or `POST /notifications/read-all`.

4. **Admin Revoking a Staff Device**
   1. Admin with `manage users` calls `GET /api/v1/staff/users/{user}/devices` to inspect active and revoked devices.
   2. Calls `DELETE /api/v1/staff/users/{user}/devices/{device}`.
   3. Sanctum token is deleted, `revoked_at` is stamped, activity log is recorded, and the user receives a `device_signed_out` alert on remaining devices.

5. **Automated Daily Operations**
   - **04:00**: Cleanup job prunes read personal `system_notifications` > 3 days and all > 30 days.
   - **09:00**: `webhook:send-birthday` triggers `student.birthday` webhooks for active students.
   - **Every minute**: `announcements:send-due` dispatches due announcements.
   - **17:00 (Mon–Sat)**: `webhook:daily-summary` calculates daily payments (by `payment_date`, status `completed`/`paid`) and attendance (excluding internship batches) and POSTs to active webhooks.

---

## 7. Input & Output

### `POST .../device/fcm-token` (`RegisterFcmTokenRequest`)
- **Input:** `{ token: string(<=512, req), device_id: string(<=128, req), device_name?: string(<=128), platform?: string(<=20), app_version?: string(<=32), notifications_enabled?: bool }`
- **Output:** `ApiResponse::ok({ registered: true })`

### `PUT /notification-preferences` (`UpdateNotificationPreferencesRequest`)
- **Input:** `{ preferences: [{ category: string(<=40, req), enabled: bool(req) }] (min:1) }`
- **Output:** `ApiResponse::ok([{ category, enabled }, ...])`

### `GET /notifications` (API V1)
- **Query:** `per_page` (1–50, default 20), `unread` (bool), `cursor` (opaque cursor)
- **Output:** `ApiResponse::ok(DatabaseNotification[], { next_cursor, per_page })`

### `POST /api/v1/staff/announcements` (`StaffAnnouncementController@store`)
- **Input:** `{ title: string(<=255, req), body: string(<=2000, req), audience: { all?: bool, batches?: int[], courses?: int[], roles?: string[] } (req), channel?: in(push.channels), send_at?: date }`
- **Output (201):** `ApiResponse::ok(Announcement with creator:id,name)`

### `GET /api/v1/staff/push/stats`
- **Output:** `ApiResponse::ok({ sent, delivered, failed, notifications_off_devices, active_devices })`

### `GET /api/v1/staff/devices` (`StaffDeviceResource`)
- **Output:** `{ id, device_id, device_name, platform, app_version, notifications_enabled, last_seen_at, revoked_at }`

### `SendDailySummaryWebhook` Payload
- `{ date, report_day, report_generated_at, payments: { total_amount, total_payers, calculation_method }, attendance: { present, absent, total_students, attendance_percentage, calculation_method|notes }, metadata: { portal_name, report_version, working_day, generated_by, timezone, server_time, payment_query_method, command_options } }`

---

## 8. Validations & Error Handling

- **HTML sanitization**: `NotificationService::validateData()` applies `strip_tags()` to `title` and `message`, and coerces invalid `type`, `category`, and `priority` values to safe defaults (`info`, `general`, `normal`).
- **API error envelope**: `Api\V1\NotificationController` and `StaffDeviceController` return structured `ApiResponse::fail()` errors (`NOT_FOUND` 404, `FORBIDDEN` 403, `VALIDATION_ERROR` 422).
- **FCM resilience**:
  - Missing Firebase config returns `['success' => false, 'unregistered' => false, 'error' => 'Firebase not configured']` without throwing.
  - HTTP timeout is 10s for both OAuth token exchange and FCM send.
  - Exceptions are caught, logged with `Log::warning`, and recorded in `notification_logs` with `delivery_status = 'failed'`.
  - Unregistered tokens (`404`, `UNREGISTERED`, `NOT_FOUND`) trigger `$deviceToken->delete()`.
- **StudentParentAlertService resilience**: Wraps `notifyBoth()` in `try/catch (Throwable)` and logs warnings so parent/student push failures never block payment or attendance flows.
- **WhatsApp / SMS resilience**:
  - `WhatsAppService::sendOtp()` and `SMSService::sendOtp()` short-circuit returning `false` when credentials are unconfigured.
  - All HTTP failures/exceptions are caught, logged, and return `false`.
- **Announcement validation**: Validates `channel` against `array_keys(config('push.channels'))` and `send_at` as `date`.
- **Authorization guards**: `SystemNotification::canBeViewedBy($userId)` grants access to `super-admin`/`admin` roles, direct `sent_to_users` matches (int or string), or intersecting `sent_to_roles`.

---

## 9. Roles & Permissions

| Area / Endpoint | Exact Spatie Middleware / Check |
|---|---|
| Web `/notifications/*` (user inbox) | `auth` (and `verified` on second group); record check via `SystemNotification::canBeViewedBy()` |
| Web `/admin/notifications` (dashboard, list, show, admin-unread-count) | `auth`, `permission:view backend` |
| Web `/admin/notifications/settings*`, `/admin/notifications/test`, `notifications/settings` | `permission:manage settings` |
| Web `/admin/announcements*` | `auth`, `permission:send announcements` (Push stats panel shown only if `$user->can('manage settings')`) |
| Web `DELETE /users/{user}/devices/{device}` | `permission:manage users` |
| API `/api/v1/notifications/*`, `/device/fcm-token`, `/notification-preferences` | Authenticated student/parent/learner token |
| API `/api/v1/staff/notifications/*`, `/devices`, `/devices/{device}`, `/devices/fcm-token` | `auth:sanctum` + staff ability |
| API `/api/v1/staff/users/{user}/devices*` | `permission:manage users` |
| API `/api/v1/staff/announcements*` | `permission:send announcements` |
| API `/api/v1/staff/push/stats` | `permission:manage settings` |
| `SystemNotification::canBeViewedBy()` | Hardcoded bypass for roles `['super-admin', 'admin']` |
| `NotificationService::sendSystemAlert()` | Targets role `['super-admin']` |
| `NotificationService::sendAcademicNotification()` | Targets `['super-admin', 'college-admin']` (and `'staff'` for `low_attendance`) |

---

## 10. Dependencies & Integrations

- **Internal Models**: `SystemNotification`, `NotificationPreference`, `DeviceToken`, `Announcement`, `Illuminate\Notifications\DatabaseNotification`, `App\Models\Attendance\NotificationLog`, `User`, `Student`, `App\Models\Attendance\ParentContact`, `Batch`, `Course`, `Payment`, `Attendance`, `Webhook`, `WebhookCall`, `Setting`, `Laravel\Sanctum\PersonalAccessToken`.
- **Internal Packages/Helpers**: Spatie Permission (`Role`, `HasRoles`), Spatie Activitylog (`activity()`), `App\Http\Responses\ApiResponse`, `setting()` / `update_setting()`, `logSchedulerActivity()`.
- **External Services**:
  - **Firebase Cloud Messaging (HTTP v1)** (`https://fcm.googleapis.com/v1/projects/{projectId}/messages:send`) + Google OAuth2 (`https://oauth2.googleapis.com/token`).
  - **Meta WhatsApp Cloud API** (`{api_url}/messages`, templates `payment_reminder` and `otp_verification`).
  - **SMS Gateway** (HTTP GET transactional API; `App\Contracts\OtpSmsFallback`).
  - **Broadcast Driver (Pusher / Echo compatible)** for `RealTimeNotification`.
  - **Configured Outbound Webhooks** (`webhooks` table).

---

## 11. Database & Data Flow

### Tables & Key Columns
1. **`notifications`** (`2025_06_23_051629`)
   - `id` (uuid PK), `type`, `notifiable_type`/`notifiable_id` (morphs), `data` (text/JSON), `read_at` (timestamp nullable), timestamps.
2. **`system_notifications`** (`2025_07_10_072427`, `2025_07_29_150656`)
   - `id`, `user_id` (nullable FK → `users`, cascade), `title`, `message`, `type` (enum), `category` (enum), `priority` (enum), `data` (json), `action_url`, `action_text`, `requires_action`, `play_sound`, `sound_file`, `is_persistent`, `expires_at`, `sent_to_roles` (json), `sent_to_users` (json), `read_by` (json), timestamps.
3. **`notification_preferences`** (`2025_07_10_072440`, `2026_12_06_000005`)
   - `id`, `user_id` (nullable FK → `users`, cascade), `notifiable_type`, `notifiable_id`, `notification_type`, `category`, `enabled` (bool, default `true`), `settings` (json), timestamps.
   - Unique indexes: `(user_id, notification_type, category)` and `(notifiable_type, notifiable_id, notification_type, category)`.
4. **`device_tokens`** (`2026_12_06_000002`, `2026_12_06_000004`)
   - `id`, `tokenable_type`/`tokenable_id` (morphs), `device_id` (128), `device_name` (128 nullable), `fcm_token` (512 nullable), `platform` (20 nullable), `app_version` (32 nullable), `token_id` (nullable indexed Sanctum token ID), `app` (20, default `'student'`), `notifications_enabled` (bool), `last_seen_at`, `revoked_at`, timestamps.
   - Unique: `(tokenable_type, tokenable_id, device_id, app)`.
5. **`announcements`** (`2026_12_06_000025`)
   - `id`, `created_by` (nullable FK → `users`, nullOnDelete), `title`, `body`, `audience` (json), `channel` (40, default `'announcements'`), `send_at`, `sent_at`, `recipients_count` (uint), timestamps. Index: `(sent_at, send_at)`.
6. **`notification_logs`** (`2025_07_19_015757`)
   - `id`, `notification_type` (enum), `category` (enum), `priority` (enum), `channel` (enum incl. `push`), `recipient_type` (enum), `recipient_id`, `student_id`, `parent_contact_id`, `sender_id`, `subject`, `message`, `template_used`, `personalization_data` (json), `delivery_status` (enum), `delivery_attempts`, `sent_at`, `delivered_at`, `read_at`, `failed_at`, `error_message`, `provider_response` (json), `provider_message_id`, `cost`, `batch_id`, `triggered_by_type`/`triggered_by_id`, `metadata` (json), virtual column `delivery_time` (seconds between `sent_at` and `delivered_at`), timestamps.

### Data Flow (Unified Mobile Push)
```
Caller (AnnouncementService / StudentParentAlertService / Controllers)
  → NotificationService::notify()
      ├─► DatabaseNotification::create()  [notifications table]
      ├─► isPushEnabledFor()              [notification_preferences + config/push.php]
      └─► SendPush::dispatch()->afterCommit() (delayed if quiet hours 21:00–07:00 IST)
            └─► SendPush::handle()
                  ├─► DeviceToken query (fcm_token NOT NULL, revoked_at IS NULL)
                  ├─► FcmSender::send() → Google OAuth2 (cached 55m) → FCM v1 API
                  ├─► if unregistered → DeviceToken::delete()
                  └─► NotificationLog::create() [channel='push', delivery_status='sent'|'failed']
```

---

## 12. Edge Cases

1. **Shared device / token reassignment**: If User B logs in on a phone previously used by User A, `registerFcmToken` clears User A's `fcm_token` first so User A stops receiving pushes for that FCM token.
2. **Unmutable categories**: Sending `enabled: false` for `urgent`, `fees`, `attendance`, `alerts`, or `account` via API silently coerces and saves `enabled: true`.
3. **Quiet hours boundary**: Messages queued at 21:00–23:59 IST delay to `next day 07:00 IST`; messages queued at 00:00–06:59 IST delay to `same day 07:00 IST`. `urgent` and `alerts` bypass quiet hours completely.
4. **Daily summary with unmarked attendance**: If `totalMarkedAttendance > 0` and `absentCount === 0`, unmarked active students (excluding internship batches) are treated as implicitly absent (`calculation_method = 'absent_calculated_from_missing_records'`). Sundays are skipped unless `--force` is passed.
5. **Birthday webhook exclusions**: Explicitly filters out `graduated`, `dropout`, `completed`, `alumni`, and any student with non-null `dropout_date`.
6. **Student without active parents**: `StudentParentAlertService` still notifies the student cleanly when `ParentContact` query returns empty.
7. **Missing Firebase credentials**: `FcmSender::send()` returns a soft failure instead of throwing; `NotificationLog` records `failed` with `'Firebase not configured'`.
8. **Invalid phone number in SMS**: `SMSService::formatPhoneNumber()` returns `null` if cleaned length ≠ 10, which conflicts with its `: string` return type and throws a `TypeError` in PHP 8.2+.
9. **Announcement with future `send_at` vs past `send_at`**: Past or null `send_at` dispatches synchronously within the request lifecycle (creating rows + queuing `SendPush`); future `send_at` waits for the every-minute cron.
10. **Non-existent `route()` in `NotificationService::generateUrl()`**: Falls back to `'#'`.

---

## 13. Existing Functionality Verification

### Feature Checklist
- [x] Web user inbox (`index`, `recent`, `unread-count`, `show`, `markAsRead`, `markAllAsRead`)
- [x] Admin notification management (`dashboard`, `index`, `show`, `testNotifications`, `export`, `markAllAsRead`)
- [x] Global notification settings (`index`, `update`) & user preference CRUD/reset (`NotificationSettingsController`)
- [x] Mobile/API inbox (`index` cursor-paginated, `unreadCount`, `dashboard`, `recent`, `markRead`, `markReadFromBody`, `markAllRead`)
- [x] Mobile/API push preferences (`preferences`, `updatePreferences` enforcing `unmutable_categories`)
- [x] FCM device token registration/reassignment & unregistration (`Api\V1\NotificationController`)
- [x] Staff device listing & self/admin revocation with Sanctum token deletion & alert (`StaffDeviceController`)
- [x] Announcements web UI & staff API (`createAndMaybeDispatch`, `dispatchAnnouncement`, `dispatchDue`, `pushStats`)
- [x] FCM HTTP v1 sender with cached RS256 OAuth2 JWT & unregistered token handling (`FcmSender`, `SendPush`)
- [x] Dual student/parent alerts (`StudentParentAlertService`)
- [x] Real-time broadcasting (`RealTimeNotification`, `routes/channels.php`)
- [x] WhatsApp & SMS service classes (`WhatsAppService`, `SMSService`)
- [x] Scheduled webhooks (`SendDailySummaryWebhook`, `SendBirthdayWebhook`) and cleanup cron

### Discrepancies, Bugs & Gaps Found
1. **Broken web route method**: `routes/web.php:1324` (`POST /admin/notifications/test`) references `NotificationManagementController@sendTestNotification`, which does not exist (actual method is `testNotifications`).
2. **Duplicate & broken web routes**: `/notifications` is registered twice (`routes/web.php:220–227` and `1291–1304`). Line 223 (`POST /notifications/mark-read`) calls `markAsRead($id)` with no `{id}` route parameter. Line 1335 (and `routes/api_v1_staff.php:216`) has a double prefix `.../notifications/notifications/settings/update`.
3. **Unrouted controller methods**: `NotificationManagementController::export()` and `NotificationManagementController::markAllAsRead()` have no routes in `routes/web.php`.
4. **Stubbed implementations**:
   - `Admin\NotificationController::updatePreferences()` does not save preferences.
   - `NotificationService::sendEmailNotification()` and `sendSMSNotification()` only log info messages instead of sending email or calling `SMSService`.
   - `routes/web.php:1528` `POST test-notification` is a no-op closure.
5. **Dual storage divergence**: Web admin uses `system_notifications` (`SystemNotification`); mobile/API uses `notifications` (`DatabaseNotification`). They are not synchronized.
6. **`DeviceToken::notifications_enabled` ignored in `SendPush`**: `SendPush::handle()` does not filter `where('notifications_enabled', true)` before sending FCM pushes.
7. **Hard delete on unregistered FCM token**: `SendPush::handle()` calls `$deviceToken->delete()` instead of clearing `fcm_token` or stamping `revoked_at`, losing device history.
8. **Settings/preference schema mismatch**: `Admin\NotificationSettingsController` reads/writes `NotificationPreference` by `user_id` only (leaving `notifiable_type`/`notifiable_id` null on newly created rows, so `NotificationService::isPushEnabledFor()` ignores them). Also uses setting key `minimum_attendance_percentage` while `NotificationService::processAttendanceNotification()` reads `low_attendance_threshold`.
9. **SMS type error & config mismatch**: `SMSService::formatPhoneNumber(): string` returns `null` for non-10-digit numbers (PHP 8.2 `TypeError`), and uses MSG91-style query params (`authkey`, `mobiles`, `route=4`, `country=91`) while `config/services.php` defaults `api_url` to Textlocal (`https://api.textlocal.in/send/`).
10. **WhatsApp unused parameter**: `WhatsAppService::sendPaymentReminder()` accepts `$message` but ignores it, sending only the `payment_reminder` template parameters.
11. **Concurrency & scaling gaps**:
    - `AnnouncementService::dispatchAnnouncement()` lacks an atomic DB lock/conditional update (`WHERE sent_at IS NULL`) to prevent duplicate dispatch under overlapping cron runs.
    - `AnnouncementService::resolveRecipients()` loads all matching `Student`/`User` models into memory via `->get()` rather than chunking.
    - `NotificationService::notify()` and `StudentParentAlertService` have no deduplication/throttling guards.
12. **Timezone consistency**: `SendBirthdayWebhook` and `SendDailySummaryWebhook` rely on default app timezone rather than explicitly passing `'Asia/Kolkata'` (unlike `announcements:send-due` and `mentoring:send-reminders`).
