# Module 01 — Auth, Users & RBAC (Functional Specification)

> **Scope**: UVCHM Laravel 11 ERP (`prodc-uvchm`) — Authentication (Web Session + Mobile Sanctum OTP/Password), User & Profile Management, Role-Based Access Control (Spatie Permission), API Token Management, Account Deletion, and Activity / Portal / Staff Audit Logging.  
> **Source verification date**: 2026-12-19. Every route, controller, service, model, middleware, migration, and rule below is traced directly from repository source code.

---

## 1. Module Overview

### Purpose
Provide unified identity, authentication, authorization, token lifecycle, and audit-trail capabilities across four actor types:
1. **Staff / Admin / Faculty** (`App\Models\User`) — web session auth (`web` guard) and Sanctum mobile API auth (`abilities:staff`, optional 2FA OTP for sensitive roles/permissions).
2. **Students & Alumni** (`App\Models\Student`) — mobile Sanctum OTP auth (`abilities:student` / `['student', 'alumni', 'device:mobile']`).
3. **Parents** (`App\Models\Attendance\ParentContact`) — mobile Sanctum OTP auth (`abilities:parent`, read-only access scoped via `X-Student-Id`).
4. **External Learners** (`App\Models\Learner`) — mobile Sanctum OTP auth (`abilities:learner`, `['learner', 'device:mobile']`).

### Responsibilities
- **Web authentication**: Login, logout, registration, email verification, password reset, password confirmation, password update.
- **API authentication (`v1`)**: Password + conditional OTP login for staff; OTP login for students, parents, and learners; device registration & 1-device lock for mobile student/learner tokens; logout; account revocation/deletion.
- **User management**: Admin CRUD, status activation/deactivation, bulk actions, CSV export, staff mobile device revocation, call-sync toggle, personal profile edit/delete.
- **RBAC**: Spatie Permission-backed Roles & Permissions CRUD, permission sync/analytics, role/permission search endpoints, and access-control API wrappers.
- **API tokens**: Admin UI to issue, update, regenerate, revoke, bulk-revoke, test, inspect usage, export CSV, and prune expired Sanctum `personal_access_tokens`.
- **Audit & activity logs**: System-wide Spatie Activitylog viewer/cleanup, college-admin staff productivity tracking & CSV export, and student portal login/activity logs with suspicious-activity flagging & dashboard stats.
- **Support utilities**: Unified sequential ID generation (`UnifiedIdentifierService`) and parent phone hash backfilling (`BackfillParentPhoneHashes`).

### Out of Scope
- Legacy Student Self-Service Portal (`StudentPortalController` under `/student/*`) and Placement Officer PIN login (`PlacementAuthController` under `/placement-login`) — referenced only where they intersect with `StudentPortalActivityLog` or `users.placement_pin`.
- FCM push delivery internals (`NotificationService`, `StaffDeviceController`) beyond login/logout/revocation hooks.

---

## 2. Features & Sub-Features

| ID | Feature | Sub-Features |
|---|---|---|
| F1 | Web Session Authentication | Login (cache-busted view, throttled), Logout (GET/POST, CSRF-exempt), Register, Forgot Password / Reset Password, Email Verification (prompt/verify/resend), Confirm Password, Update Password |
| F2 | Self-Service Profile | Edit Profile (name/email), Update Profile (resets `email_verified_at` on email change), Delete Own Account (password-confirmed) |
| F3 | Staff Mobile API Auth (`/api/v1/staff/auth`) | Email/password login, conditional 2FA OTP for sensitive roles/permissions, OTP verification, 30-day Sanctum token + `DeviceToken` tracking, new-device login alert, logout (revokes token & clears `device_tokens.token_id`), `/me` profile with roles/permissions/mentees |
| F4 | Student Mobile API Auth (`/api/v1/auth/student`) | Request OTP (enrollment_number + mobile), Verify OTP, 1-device mobile lock (revokes prior `device:mobile` tokens & other `DeviceToken`s), alumni ability assignment when `status === 'graduated'`, 90-day token, `/me`, logout, self-service `DELETE /auth/account` |
| F5 | Parent Mobile API Auth (`/api/v1/auth/parent`) | Request OTP (mobile matched via `primary_phone_hash` or `students.father_mobile`), Verify OTP, auto-create `ParentContact` if matched only via `father_mobile`, 90-day token (`['parent']`), list linked children (`GET /parent/children`), child context profile (`GET /parent/me` with `X-Student-Id` + read-only guard) |
| F6 | Learner Mobile API Auth (`/api/v1/auth/learner`) | Request OTP (generic anti-enumeration message), Verify OTP, 1-device mobile lock, 90-day token (`['learner', 'device:mobile']`), `/learner/me` |
| F7 | Public Account Deletion Flow | `/delete-account` form, OTP request (`POST /delete-account/request-otp`), OTP-verified submission (`POST /delete-account`) creating `account_deletion_requests` row, privacy policy page (`/privacy`), Android App Links (`/.well-known/assetlinks.json`) |
| F8 | Admin User Management | Paginated list with search/role/status filters, Create (with privilege-escalation guard), View (with staff `DeviceToken`s), Edit (basic info, password, role sync, last-active-admin protection), Delete, AJAX status toggle, Bulk activate/deactivate/delete, Bulk destroy, CSV export, Revoke staff device, Toggle `call_sync_enabled` |
| F9 | Roles & Permissions Management (RBAC) | Role CRUD (`admin.roles.*`), Permission CRUD (`admin.permissions.*`), Permission Management dashboard (`admin.permission-management.index`), Permission sync (`POST permissions/sync`), Permission analytics (`GET permissions/analytics`), Admin AJAX search (`admin/roles/search`, `admin/permissions/search`). *Unrouted helper methods exist in controllers — see §13.* |
| F10 | Staff Access Control API (`/api/v1/staff/*`) | JSON list/show endpoints for permission management, permissions, roles, and users; write/bulk/export endpoints delegated directly to Admin web controllers |
| F11 | Admin API Token Management | List eligible users & all tokens, Generate token (one-time plaintext flash), Update name/abilities/expiry, Revoke single token, Revoke all user tokens, Regenerate token, Bulk delete/revoke, Cleanup expired, Usage stats view, CSV export, JSON token validity test |
| F12 | Activity Log (System Audit) | Paginated Spatie `activity_log` viewer with search, `causer_id`, `hide_system` noise filter, `log_name`, `subject_type`, date range; cleanup/truncate by retention days |
| F13 | Staff Activity Tracking (Super Admin) | `college-admin` productivity dashboard (calls, fees, admissions, enquiries, pending follow-ups, online status, weighted score, 7-day trends, leaderboards, period comparison, heuristic insights, timeline), CSV export, per-user detail drilldown with AJAX pagination, hourly map, and module distribution |
| F14 | Student Portal Activity Logs | Paginated log viewer (student, action, suspicious, date range defaulting to today), CSV export, analytics dashboard & JSON stats API, single-log detail view, `SuspiciousActivityDetector` helper, `StudentPortalActivityLog::logActivity()` with IP geolocation |
| F15 | Identifier & Hash Utilities | `UnifiedIdentifierService` (DB-locked sequences for receipts, enrollments, student/faculty biometric IDs, fee category codes); `parents:backfill-phone-hashes` Artisan command |

---

## 3. Functional Logic

### F1 — Web Session Authentication
Routes: `routes/auth.php` (plus duplicate `logout` in `routes/web.php:176`).
1. **Login Form**: `GET /login` → `AuthenticatedSessionController@create` loads all `Setting` records keyed by `key` (swallowing DB errors with warning log) and renders `auth.login` with aggressive no-cache headers (`Cache-Control: no-store...`, `X-LiteSpeed-Cache-Control: no-cache`, `Vary: Cookie`) to prevent stale CSRF / 419 errors.
2. **Login Submit**: `POST /login` → `AuthenticatedSessionController@store` calls `LoginRequest::authenticate()`:
   - Checks `RateLimiter::tooManyAttempts(throttleKey, 5)` where `throttleKey = lower(email) . '|' . ip`. Fires `Illuminate\Auth\Events\Lockout` on breach.
   - Calls `Auth::attempt(only('email', 'password'), boolean('remember'))`. On failure hits limiter and throws `ValidationException` (`auth.failed`).
   - On success clears limiter, calls `$request->session()->regenerate()`, redirects to intended `route('admin.dashboard', absolute: false)`.
   - Catches `QueryException` codes `1045`/`2002` and returns generic unavailability error on `email`.
3. **Logout**: `GET|POST /logout` → `AuthenticatedSessionController@destroy` logs out `web` guard, invalidates session, regenerates CSRF token, redirects to `/`. Both `logout` and `student/logout` are CSRF-exempt in `bootstrap/app.php:51-54`.
4. **Registration**: `GET|POST /register` → `RegisteredUserController@create|store` validates `name`, `email` (lowercase, unique), `password` (confirmed, `Rules\Password::defaults()`), creates `User`, fires `Registered` event, calls `Auth::login($user)`, redirects to `admin.dashboard`. **Note**: Does not assign any Spatie role; newly registered users will lack `permission:view backend` and hit 403 on `admin.dashboard`.
5. **Password Reset**: `PasswordResetLinkController@store` calls `Password::sendResetLink()`; `NewPasswordController@store` calls `Password::reset()`, forces hashed password + rotated `remember_token`, fires `PasswordReset`, redirects to `login`.
6. **Email Verification**: `EmailVerificationPromptController` (redirects to `dashboard` if verified, else view), `VerifyEmailController` (`signed`, `throttle:6,1`, calls `markEmailAsVerified()`, fires `Verified`), `EmailVerificationNotificationController@store` (`throttle:6,1`, sends link).
7. **Password Confirm / Update**: `ConfirmablePasswordController@store` validates password against `web` guard and sets `session['auth.password_confirmed_at'] = time()`. `PasswordController@update` (`PUT /password`) validates in `updatePassword` bag and updates hashed password.

### F2 — Self-Service Profile
Routes: `routes/web.php:182-186` (`auth`, `verified`).
1. `GET /profile` → `ProfileController@edit` renders `profile.edit` with current user.
2. `PATCH /profile` → `ProfileController@update` uses `ProfileUpdateRequest`, fills validated `name`/`email`. If `isDirty('email')`, sets `email_verified_at = null`, saves, redirects with `status = 'profile-updated'`.
3. `DELETE /profile` → `ProfileController@destroy` validates `current_password` in `userDeletion` bag, logs out, calls `$user->delete()`, invalidates session, regenerates CSRF token, redirects to `/`.

### F3 — Staff Mobile API Auth
Routes: `routes/api_v1.php:183-190` (public, throttled) and `routes/api_v1_staff.php:59,62` (`auth:sanctum`, `abilities:staff`, `throttle:api-v1-write|api-v1-read`).
1. `POST /api/v1/staff/auth/login` (`throttle:otp-request`) → `StaffAuthController@login`:
   - Looks up `User` by trimmed `email`, checks `Hash::check(password)`. Returns `401 INVALID_CREDENTIALS` on mismatch.
   - If `status !== null && ! $user->isActive()`, returns `403 ACCOUNT_INACTIVE`.
   - Calls `requiresOtp($user)`: true if user has any `SENSITIVE_ROLES` or any `SENSITIVE_PERMISSIONS` (see §4).
   - If OTP required: requires `$user->phone` (else `422 PHONE_REQUIRED`), calls `OtpService::issue("staff:{$user->id}", $user->phone, 'staff_login')`, returns `{ otp_required: true, expires_in: 300 }`.
   - Otherwise calls `issueStaffToken($user, $request)`.
2. `POST /api/v1/staff/auth/verify-otp` (`throttle:otp-verify`) → `StaffAuthController@verifyOtp`:
   - Finds `User` by trimmed `email`, calls `OtpService::verify("staff:{$user->id}", 'staff_login', $otp)`. Returns `422 OTP_INVALID` on failure.
   - Calls `issueStaffToken($user, $request)` (note: does **not** re-check `isActive()` after OTP verification).
3. `issueStaffToken()`:
   - Issues Sanctum token named `device_name` with ability `['staff']` expiring in **30 days**.
   - Upserts `device_tokens` row keyed by `(User::class, user_id, device_id, 'staff')` storing `device_name`, `platform`, `app_version`, `token_id`, `last_seen_at = now()`, `revoked_at = null`.
   - If `$deviceToken->wasRecentlyCreated`, calls `NotificationService::notify()` with type `new_device_login` on channel `alerts`.
   - Returns `{ otp_required: false, token, expires_at, user: StaffMeResource }`.
4. `POST /api/v1/staff/auth/logout` → `StaffAuthController@logout`: Marks matching `DeviceToken` (`app='staff'`, `token_id=$token->id`) as `revoked_at = now(), token_id = null`, deletes current `PersonalAccessToken`, returns `{ logged_out: true }`.
5. `GET /api/v1/staff/me` → `StaffAuthController@me`: Returns `StaffMeResource` (`id`, `name`, `email`, `phone`, `status`, `roles`, `permissions`, `mentees`).

### F4 — Student Mobile API Auth
Routes: `routes/api_v1.php:45-49,66-70,75`.
1. `POST /api/v1/auth/student/request-otp` (`throttle:otp-request`) → `StudentAuthController@requestOtp`:
   - Matches `Student` by `enrollment_number` AND (`student_mobile = $mobile` OR `student_mobile LIKE '%'.substr($mobile, -10)`).
   - If missing, returns `422 INVALID_CREDENTIALS`.
   - Calls `OtpService::issue("student:{$student->id}", $mobile, 'student_login')`. Returns `{ sent: true, expires_in: 300 }`.
2. `POST /api/v1/auth/student/verify-otp` (`throttle:otp-verify`) → `StudentAuthController@verifyOtp`:
   - Finds `Student` by `enrollment_number` where `student_mobile` is not null.
   - Calls `OtpService::verify("student:{$student->id}", 'student_login', $otp)`. Returns `422 OTP_INVALID` on failure.
   - **1-device lock**: Deletes all existing tokens on `$student` containing ability `device:mobile`. Marks any other active `student` `DeviceToken` rows (`device_id != $deviceId`) as `revoked_at = now()`. Upserts current device's `DeviceToken`.
   - Grants abilities `['student', 'alumni', 'device:mobile']` if `$student->status === 'graduated'`, else `['student', 'device:mobile']`.
   - Token expires in **90 days**. If `$revokedPrevious > 0`, sends `new_device_login` notification on channel `account`.
   - Returns `{ token, expires_at, student: StudentMeResource }`.
3. `POST /api/v1/auth/logout` (`auth:sanctum`) → `StudentAuthController@logout` (shared by student/parent/learner):
   - Deletes `currentAccessToken()`. If `device_id` is supplied, revokes matching `DeviceToken` with `app = 'student'`.
4. `DELETE /api/v1/auth/account` (`auth:sanctum`) → `StudentAuthController@deleteAccount`:
   - Revokes all active `DeviceToken`s for `$request->user()` and deletes all Sanctum tokens. Retains DB records per institutional policy.
5. `GET /api/v1/me` (`abilities:student`) → `StudentAuthController@me`: Returns `StudentMeResource`.

### F5 — Parent Mobile API Auth
Routes: `routes/api_v1.php:51-55,114-121`.
1. `POST /api/v1/auth/parent/request-otp` (`throttle:otp-request`) → `ParentAuthController@requestOtp`:
   - Computes `ParentContact::phoneHash($mobile)`.
   - Queries `linkedStudents($mobile, $phoneHash)`: students referenced by active `parent_contacts.primary_phone_hash` OR `students.father_mobile` matching last 10 digits.
   - If empty, returns `422 PARENT_NOT_FOUND`. Else calls `OtpService::issue("parent:{$phoneHash}", $mobile, 'parent_login')`.
2. `POST /api/v1/auth/parent/verify-otp` (`throttle:otp-verify`) → `ParentAuthController@verifyOtp`:
   - Verifies OTP against `"parent:{$phoneHash}"` / `'parent_login'`.
   - Re-fetches linked students. Looks up active `ParentContact` by `primary_phone_hash`; if none exists (matched only via `father_mobile`), creates a new `ParentContact` linked to the first student (`contact_type='primary'`, `relationship='father'`, `is_active=true`).
   - Issues **90-day** Sanctum token with ability `['parent']` (no 1-device lock). Returns `{ token, expires_at, children: StudentMeResource[] }`.
3. `GET /api/v1/parent/children` (`abilities:parent`) → returns all linked students for the authenticated `ParentContact`.
4. `GET /api/v1/parent/me` (`abilities:parent`, `parent.student`) → `EnsureParentOwnsStudent` enforces read-only HTTP method (`GET|HEAD|OPTIONS`), validates numeric `X-Student-Id` header, checks ownership via `primary_phone_hash` or `father_mobile`, attaches `parent_student` request attribute, and controller returns `StudentMeResource`.

### F6 — Learner Mobile API Auth
Routes: `routes/api_v1.php:57-61,134-136`.
1. `POST /api/v1/auth/learner/request-otp` (`throttle:otp-request`) → `LearnerAuthController@requestOtp`:
   - Looks up active `Learner` (`is_active = true`) by trimmed `mobile`.
   - Only issues OTP if learner exists; catches `ThrottleRequestsException` and returns `429 RATE_LIMITED`.
   - Always returns generic `200` message (`"If your mobile number is registered, an OTP has been sent."`) + `ttl_minutes: 5` to prevent enumeration.
2. `POST /api/v1/auth/learner/verify-otp` (`throttle:otp-verify`) → `LearnerAuthController@verifyOtp`:
   - Verifies OTP against `"learner:{$learner->id}"` / `'learner_login'`.
   - **1-device lock**: Deletes prior tokens with `device:mobile`. Issues **90-day** token with `['learner', 'device:mobile']`.
   - Upserts `DeviceToken` with `tokenable_type = Learner::class`, `app = 'student'`, and `token_id`.
3. `GET /api/v1/learner/me` (`abilities:learner`) → returns `id`, `name`, `mobile`, `email`.

### F7 — Public Account Deletion Flow & Play Pages
Routes: `routes/web.php:158-171`.
1. `GET /delete-account` → `PublicPlayPagesController@deleteAccountForm` renders view.
2. `POST /delete-account/request-otp` (`throttle:otp-request`) → validates Indian 10-digit mobile, calls `OtpService::issue("delete:{$mobile}", $mobile, 'account_deletion')`, flashes `otp_sent=true`.
3. `POST /delete-account` → verifies OTP, inserts `AccountDeletionRequest` (`mobile_hash`, `mobile_last4`, `requester_type='student'`, `reason`, `status='pending'`), flashes confirmation (processed within 7 working days).
4. `GET /privacy` → static view.
5. `GET /.well-known/assetlinks.json` → returns Android Digital Asset Links JSON for `com.uvchm.student` and `com.uvchm.staff` using `ANDROID_STUDENT_SHA256` and `ANDROID_STAFF_SHA256` env vars.

### F8 — Admin User Management
Routes: `routes/web.php:816-861` (`auth`, `permission:view backend`, `permission:manage settings`, `permission:manage users`).
- `index`: Eager-loads `roles`, `student`; filters by `search` (name/email LIKE), `role`, `status`; paginates 15.
- `store`: Validates inputs, enforces anti-privilege-escalation (cannot assign `super-admin` unless actor is `super-admin`; non-`super-admin` cannot assign roles they don't hold). Creates user in DB transaction with `email_verified_at = now()`, `status = $request->status ?? 'active'`, assigns roles.
- `show`: Loads `roles.permissions`, `student`, and `DeviceToken` rows (`app = 'staff'`, ordered by `last_seen_at` desc).
- `revokeDevice`: Verifies device belongs to target user and `app === 'staff'`, deletes linked `PersonalAccessToken`, sets `revoked_at = now(), token_id = null, fcm_token = null`, logs Spatie activity, sends `device_signed_out` notification.
- `update`: Validates; blocks non-`super-admin` editing `super-admin`, self-deactivation, deactivating or stripping admin role from last active `admin`/`super-admin`. Updates basic info + optional password, logs status change via Spatie `activity()`, syncs role IDs (or clears all roles if omitted and actor has `super-admin` or `manage users`), clears Spatie permission cache (`PermissionRegistrar::forgetCachedPermissions()`).
- `destroy`: Blocks self-deletion, non-`super-admin` deleting `super-admin`, and deleting last active admin. In transaction: `syncRoles([])`, `syncPermissions([])`, `delete()`, clears permission cache.
- `updateStatus` (AJAX): Same guards as `update()`, logs status change in transaction, returns JSON `{ success, message, status, user_id }`.
- `bulkActions` / `bulkDestroy`: Handles `activate`, `deactivate`, `delete` in transaction with per-user skips for self, `super-admin`, and last active admin. Logs status changes, clears permission cache, returns JSON summary with `warnings`.
- `export`: Streams CSV (`Name,Email,Roles,Status,Created At`) filtered by optional `role` and `status`.
- `toggleCallSync`: Flips `users.call_sync_enabled` boolean via `forceFill()->save()` (defaulting null to `true`).

### F9 — Roles & Permissions Management (RBAC)
Routes: `routes/web.php:863-869,1411-1424`.
- `RoleController` (`admin.roles.*`, `permission:manage roles`):
  - `index`: Lists all roles with `users` and `permissions` counts.
  - `store`: Creates role (`name`, `description`) and syncs optional `permissions` by name. **Note**: Uses `Spatie\Permission\Models\Role`, whose `$fillable` allows `name`/`guard_name` (note: check if `description` persists — Spatie `Role` sets `$guarded = []` in v6, so it works, whereas `App\Models\Role` only lists `['name', 'guard_name']` in `$fillable`).
  - `update`: Logs debug info (including full `$request->all()`), updates `name`/`description`, syncs `permissions` (clears all if `permissions` key absent).
  - `destroy`: Blocks deletion of core roles (`super-admin`, `student`, `staff`, `college-admin`, `accountant`) and roles with assigned users.
  - `groupPermissions()`: Groups permissions by second space-delimited word (fallback `'general'`).
- `PermissionController` (`admin.permissions.*`, `permission:manage permissions`):
  - Standard CRUD on `Spatie\Permission\Models\Permission` (`name`).
  - `sync` (`POST permissions/sync`): Creates missing permissions from a hardcoded list of 15 standard permissions when `$request->create_missing` is truthy.
  - `analytics` (`GET permissions/analytics`): Returns overview counts, module distribution, role complexity, top 10 permissions by user count, and action-type usage.
- `PermissionManagementController@index` (`GET permission-management`): Dashboard showing counts, permissions grouped by module, role stats, 10 recent permissions, and orphaned permissions.
- Inline search endpoints (`routes/web.php:1411-1424`, **`auth` only**): `GET /admin/permissions/search?q=` and `GET /admin/roles/search?q=` return up to 20 matching records as JSON.

### F10 — Staff Access Control API
Routes: `routes/api_v1_staff.php:223-224,254-281`.
- `StaffAccessControlController` exposes JSON `ApiResponse::ok(...)` for read endpoints (`permissionManagement`, `permissions`, `showPermission`, `roles`, `showRole`, `users`, `showUser`).
- All mutating, analytics, sync, bulk, and export methods **delegate directly** to `PermissionController`, `RoleController`, or `UserController`, which return Blade redirects (`RedirectResponse`) instead of JSON `ApiResponse` envelopes (except `analytics`, `sync`, `updateStatus`, `bulkActions`, `bulkDestroy`, `export`). See §13 discrepancy.

### F11 — Admin API Token Management
Routes: `routes/web.php:919-934` (`permission:manage api tokens`).
- Eligible users restricted to `ALLOWED_ROLES = ['admin', 'staff', 'college-admin', 'super-admin', 'accountant']`.
- `store`: Validates unique `token_name`, optional `abilities` (defaults to `['*']`), optional future `expires_at` (set to `endOfDay()`). Flashes `plainTextToken` to session once.
- `update`: Updates `name`, `abilities`, `expires_at`.
- `destroy` / `revokeUserTokens` / `bulkAction`: Deletes selected or all user tokens.
- `regenerate`: Deletes old token and creates a new token preserving `name`, `abilities`, and `expires_at`; flashes new plaintext token.
- `cleanupExpired`: Deletes tokens with `expires_at < now()`.
- `usage`: Paginates 50 tokens with counts (`totalTokens`, `activeTokens`, `expiredTokens`, `recentlyUsedTokens` within 7 days).
- `export`: Streams CSV of token metadata (never plaintext/hash).
- `test`: Returns JSON validity status (`! expires_at || expires_at->isFuture()`), `last_used`, `expires_at`, `abilities`.

### F12 — Activity Log (System Audit)
Routes: `routes/web.php:989-990` (`permission:manage settings`).
- `ActivityLogController@index`: Queries `Spatie\Activitylog\Models\Activity` with `causer` and `subject`. Filters by `search` (note: ungrouped `orWhere` bug — see §12/§13), `causer_id`, `hide_system` (keeps non-null `causer_id`, logs in `['payment', 'webhook', 'attendance']`, subject types `Payment`/`WebhookCall`/`Attendance`, or descriptions containing `created`/`deleted`/`dropout`/`internship`/`profile`), `log_name`, `subject_type`, `from_date`, `to_date`. Paginates 50 with query string.
- `ActivityLogController@destroy`: Deletes entries older than `$days` (default 30), or `Activity::truncate()` if `$days === 0`.

### F13 — Staff Activity Tracking (Super Admin)
Routes: `routes/web.php:230-234` (`auth`, `permission:view backend`, `role:super-admin`).
- `StaffActivityController@index`: Tracks active `college-admin` users over `[start_date, end_date]` (default today).
  - Metrics per user: `calls_count` (`FollowUp`), `fee_collected` & `payments_count` (`Payment`), `admissions_count` & `enquiries_count` (`Activity` where description LIKE `%created%`), `pending_tasks` (`Enquiry` not `converted` and `next_follow_up_date <= endDate`), `first_action`/`last_action`, `is_online` (last `Activity` < 15 min ago), `last_seen`, `conversion_rate`, weighted `score` (30% calls + 40% fee + 30% admissions, capped at 100).
  - Dynamic targets scaled by `$daysCount` from `Setting::get()`: `staff_target_calls` (50), `staff_target_fee` (20000), `staff_target_admissions` (1).
  - Computes 7-day `trends`, top-3 `leaderboard` (calls, fees, admissions), `summary` (incl. `peak_hour`), previous-period `comparisons` %, heuristic `insights`, and latest 100 `timeline` events.
- `export`: Streams CSV for active `college-admin` users on a single `date` (default today). `Adm. Items Taken` is hardcoded to `0`.
- `show`: Per-user paginated `Activity` log (25/page) with `start_date`, `end_date`, `event`, `subject_type` alias map (`enquiry`, `admission`, `payment`, `followup`), personal vs team-avg stats, hourly activity map, module distribution, and AJAX infinite-scroll partial response.

### F14 — Student Portal Activity Logs
Routes: `routes/web.php:1510-1515` (**`auth` only**, no permission/role check).
- `StudentPortalLogsController@index`: Filters by `student_id`, `action`, `suspicious=1`, `date_from`/`date_to` (defaults to today). Paginates 50.
- `export`: Streams CSV including geolocation (`city, country`), `is_suspicious`, `flagged_reason`, JSON `metadata`.
- `dashboard`: Fetches `stats`, top 10 recent suspicious activities (`SuspiciousActivityDetector::getRecentSuspicious(10)`), and 15 recent activities. (**Bug**: `$stats` is assigned the `JsonResponse` returned by `$this->getStats(...)` rather than an array.)
- `getStats` (JSON): Computes `total_logins_today`, `failed_logins_today`, `active_students` (distinct `student_id` within `hours`, default 24), `suspicious_count`, top 5 `top_locations` by city, and `hourly_activity` (last 24h).
- `show`: Displays single log entry with `student`.
- `StudentPortalActivityLog::logActivity($studentId, $action, $metadata = [])`: Static logger capturing IP, user agent, `session('student_portal_mobile')` (or metadata), and geolocation via `http://ip-api.com/json/{$ip}` (2s timeout; returns `['city' => 'Local', 'country' => 'Local']` for loopback/192.168.*). Errors are swallowed and logged to Laravel log.

### F15 — Services & Artisan Command
- **`OtpService`**:
  - `identifierHash(string $identifier)`: `hash_hmac('sha256', strtolower(trim($identifier)), config('app.key'))`.
  - `issue()`: Checks count of `otp_codes` for `(identifier_hash, purpose)` created in last `10` min; throws `ThrottleRequestsException` if `>= 3`. Generates 6-digit zero-padded CSPRNG code via `random_int(0, 999999)`, stores `Hash::make($code)`, caches plaintext in static `$testingCodes` only when `app()->environment('testing')`. Delivers via `WhatsAppService::sendOtp()`; falls back to `OtpSmsFallback::sendOtp()` if WhatsApp returns false.
  - `verify()`: Loads latest unconsumed `otp_codes` row for `(identifier_hash, purpose)`. Rejects if missing, expired, or `attempts >= 5`. Increments `attempts` before `Hash::check()`. Marks `consumed_at = now()` on success.
- **`UnifiedIdentifierService`**: DB-transactional `lockForUpdate()` sequence generator backed by `id_sequences`:
  - Receipt: `RCP-{year}-{6 digits}` (active academic year start year, else calendar year).
  - Enrollment: `UV-{coursePrefix}-{yy}{3 digits}` (`course.enrollment_prefix` or first 4 chars of name).
  - Student biometric ID: `{courseDigit}{yy}{3 digits}` (mapping `ADHM→2`, `MDHM→3`, `PDHM→4`, `DHM→1`, fallback `9`).
  - Faculty biometric ID: `5{yy}{3 digits}` (or `5{3 digits}` if `employee_id` contains digits).
  - Fee category code: `{3 uppercase letters}-{3 digits}`.
- **`BackfillParentPhoneHashes` (`parents:backfill-phone-hashes`)**: Chunks `parent_contacts` (200/batch) where `primary_phone IS NOT NULL AND primary_phone_hash IS NULL`, computes `ParentContact::phoneHash()`, updates via raw `DB::table()` query, prints updated/failed counts.

---

## 4. Business Logic & Rules

| Rule | Implementation |
|---|---|
| **OTP TTL & attempts** | `OtpService::TTL_MINUTES = 5` (300s), `MAX_ATTEMPTS = 5`, `RATE_LIMIT_MAX = 3` per `RATE_LIMIT_DECAY_MINUTES = 10` per `(identifier_hash, purpose)`. |
| **OTP delivery channel** | WhatsApp first (`WhatsAppService::sendOtp`), SMS fallback (`OtpSmsFallback::sendOtp`) only if WhatsApp returns `false`. |
| **Staff 2FA trigger** | Mandatory when user has any role in `['super-admin', 'admin', 'college-admin', 'finance', 'accountant', 'hr', 'principal', 'management']` OR any permission in `['manage financials', 'manage hr', 'manage payroll', 'manage users', 'manage roles', 'manage permissions', 'manage settings']`. Requires non-empty `users.phone`. |
| **Sanctum token expiry** | Staff: **30 days**. Student, Alumni, Parent, Learner: **90 days**. Admin-issued tokens: optional `expires_at` (`endOfDay()`) or never-expiring (`null`). |
| **Sanctum abilities** | Staff: `['staff']`. Active Student: `['student', 'device:mobile']`. Graduated Student: `['student', 'alumni', 'device:mobile']`. Parent: `['parent']`. Learner: `['learner', 'device:mobile']`. Admin-created: custom array or `['*']`. |
| **1-device lock** | Enforced for **Student** and **Learner** mobile logins (deletes all existing tokens with ability `device:mobile`; Student also revokes other `DeviceToken` rows). **Not** enforced for Staff (multi-device allowed, new-device alert sent) or Parent. |
| **Parent read-only rule** | `EnsureParentOwnsStudent` blocks any non-`GET|HEAD|OPTIONS` method with `403 PARENT_READ_ONLY` and requires valid numeric `X-Student-Id` linked via `parent_contacts.primary_phone_hash` or `students.father_mobile`. |
| **Anti-privilege-escalation** | In `UserController@store|update|bulkActions|destroy`: non-`super-admin` cannot create/edit/deactivate/delete `super-admin` users or assign roles they do not already possess. |
| **Last active admin guard** | Cannot deactivate, delete, or strip `admin`/`super-admin` role from the last active user holding either `admin` or `super-admin`. |
| **Self-protection guard** | Users cannot deactivate or delete their own account via `UserController` (but can self-delete via `ProfileController@destroy` with `current_password`). |
| **Protected core roles** | `RoleController@destroy` blocks deletion of `['super-admin', 'student', 'staff', 'college-admin', 'accountant']` and any role with `users()->count() > 0`. |
| **API token user eligibility** | `ApiTokenController::ALLOWED_ROLES = ['admin', 'staff', 'college-admin', 'super-admin', 'accountant']`. |
| **Admin role status filter** | `StaffActivityController` tracks exclusively `role('college-admin')` users with `status = 'active'`. |
| **Online indicator** | User considered online if their latest `activity_log` entry is `< 15` minutes old. |
| **Productivity score formula** | `min(100, (calls / target_calls) * 30 + (fees / target_fee) * 40 + (admissions / target_admissions) * 30)` where targets scale linearly by `daysCount`. |
| **Rate limiters** (`RouteServiceProvider`) | `otp-request`: 3/10m per identifier (`mobile`\|`enrollment_number`\|IP) & 10/h per IP. `otp-verify`: 5/10m per identifier & 15/h per IP. `api-v1-read`: 60/m. `api-v1-write`: 30/m. `content-key`: 30/m. `ai-interview`: 10/m. `api`: 60/m. Web login (`LoginRequest`): 5 attempts per `email|ip`. |

---

## 5. Options & Configurations

| Key / Setting | Source | Default / Values | Notes |
|---|---|---|---|
| `AUTH_GUARD` | `config/auth.php` | `'web'` | Session driver, Eloquent `App\Models\User` provider |
| `AUTH_MODEL` | `config/auth.php` | `App\Models\User::class` | |
| `AUTH_PASSWORD_BROKER` | `config/auth.php` | `'users'` | Reset table `password_reset_tokens`, expire `60` min, throttle `60` sec |
| `AUTH_PASSWORD_TIMEOUT` | `config/auth.php` | `10800` (3h) | Confirm-password window |
| `SANCTUM_STATEFUL_DOMAINS` | `config/sanctum.php` | `localhost,localhost:3000,127.0.0.1,127.0.0.1:8000,::1` + app URL | Stateful SPA cookies |
| `permission.models.role` | `config/permission.php` | `Spatie\Permission\Models\Role::class` | Custom `App\Models\Role` is **not** wired here |
| `permission.models.permission` | `config/permission.php` | `Spatie\Permission\Models\Permission::class` | |
| `permission.table_names` | `config/permission.php` | `roles`, `permissions`, `model_has_permissions`, `model_has_roles`, `role_has_permissions` | |
| `permission.register_permission_check_method` | `config/permission.php` | `true` | Registers permission check on Laravel Gate |
| `ANDROID_STUDENT_SHA256` | `PublicPlayPagesController` | `''` | Read via `env()` directly (no secret value documented) |
| `ANDROID_STAFF_SHA256` | `PublicPlayPagesController` | `''` | Read via `env()` directly |
| `staff_target_calls` | `Setting::get()` | `50` | Daily call target for `StaffActivityController` |
| `staff_target_fee` | `Setting::get()` | `20000` | Daily fee collection target (₹) |
| `staff_target_admissions` | `Setting::get()` | `1` | Daily admissions target |
| User `status` enum | DB / UI | `active`, `inactive`, `suspended` | Admin UI validates only `active\|inactive` |
| `activity-log/cleanup` `days` | Request param | `30` | `0` truncates entire `activity_log` table |

---

## 6. User Workflows

1. **Staff Web Login**: `GET /login` (no-cache) → submit email/password/remember → rate limit check → session regenerate → redirect `admin.dashboard` (or intended URL). Logout via `GET|POST /logout`.
2. **Staff Mobile Login (Standard)**: `POST /api/v1/staff/auth/login` → verifies password & active status → not sensitive → returns `otp_required: false`, 30-day token, `StaffMeResource`, registers `DeviceToken` + sends new-device alert if first time on that `device_id`.
3. **Staff Mobile Login (Sensitive Role/Permission)**: `POST /api/v1/staff/auth/login` → checks `phone` exists → sends 6-digit OTP via WhatsApp/SMS → returns `otp_required: true, expires_in: 300` → client calls `POST /api/v1/staff/auth/verify-otp` → returns 30-day token + `StaffMeResource`.
4. **Student Mobile Login**: `POST /api/v1/auth/student/request-otp` (enrollment_number + mobile) → OTP sent → `POST /api/v1/auth/student/verify-otp` → revokes prior `device:mobile` tokens & other devices → returns 90-day token (`alumni` ability if graduated) + `StudentMeResource`.
5. **Parent Mobile Login & Child Switching**: `POST /api/v1/auth/parent/request-otp` (mobile) → OTP sent → `POST /api/v1/auth/parent/verify-otp` → returns 90-day `parent` token + `children[]` → subsequent calls pass `X-Student-Id: <id>` on `GET /api/v1/parent/*` (enforced read-only by `EnsureParentOwnsStudent`).
6. **Learner Mobile Login**: `POST /api/v1/auth/learner/request-otp` → always 200 generic response → `POST /api/v1/auth/learner/verify-otp` → 1-device lock → returns 90-day `learner` token.
7. **Public Account Deletion (Google Play compliance)**: Visit `/delete-account` → `POST /delete-account/request-otp` → user receives OTP → `POST /delete-account` with OTP + optional reason → creates `pending` row in `account_deletion_requests`.
8. **Admin Staff Device Sign-Out**: `GET /admin/users/{user}` → inspect `staffDevices` → `DELETE /admin/users/{user}/devices/{device}` → deletes Sanctum token, marks revoked, logs activity, notifies user.
9. **API Token Lifecycle**: `GET /admin/api-tokens` → create token → copy one-time flashed `plainTextToken` → optionally test (`GET /test`), update, regenerate, export CSV, or revoke/cleanup expired.

---

## 7. Input & Output

### API Envelope (`App\Http\Responses\ApiResponse`)
All `/api/v1/*` JSON responses (and exceptions rendered in `bootstrap/app.php:57-100`):
```json
// Success
{ "success": true, "data": { ... }, "error": null, "meta": {} }
// Error
{ "success": false, "data": null, "error": { "code": "...", "message": "...", "errors": { ... } }, "meta": null }
```

### Key Request Inputs
| Endpoint | Fields | Type / Constraints | Required | Default |
|---|---|---|---|---|
| `POST /login` | `email`, `password`, `remember` | email, string, bool | email, password | `remember=false` |
| `POST /register` | `name`, `email`, `password`, `password_confirmation` | string(255), lowercase unique email, confirmed Password::defaults() | all | — |
| `POST /api/v1/staff/auth/login` | `email`, `password`, `device_id`, `device_name`, `platform`, `app_version` | email, str, str(128), str(128), str(20), str(32) | first 4 | platform/version `null` |
| `POST /api/v1/staff/auth/verify-otp` | `email`, `otp`, `device_id`, `device_name`, `platform`, `app_version` | email, digits(6), str(128), str(128), str(20), str(32) | first 4 | platform/version `null` |
| `POST /api/v1/auth/student/request-otp` | `enrollment_number`, `mobile` | str(64), regex `/^[6-9][0-9]{9}$/` | both | — |
| `POST /api/v1/auth/student/verify-otp` | `enrollment_number`, `otp`, `device_id`, `device_name` | str(64), digits(6), str(128), str(128) | all | — |
| `POST /api/v1/auth/parent/request-otp` | `mobile` | regex `/^[6-9][0-9]{9}$/` | yes | — |
| `POST /api/v1/auth/parent/verify-otp` | `mobile`, `otp`, `device_name` | regex, digits(6), str(128) | mobile, otp | `'Parent Mobile'` |
| `POST /api/v1/auth/learner/request-otp` | `mobile` | str(10..20) | yes | — |
| `POST /api/v1/auth/learner/verify-otp` | `mobile`, `otp`, `device_id`, `device_name` | str(10..20), size(6), str(120), str(120) | all | — |
| `POST /delete-account/request-otp` | `mobile` | regex `/^[6-9][0-9]{9}$/` | yes | — |
| `POST /delete-account` | `mobile`, `otp`, `reason` | regex, digits(6), str(500) | mobile, otp | `reason=null` |
| `POST /admin/users` | `name`, `email`, `password`, `password_confirmation`, `roles[]`, `status` | str(255), unique email, min:8 confirmed, exists `roles.name`, `active\|inactive` | name, email, password, roles | `status='active'` |
| `PUT /admin/users/{user}` | `name`, `email`, `password`, `roles[]`, `status` | unique ignore id, nullable min:8 confirmed, array of `roles.id` ints, `active\|inactive` | name, email | keeps existing status |
| `POST /admin/api-tokens` | `user_id`, `token_name`, `abilities[]`, `expires_at` | exists `users.id`, unique str(255), str(64)[], date after now | user_id, token_name | `abilities=['*']`, `expires_at=null` |

### Key API Resources
- `StaffMeResource`: `{ id, name, email, phone, status, roles: string[], permissions: string[], mentees: [{ id, name, enrollment_number, batch_id }] }`.
- `StudentMeResource`: `{ id, enrollment_number, name, email, student_mobile, status, batch_id, photo_url }`.
- `Learner` `/learner/me`: `{ id, name, mobile, email }`.

---

## 8. Validations & Error Handling

| Scenario | Error Code | HTTP Status | Message |
|---|---|---|---|
| API validation failure | `VALIDATION_FAILED` | `422` | Laravel validation message + `errors` map |
| Missing/invalid Sanctum token | `UNAUTHENTICATED` | `401` | `Unauthenticated.` |
| Missing role/permission/ability | `FORBIDDEN` | `403` | Exception message or `Forbidden.` |
| Route/model missing | `NOT_FOUND` | `404` | `Resource not found.` |
| Rate limiter exceeded | `RATE_LIMITED` | `429` | `Too many requests.` (or OTP message) |
| Staff wrong email/password | `INVALID_CREDENTIALS` | `401` | `Invalid email or password.` |
| Staff inactive/suspended | `ACCOUNT_INACTIVE` | `403` | `Your account is not active.` |
| Staff 2FA missing phone | `PHONE_REQUIRED` | `422` | `A registered phone number is required for OTP verification.` |
| Invalid or expired OTP | `OTP_INVALID` | `422` | `Invalid or expired OTP.` |
| Student enrollment/mobile mismatch | `INVALID_CREDENTIALS` | `422` | `No student found with that enrollment number and student mobile.` |
| Parent mobile not linked | `PARENT_NOT_FOUND` | `422` | `No student linked to this mobile number.` |
| Parent non-GET request | `PARENT_READ_ONLY` | `403` | `Parent accounts are read-only.` |
| Parent missing/invalid/unowned `X-Student-Id` | `STUDENT_ACCESS_DENIED` | `403` | `Valid X-Student-Id header is required.` / `You do not have access to this student.` |
| Unhandled API exception | `SERVER_ERROR` | `500` | Debug message if `app.debug`, else `Internal server error.` |
| Web DB refused/unavailable on login | — | `302` back | `System is currently unavailable. Please contact support.` |
| Web login throttle (5 attempts) | — | `302` / `422` | `trans('auth.throttle')` with `seconds` & `minutes` |

---

## 9. Roles & Permissions

### Middleware Aliases (`bootstrap/app.php:41-49`)
- `role` → `Spatie\Permission\Middleware\RoleMiddleware` (NOTE: `App\Http\Middleware\RoleMiddleware` is **unused**).
- `permission` → `Spatie\Permission\Middleware\PermissionMiddleware`
- `role_or_permission` → `Spatie\Permission\Middleware\RoleOrPermissionMiddleware`
- `abilities` → `Laravel\Sanctum\Http\Middleware\CheckAbilities`
- `ability` → `Laravel\Sanctum\Http\Middleware\CheckForAnyAbility`
- `parent.student` → `App\Http\Middleware\EnsureParentOwnsStudent`

*Legacy `app/Http/Kernel.php` defines `log.student.activity`, `check.payment.access`, and `debug.permissions`, but these are NOT registered in Laravel 11's `bootstrap/app.php`.*

### RBAC Helpers & Legacy Audit Middleware
- **`App\Helpers\PermissionHelper`**:
  - `getModuleIcon($module)`: maps 21 module keys (`users`, `roles`, `permissions`, `students`, `faculty`, `courses`, `subjects`, `batches`, `attendance`, `timetable`, `financials`, `reports`, `settings`, `inventory`, `hr`, `documents`, `admissions`, `events`, `api`, `backend`, `general`) to FontAwesome icons (fallback: `'cog'`).
  - `formatPermissionName($permission)`: `ucwords(str_replace(['_', '-'], ' ', $permission))`.
- **`App\Helpers\RoleHelper`**:
  - `getModuleIcon($module)`: duplicates `PermissionHelper::getModuleIcon()` with 18 keys (omits `permissions`, `api`, `backend`; fallback `'cog'`).
  - `getPermissionBadgeColor($permission)`: substring match (`view`→`info`, `create`→`success`, `edit`→`warning`, `delete`→`danger`, `manage`→`primary`, fallback `secondary`).
  - `formatPermissionName($permission)`: identical to `PermissionHelper::formatPermissionName()`.
  - `getPermissionDescription($permission)`: hardcoded descriptions for 10 `users`/`students` permissions (`view|create|edit|delete|manage`); returns `null` for all others.
- **`App\Http\Middleware\DebugPermissions`** (legacy alias `debug.permissions`, **not** registered in `bootstrap/app.php`):
  - If unauthenticated: logs `'403 Debug: No authenticated user'` with `route` and `url`.
  - If authenticated: logs `'Permission Check Debug'` (`Log::info`) containing `user_id`, `user_name`, `route_name`, `url`, `required_permissions`, `user_roles`, `user_permissions` (`getAllPermissions()`), and `permission_checks` (`$user->can($perm)` per required permission). Passes request through unconditionally.
  - **Security / bug notes**: exposes full user role/permission lists in application logs if attached; calls `$request->route()->getName()` without a null check.
- **`App\Http\Middleware\LogStudentActivity`** (legacy alias `log.student.activity`, **not** registered in `bootstrap/app.php`):
  - Post-response middleware: when `$request->route('student') && auth()->check()` and not `$request->ajax()` / `$request->wantsJson()`, calls `logStudentVisit()`.
  - `getActionFromRoute()` maps `admin.students.show`→`'profile'`, `admin.students.edit`→`'edit'`, `admin.students.update`→`'update'`, else `null`.
  - Debounces `profile` and `edit` views for 60 minutes via `Cache` key `"student_view_{$student->id}_by_{$user->id}_{$action}"`.
  - Logs Spatie `activity()` caused by auth user, performed on `$student`, with properties `route`, `ip_address`, `user_agent`, `type: 'page_visit'`.
  - **Bug note**: assumes `$request->route('student')` is always a bound `Student` model (fails if passed a raw ID string) and `$request->route()` is non-null.

### Route Protection Matrix
| Route Group | Middleware / Guards |
|---|---|
| `routes/auth.php` (guest) | `guest` |
| `routes/auth.php` (auth) | `auth` (verify/resend add `signed`, `throttle:6,1`) |
| `/profile`, `/dashboard` | `auth`, `verified` |
| `/admin/staff-activity*` | `auth`, `permission:view backend`, `role:super-admin` |
| `/admin/users*` | `auth`, `permission:view backend`, `permission:manage settings`, `permission:manage users` |
| `/admin/roles*` | `auth`, `permission:view backend`, `permission:manage settings`, `permission:manage roles` |
| `/admin/permissions*`, `/admin/permission-management` | `auth`, `permission:view backend`, `permission:manage settings`, `permission:manage permissions` (note: `permissions/sync` and `permissions/analytics` sit outside `manage permissions` and inherit `manage settings` only) |
| `/admin/api-tokens*` | `auth`, `permission:view backend`, `permission:manage settings`, `permission:manage api tokens` |
| `/admin/activity-log*` | `auth`, `permission:view backend`, `permission:manage settings` |
| `/admin/student-portal-logs*` | **`auth` only** (missing `permission:view backend` or role/permission guard) |
| `/admin/roles/search`, `/admin/permissions/search` | **`auth` only** |
| `/api/v1/staff/*` (base) | `api`, `auth:sanctum`, `abilities:staff`, `throttle:api-v1-write` |
| `/api/v1/staff/users*` | Base + `permission:manage settings` + `permission:manage users` |
| `/api/v1/staff/roles*` | Base + `permission:manage settings` + `permission:manage roles` |
| `/api/v1/staff/permissions*` | Base + `permission:manage settings` + `permission:manage permissions` |
| `/api/v1/staff/permissions/{analytics,sync}` | Base + `permission:manage settings` |
| `/api/v1/staff/users/{user}/devices*` | Base + `permission:manage users` |
| `/api/v1/staff/staff-activity*` | Base + `role:super-admin` |
| `/api/v1/auth/*` (public) | `throttle:otp-request` / `throttle:otp-verify` |
| `/api/v1/me*` | `auth:sanctum`, `abilities:student` |
| `/api/v1/parent/children` | `auth:sanctum`, `abilities:parent` |
| `/api/v1/parent/*` (child-scoped) | `auth:sanctum`, `abilities:parent`, `parent.student` |
| `/api/v1/learner/me` | `auth:sanctum`, `abilities:learner` |

---

## 10. Dependencies & Integrations

### Internal Modules & Packages
- **Laravel Sanctum**: Token issuing, validation, `abilities`/`ability` middleware, `personal_access_tokens`.
- **Spatie Laravel Permission**: Roles, permissions, pivots, Gate integration, cache (`PermissionRegistrar`).
- **Spatie Laravel Activitylog**: `activity()` logging on user status changes & device revocations; `Activity` model queried in `ActivityLogController` and `StaffActivityController`.
- **`NotificationService`**: Sends `new_device_login` and `device_signed_out` alerts.
- **Cross-module models used**: `Student`, `Attendance\ParentContact`, `FollowUp`, `Payment`, `Admission`, `Enquiry`, `Setting`, `Dashboard`, `UserDashboardPreference`, `IdSequence`, `AcademicYear`, `Course`, `Batch`.

### External Services
- **WhatsApp (`WhatsAppService::sendOtp`)**: Primary OTP delivery channel.
- **SMS Fallback (`App\Contracts\OtpSmsFallback`)**: Secondary OTP channel when WhatsApp fails.
- **ip-api.com (`http://ip-api.com/json/{$ip}`)**: Synchronous HTTP call (2s timeout, plain HTTP) in `StudentPortalActivityLog::getLocationFromIp()` for IP geolocation.

---

## 11. Database & Data Flow

| Table | Key Columns | Relationships / Notes |
|---|---|---|
| `users` | `id`, `name`, `email` (unique), `phone`, `placement_pin(4)`, `department`, `employee_id` (unique), `biometric_employee_code` (unique), `email_verified_at`, `last_login_at`, `status` (`active\|inactive\|suspended`, default `active`), `password`, `api_token(80)` (legacy unused unique col), `call_sync_enabled` (bool, default `true`), `remember_token`, `timestamps` | `hasOne(Student)`, `belongsToMany(Subject)`, `belongsToMany(Batch)` via `timetables`, `hasMany(UserSalaryStructure)`, `belongsTo(SalaryTemplate)`, `hasMany(Enquiry)`, `hasMany(Student)` as mentor/counselor, `hasMany(MentorGroup)`, `hasMany(MentorAllocation)`, `morphMany(PersonalAccessToken)`. (`role` column was dropped by `2025_06_19_081201`.) |
| `password_reset_tokens` | `email` (PK), `token`, `created_at` | Standard Laravel password reset broker. |
| `sessions` | `id` (PK), `user_id` (indexed), `ip_address`, `user_agent`, `payload`, `last_activity` (indexed) | Database session driver schema. |
| `roles` | `id`, `name`, `description` (nullable), `guard_name`, `timestamps` | Unique `(name, guard_name)`. |
| `permissions` | `id`, `name`, `guard_name`, `timestamps` | Unique `(name, guard_name)`. |
| `role_has_permissions`, `model_has_roles`, `model_has_permissions` | Spatie standard pivots | Cascade delete on role/permission. |
| `personal_access_tokens` | `id`, `tokenable` (morph), `name`, `token(64)` (unique), `abilities` (text JSON), `last_used_at`, `expires_at`, `timestamps` | Stores hashed Sanctum tokens for `User`, `Student`, `ParentContact`, `Learner`. |
| `device_tokens` | `id`, `tokenable` (morph), `device_id(128)`, `device_name(128)`, `fcm_token(512)`, `platform(20)`, `app_version(32)`, `token_id` (indexed), `app(20)` (default `'student'`), `notifications_enabled`, `last_seen_at`, `revoked_at`, `timestamps` | Unique `(tokenable_type, tokenable_id, device_id, app)`. |
| `otp_codes` | `id`, `identifier_hash(64)` (indexed), `code_hash`, `purpose(40)` (indexed), `attempts` (tinyint), `expires_at`, `consumed_at`, `timestamps` | Model `App\Models\OtpCode`: fillable `identifier_hash`, `code_hash`, `purpose`, `attempts`, `expires_at`, `consumed_at`; casts `attempts` (`integer`), `expires_at` (`datetime`), `consumed_at` (`datetime`); no relations or scopes (queried via `OtpService`). Composite index `(identifier_hash, purpose, created_at)`. |
| `learners` | `id`, `name`, `mobile(20)` (unique), `email`, `is_active` (bool, default `true`), `timestamps` | `morphMany(LearningEnrollment, 'owner')`. |
| `account_deletion_requests` | `id`, `mobile_hash(64)` (indexed), `mobile_last4(4)`, `requester_type(20)` (default `'student'`), `reason`, `status(20)` (default `'pending'`, indexed), `processed_by` (FK `users`, nullOnDelete), `processed_at`, `timestamps` | `belongsTo(User, 'processed_by')`. |
| `activity_log` | `id`, `log_name` (indexed), `description`, `subject` (nullable morph), `causer` (nullable morph), `event`, `batch_uuid`, `properties` (JSON), `timestamps` | Managed by Spatie Activitylog. |
| `student_portal_activity_logs` | `id`, `student_id` (nullable FK `students`, cascade), `action` (indexed), `ip_address`, `user_agent`, `mobile_number`, `location_data` (JSON), `metadata` (JSON), `is_suspicious` (bool, indexed), `flagged_reason`, `created_at` | No `updated_at` (`$timestamps = false`). |

---

## 12. Edge Cases

1. **Parent with multiple children / legacy `father_mobile`**: If a parent logs in using a mobile stored only in `students.father_mobile` (no `ParentContact` row), `verifyOtp` auto-creates a `ParentContact` linked to the first student, and `linkedStudents()` unions both `parent_contacts` and `father_mobile` matches.
2. **Graduated student login**: Receives `['student', 'alumni', 'device:mobile']` token ability automatically at `verifyOtp` time. Token ability does not auto-update if a student graduates later while holding a 90-day token.
3. **Staff inactive after OTP request**: `StaffAuthController@login` checks `$user->isActive()`, but `verifyOtp()` does **not** re-check `isActive()` if the user was deactivated between requesting and verifying the OTP.
4. **Student/Learner mobile regex mismatch**: `StudentRequestOtpRequest` and `ParentRequestOtpRequest` enforce Indian 10-digit regex `/^[6-9][0-9]{9}$/`, whereas `LearnerAuthController` accepts any string length `10..20` (allowing `+91` or non-numeric chars).
5. **Learner `device_tokens.app` collision**: `LearnerAuthController@verifyOtp` writes `app = 'student'` in `device_tokens`, sharing the `'student'` app bucket with `Student` (separated by `tokenable_type`).
6. **`ActivityLogController@index` search precedence bug**: `$query->where('description', 'LIKE', ...)->orWhere('log_name', 'LIKE', ...)` is **not wrapped in a closure**, so combining `search` with `causer_id`/`hide_system`/`from_date` breaks filter scoping.
7. **`StudentPortalActivityLog::getLocationFromIp()`**: Performs a synchronous plaintext `http://` call to `ip-api.com` during student login/activity; latency can add up to 2 seconds per logged request.
8. **Role update clears all permissions when checkbox list omitted**: `RoleController@update` calls `$role->syncPermissions([])` if `permissions` key is absent from the request.
9. **Last active admin check inconsistency**: `UserController@update` and `updateStatus` count active `admin`/`super-admin` users; `bulkActions` handles it per-user in a loop, meaning two admins selected together can deactivate the first and skip the second cleanly.
10. **Non-existent `phone` / `status` / `department` / `employee_id` in `UserController@store|update`**: Validation/assignment handles only `name`, `email`, `password`, `roles`, `status` — `phone`, `department`, `employee_id`, `biometric_employee_code`, and `placement_pin` are not editable via `UserController`.
11. **Duplicate routes in `routes/web.php`**: `toggle-call-sync` (lines 830 & 836), `staff-app` (177 & 178), `logout` (defined in both `auth.php` and `web.php`).

---

## 13. Existing Functionality Verification

- [x] Web session auth (login w/ no-cache headers + 5-attempt lockout, logout, register, password reset, confirm, update, email verification) — verified in `routes/auth.php`, `app/Http/Controllers/Auth/*`, `LoginRequest.php`.
- [x] Self-service profile edit/update/delete — verified in `ProfileController.php`, `ProfileUpdateRequest.php`.
- [x] Staff API login + conditional 2FA OTP + 30-day token + `DeviceToken` + new-device alert + logout + `/me` — verified in `StaffAuthController.php`, `StaffMeResource.php`.
- [x] Student API OTP login + 1-device lock + alumni ability + 90-day token + logout + `DELETE /auth/account` — verified in `StudentAuthController.php`.
- [x] Parent API OTP login + auto-created `ParentContact` + read-only `EnsureParentOwnsStudent` middleware + `/parent/children` + `/parent/me` — verified in `ParentAuthController.php`, `EnsureParentOwnsStudent.php`.
- [x] Learner API OTP login (anti-enumeration response) + 1-device lock + 90-day token + `/learner/me` — verified in `LearnerAuthController.php`.
- [x] Public `/delete-account` OTP flow & `/.well-known/assetlinks.json` — verified in `PublicPlayPagesController.php`.
- [x] Admin User CRUD, anti-privilege-escalation, last-active-admin guard, bulk actions, CSV export, device revocation, call-sync toggle — verified in `UserController.php`.
- [x] Role & Permission CRUD, sync, analytics, and permission-management dashboard — verified in `RoleController.php`, `PermissionController.php`, `PermissionManagementController.php`.
- [x] Admin API Token CRUD, regenerate, revoke-all, bulk revoke, cleanup, usage, export, test — verified in `ApiTokenController.php`.
- [x] `ActivityLogController`, `StaffActivityController`, `StudentPortalLogsController`, `SuspiciousActivityDetector` — verified in source.
- [x] `OtpService`, `UnifiedIdentifierService`, `BackfillParentPhoneHashes` — verified in source.
- [x] `App\Models\OtpCode` (fillable, casts; no relations/scopes) — verified in `app/Models/OtpCode.php`.
- [x] `App\Helpers\PermissionHelper` & `App\Helpers\RoleHelper` (module icons, name formatting, badge colors, descriptions) — verified in `app/Helpers/`.
- [x] `App\Http\Middleware\DebugPermissions` & `App\Http\Middleware\LogStudentActivity` (legacy `Kernel.php` middleware, not wired in `bootstrap/app.php`) — verified in `app/Http/Middleware/`.
- [ ] **Discrepancy — `StaffAccessControlController` returns Blade redirects on API routes**: `store/update/destroy` for users, roles, and permissions delegate directly to web controllers returning `RedirectResponse` instead of JSON `ApiResponse`.
- [ ] **Discrepancy — `StudentPortalLogsController@dashboard` passes `JsonResponse` to Blade**: Line 133 assigns `$stats = $this->getStats(...)` without decoding JSON.
- [ ] **Discrepancy — `student-portal-logs` & `roles/search` / `permissions/search` lack permission middleware**: Protected only by `auth` in `routes/web.php`.
- [ ] **Discrepancy — `App\Models\Role` is not wired in `config/permission.php`** and omits `description` from `$fillable`.
- [ ] **Discrepancy — `users.last_login_at` and `users.api_token`**: Migrations exist, but neither `AuthenticatedSessionController` nor `StaffAuthController` updates `last_login_at`, and `api_token` is unused in favor of Sanctum.
- [ ] **Discrepancy — `RegisteredUserController@store` assigns no role**: Self-registered users are redirected to `admin.dashboard` (`permission:view backend`) and will receive 403.
- [ ] **Discrepancy — `ActivityLogController@index` ungrouped `orWhere`** breaks combined search + filters.
- [ ] **Dead / Unrouted Code**:
  - `RoleController`: `clone`, `bulkAction`, `export`, `import` have no routes in `routes/web.php`.
  - `PermissionController`: `assignRole`, `removeRole`, `bulkCreate`, `applyTemplate`, `cleanupOrphaned`, `validateStructure` have no routes.
  - `PermissionManagementController`: all methods except `index` (`bulkCreate`, `syncPermissions`, `cleanupOrphaned`, `applyTemplate`, `copyPermissions`, `getAnalytics`, `generateReport`, `validateStructure`) have no routes.
  - `App\Http\Middleware\RoleMiddleware` is unused (`bootstrap/app.php` aliases Spatie's `RoleMiddleware`).
  - `app/Http/Kernel.php` middleware aliases (`log.student.activity`, `check.payment.access`, `debug.permissions`) are ignored by Laravel 11's `bootstrap/app.php`.
- [ ] **Runtime verification needed**: `WhatsAppService` / `OtpSmsFallback` provider behavior, `permission` seeder state in production DB, `student-portal-logs` Blade view handling of `$stats`, and `StaffAuthController@verifyOtp` inactive-user check.
