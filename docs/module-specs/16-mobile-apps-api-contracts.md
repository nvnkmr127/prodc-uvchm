# Module 16: Mobile Apps & API Contracts — Micro-Level Functional Specification

> **Source of truth:** Actual repository code under `mobile/`, `app/Http/Responses/ApiResponse.php`, `bootstrap/app.php`, `routes/api_v1.php`, and `routes/api_v1_staff.php`. Cross-checked against `docs/mobile-platform/10-prd.md` and `docs/mobile-platform/11-build-plan.md`. No secrets or `.env` values were read or included.

---

## 1. Module Overview

Module 16 covers the **UVCHM Mobile Monorepo** (`mobile/`) and its **API v1 contract layer** on the Laravel 11 backend. It uses **npm workspaces** (`Node >= 22`) to share typed networking and validation schemas across two distinct mobile applications without sharing UI components:

| Workspace Package | Path | Package Name | Stack | Purpose |
| :--- | :--- | :--- | :--- | :--- |
| Root Monorepo | `mobile/` | `uvchm-mobile` | npm workspaces, TypeScript 5.7, ESLint 9, Prettier 3.5, Vitest 3 | Orchestrates typechecking, linting, formatting, and unit tests |
| Shared Schemas | `mobile/packages/schemas` | `@uvchm/schemas` | Zod `^3.24.2` | Canonical envelope, error code enum, auth request/response, and `app-config` schemas |
| Shared API Client | `mobile/packages/api-client` | `@uvchm/api-client` | Native `fetch`, `@uvchm/schemas` | Envelope-unwrapping HTTP client with bearer auth, `X-Student-Id`, `FormData`, and GET retry |
| Student & Parent App | `mobile/apps/student` | `@uvchm/student` (`com.uvchm.student`) | Vite 6, React 19, React Router 7, Tailwind CSS 4, TanStack Query 5, React Hook Form 7, i18next, Capacitor 7 (Android) | Student, parent (read-only child switcher), and learner mobile client with EN/TE localization |
| Staff App | `mobile/apps/staff` | `@uvchm/staff` (`com.uvchm.staff`) | Expo `~53.0.0`, Expo Router `~5.0.0`, React 19, React Native `0.79.2`, TanStack Query 5, EAS Updates, Firebase Crashlytics | Staff/faculty mobile client with biometric lock, permission-driven menu, push, and native Android CallLog module |

### Backend API Foundation
- **`app/Http/Responses/ApiResponse.php`**: Standardized JSON envelope `{ success, data, error, meta }` via `ApiResponse::ok($data, $meta, $status)` and `ApiResponse::fail($code, $message, $status, $errors)`.
- **`bootstrap/app.php`**:
  - Mounts `routes/api_v1.php` under prefix `/api/v1` with middleware `api` (`name('api.v1.')`). **89 routes** defined.
  - Mounts `routes/api_v1_staff.php` under prefix `/api/v1/staff` with middleware `['api', 'auth:sanctum', 'abilities:staff', 'throttle:api-v1-write']` (`name('api.v1.staff.')`). **534 routes** defined.
  - Registers middleware aliases: `abilities` (`CheckAbilities`), `ability` (`CheckForAnyAbility`), `parent.student` (`EnsureParentOwnsStudent`), plus Spatie `role`, `permission`, `role_or_permission`.
  - Global exception renderer for `api/v1/*` converts `ValidationException` (422 `VALIDATION_FAILED`), `AuthenticationException` (401 `UNAUTHENTICATED`), `AuthorizationException`/`AccessDeniedHttpException` (403 `FORBIDDEN`), `ModelNotFoundException`/`NotFoundHttpException` (404 `NOT_FOUND`), `ThrottleRequestsException` (429 `RATE_LIMITED`), and `HttpExceptionInterface` (status-matched `HTTP_ERROR`) into the `ApiResponse::fail` envelope.

---

## 2. Features & Sub-Features

### 2.1 Shared Packages
- **`@uvchm/schemas`** (`src/envelope.ts`, `src/auth.ts`):
  - `apiErrorCodeSchema` (16 named codes + open string union)
  - `apiErrorSchema`, `apiMetaSchema`, `apiEnvelopeSchema(dataSchema)`
  - Auth & config schemas: `studentRequestOtpSchema`, `studentVerifyOtpSchema`, `parentRequestOtpSchema`, `parentVerifyOtpSchema`, `staffLoginSchema`, `staffVerifyOtpSchema`, `studentMeSchema`, `staffMeSchema`, `appConfigSchema`
- **`@uvchm/api-client`** (`src/client.ts`, `src/error.ts`):
  - `createApiClient(config)` returning `get`, `post`, `put`, `patch`, `delete`
  - Typed `ApiError` class carrying `code`, `status`, `message`, and optional field `errors`
  - Unit tests in `src/client.test.ts` (3 tests covering headers/unwrapping, error envelope throwing, and GET-only retry)

### 2.2 Student & Parent App (`mobile/apps/student`)
Implemented screens under `src/pages/`:
- **Auth & Gates:** `LoginPage.tsx` (Student/Parent tabs, OTP request/verify), `Gates.tsx` (`MaintenanceScreen`, `ForceUpdateScreen`)
- **Shell & Navigation:** `ShellLayout.tsx` (header with unread badge, parent child switcher `<select>`, 5-tab bottom bar: Home, Attendance, Fees, Learn, More)
- **Tab & Core Screens:** `TabScreens.tsx` (`HomeScreen` with readiness score bar for students, `MoreScreen` with EN/TE switcher & links, `PlaceholderTabScreen`), `ProfileIdPage.tsx`, `DocumentsPage.tsx`, `AttendancePage.tsx`, `FeesPage.tsx`, `TimetablePage.tsx`
- **Academics & Campus:** `AcademicsPage.tsx` (syllabus & marks), `FacultyDirectoryPage.tsx`, `DailyUpdatesPage.tsx`, `MentoringPage.tsx`, `OjtLogbookPage.tsx` (with signoff photo upload)
- **Learning (LMS):** `LearnPage.tsx`, `LessonPlayerPage.tsx` (video/audio playback with speed selector, in-memory AES-256-GCM textbook PDF decryption, rotating watermark)
- **Career & Alumni:** `PlacementsPage.tsx`, `ResumePage.tsx` (edit, AI polish, PDF render), `CertificatesPage.tsx`, `AlumniPage.tsx` (directory, career update, achievements)
- **Notifications:** `NotificationsPage.tsx` (inbox, mark read / read all), `NotificationSettingsPage.tsx` (category toggles for `classes`, `learning`, `placements`, `announcements`)
- **Libs & Tests:** `lib/api.ts`, `lib/storage.ts`, `lib/i18n.ts`, `lib/push.ts`, `lib/push-routes.ts` (+ `.test.ts`), `lib/version.ts` (+ `.test.ts`), `lib/crashlytics.ts`
- **Locales:** `src/locales/en.json` and `src/locales/te.json` (212 lines each — full key parity for implemented screens)

### 2.3 Staff App (`mobile/apps/staff`)
Implemented screens under `app/`:
- **Root Layout & Gates:** `app/_layout.tsx` (maintenance screen, force-update APK prompt, biometric idle-lock overlay, auth redirect)
- **Auth:** `app/login.tsx` (email + password, optional 6-digit OTP step)
- **Tabs:** `app/(tabs)/_layout.tsx` (single `index` tab: "Home"), `app/(tabs)/index.tsx` (greeting, global student search, permission-filtered menu list)
- **Feature Screens:**
  - `app/call-logs.tsx` (DPDP privacy notice & work SIM setup before first sync, auto-sync toggle, 7-day stats cards, status filter chips `all`/`outgoing`/`incoming`/`missed`, follow-up note editor, call list)
  - `app/announcements.tsx` (compose & schedule announcements with `all` or custom batch/course/role audience, push stats for `super-admin`/`manage settings`)
  - `app/mentoring-slots.tsx` (list, create with mode `in_person`/`online`/`phone` & capacity, delete slots)
  - `app/notifications.tsx` (inbox, mark read / read all)
  - `app/notification-settings.tsx` (category switches via `STAFF_PREFERENCE_CATEGORIES`)
- **Components & Libs:**
  - `components/PushHandler.tsx` (badge sync, foreground refresh, token listener, tap routing with `recipient_id` account guard)
  - `lib/api.ts`, `lib/auth.tsx`, `lib/storage.ts`, `lib/lock.ts`, `lib/idle.ts` (+ `.test.ts`), `lib/menu.ts` (+ `.test.ts`), `lib/push.ts`, `lib/push-channels.ts`, `lib/push-routes.ts` (+ `.test.ts`), `lib/updates.ts`, `lib/crashlytics.ts`, `lib/callLog.ts`, `lib/callMatch.ts` (+ `.test.ts`)
- **Native Android Module (`modules/call-log/`):**
  - Expo module `CallLog` (`expo-module.config.json`, `index.ts`)
  - Kotlin implementation: `CallLogModule.kt`, `CallerIdReceiver.kt`, `DirectoryCrypto.kt`
  - Features: `getCallsSince`, `getRecentCalls`, `syncLeadsDirectory`, `canDrawOverlays`, `openOverlaySettings`, `setSecure` (`FLAG_SECURE`), `getMissedAlerts`, `findRecordingsForCall`, `getCallRecordings`, `playRecording`/`pauseRecording`/`stopRecording`/`getPlaybackStatus`, events (`onCallEnded`, `onPlaybackStatusUpdate`)

---

## 3. Functional Logic

### 3.1 Token Lifecycle
- **Student/Parent (`mobile/apps/student/src/lib/storage.ts`):**
  - Stores token (`uvchm_student_token`), role (`uvchm_student_role`: `'student' | 'parent'`), active child ID (`uvchm_parent_student_id`), and generated device UUID (`uvchm_device_id`) in `@aparajita/capacitor-secure-storage`.
  - Sign-out sequence (`App.tsx`): `unregisterStudentPush()` → `POST /auth/logout` with `{ device_id }` (errors swallowed) → `tokenStorage.clearSession()` (retains `device_id`).
- **Staff (`mobile/apps/staff/lib/storage.ts`, `lib/auth.tsx`):**
  - Stores token (`uvchm_staff_token`), device ID (`uvchm_staff_device_id`), and unused `uvchm_staff_pin` in `expo-secure-store`.
  - On startup, reads token and calls `GET /staff/me`; on failure, clears token so user redirects to `/login`.
  - Sign-out sequence: `unregisterPush()` → `POST /staff/auth/logout` (errors swallowed) → `clearToken()`.

### 3.2 API Client Interceptors & Envelope Parsing (`@uvchm/api-client`)
- Strips trailing slashes from `baseUrl`; prepends `/` to relative `path`.
- Always sets `Accept: application/json`; attaches `Authorization: Bearer <token>` when `getToken()` returns truthy; attaches `X-Student-Id: <id>` when `getStudentId()` returns non-null/non-empty.
- Serializes non-`FormData` bodies as JSON (`Content-Type: application/json`); leaves `FormData` untouched so the runtime sets multipart boundary headers.
- Parses response JSON as `{ success, data, error, meta }`. If `!response.ok || !parsed || !parsed.success`, throws `ApiError(code, message, response.status, parsed?.error?.errors)`.
- Retries **once** on non-`ApiError` exceptions (network failures) for `GET` requests only (`maxAttempts = method === 'GET' ? 2 : 1`). Non-GET requests never auto-retry.

### 3.3 TanStack Query Patterns
- Both apps instantiate a default `new QueryClient()` with no custom global `staleTime`, retry override, or persistence plugin configured.
- Parent child switch (`ShellLayout.tsx`) persists the new `X-Student-Id` and calls `qc.invalidateQueries()` to refetch all active queries for the newly selected child.
- Push foreground receive listeners invalidate `['notifications']`/`['unread-count']` (Student) and `['staff-notifications']`/`['staff-unread-count']` (Staff).

### 3.4 Form Validation & i18n
- Student `LoginPage.tsx` uses `react-hook-form` with `@hookform/resolvers/zod` and shared schemas (`studentRequestOtpSchema`, `parentRequestOtpSchema`, plus local 6-digit `otpOnlySchema`).
- Staff `login.tsx` and feature forms (`call-logs.tsx`, `announcements.tsx`, `mentoring-slots.tsx`) currently use raw `useState` without `react-hook-form` or `@uvchm/schemas` Zod resolvers (even though `@hookform/resolvers` is installed in `apps/staff/package.json`).
- Student i18n (`src/lib/i18n.ts`) uses `i18next` + `react-i18next` with bundled `en.json` and `te.json` (`lng: 'en'`, `fallbackLng: 'en'`). Language switching works at runtime via `MoreScreen` but is **not persisted** to storage across restarts. Staff app is English-only.

### 3.5 Security, `FLAG_SECURE`, & Native Integrations
- **Biometric Idle Lock (Staff):** `lib/idle.ts` locks after `IDLE_LOCK_MS = 5 * 60 * 1000` (5 minutes) when `AppState` returns from `background`/`inactive` to `active`. `lib/lock.ts` invokes `LocalAuthentication.authenticateAsync({ promptMessage: 'Unlock UVCHM Staff', fallbackLabel: 'Use PIN' })`.
- **`FLAG_SECURE`:**
  - Student `LessonPlayerPage.tsx` attempts `Capacitor.Plugins.PrivacyScreen.enable()` / `disable()` via optional chaining, **but no `PrivacyScreen` plugin is installed in `mobile/apps/student/package.json`** (it silently no-ops).
  - Staff native module `CallLogModule.kt` exposes `setSecure(enabled: boolean)` using Android `WindowManager.LayoutParams.FLAG_SECURE`, but no Staff screen currently calls it.
- **Encrypted Caller-ID Directory (Staff Android):** `DirectoryCrypto.kt` generates/uses an Android Keystore AES-256-GCM key (`uvchm_directory_key`), encrypts directory JSON values, and hashes lookup keys with SHA-256 + salt (`uvchm.directory.v1:`).
- **Push Notifications:**
  - Student (`@capacitor/push-notifications`): creates 8 Android channels (`urgent`, `attendance`, `fees`, `classes`, `learning`, `placements`, `announcements`, `account`); deduplicates token registration in memory.
  - Staff (`expo-notifications` guarded by `Platform.OS !== 'web' && !isExpoGo`): creates 6 Android channels (`calls`, `approvals`, `admissions`, `faculty`, `alerts`, `updates`); updates launcher badge count from `/staff/notifications/unread-count`; guards against cross-account notification taps via `data.recipient_id !== String(user.id)`.
- **OTA Updates & Crashlytics:**
  - Staff `lib/updates.ts` runs `Updates.checkForUpdateAsync()` → `fetchUpdateAsync()` → `reloadAsync()` on non-`__DEV__` startup.
  - Both apps initialize Firebase Crashlytics on startup inside `try/catch` so missing native Firebase config never crashes boot.

---

## 4. Business Logic

### 4.1 Token Abilities & Role Gating
- Student/parent API enforces Sanctum abilities: `abilities:student`, `abilities:parent`, `abilities:learner`, `ability:student,parent,learner`, `ability:student,alumni`, `ability:student,learner`.
- Parent endpoints under `/parent/*` additionally apply `parent.student` (`EnsureParentOwnsStudent`), which validates the `X-Student-Id` header against the parent's linked children.
- Staff API enforces `abilities:staff` globally at mount time plus per-route Spatie `role:` / `permission:` middleware.

### 4.2 Call Sync & Matching Logic (`mobile/apps/staff/lib/callMatch.ts`, `lib/callLog.ts`)
- **Privacy Gate:** Sync cannot run until `hasSignedCallNotice()` is true (`uvchm_call_notice_signed_at` stored in SecureStore). Once signed, `uvchm_call_sync_enabled` defaults to `'1'` (on).
- **Phone Key Normalization:** `phoneKey(phone)` strips non-digits; returns `null` if `< 6` digits; otherwise returns the last 8 digits.
- **On-Device Filtering:** `leadCallsOnly(calls, leadKeys)` filters native `CallLog` rows against server-provided keys from `GET /staff/calls/numbers` so **personal calls never leave the device**.
- **Call Type Mapping:** Android `TYPE`: `2` → `outgoing`; `{1, 3, 7}` (incoming, missed, answered on another device) → `incoming`; `4` (voicemail), `5` (declined), `6` (blocked) are excluded.
- **Deduplication Key:** `externalRef = "${row.id}@${row.date}"`.
- **Pagination & Overlap:** Backfill window is 7 days (`BACKFILL_MS`); subsequent syncs rewind cursor by 24 hours (`OVERLAP_MS`) with page size `200`. `readPage()` detects newest-first vs oldest-first native responses and sets `truncated: true` instead of looping on newest-first full pages.
- **Missed Call Alert Suppression:** `markAlerted()` matches unanswered incoming calls against native `getMissedAlerts()` within `ALERT_MATCH_MS = 2 * 60 * 1000` (2 minutes) and sets `alertedOnDevice: true` so the server skips duplicate push alerts.
- **Recording Tagging:** `recordingFileName(externalRef, name)` prefixes uploaded audio as `call_<sanitizedRef>__<originalName>` (truncated to 255 chars), allowing exact timeline association via `recordingForCall()`.

### 4.3 Encrypted Learning Content Viewing (`LessonPlayerPage.tsx`)
- For `type === 'textbook'`, fetches `key_b64` and `iv_b64` from `GET /lessons/{lessonId}/key` in parallel with the encrypted blob from `stream_url`.
- Decrypts in memory using Web Crypto API (`crypto.subtle.importKey` + `crypto.subtle.decrypt` with `AES-GCM`).
- Creates a temporary `Blob` URL (`application/pdf`), renders in an `<iframe src="${pdfUrl}#toolbar=0&navpanes=0">`, and revokes the object URL on unmount/cleanup.
- Overlays a non-interactive rotating watermark (`name · enrollment_number · student_mobile`) moving across 4 corners every 12 seconds. Disables text selection (`select-none`) and context menu (`onContextMenu`).

---

## 5. Options & Configurations

### 5.1 Workspace & App Scripts
| Scope | Script | Command |
| :--- | :--- | :--- |
| `mobile/` | `typecheck` | `npm run typecheck --workspaces --if-present` |
| `mobile/` | `lint` | `eslint .` |
| `mobile/` | `format` | `prettier --write "packages/**/*.{ts,tsx,json}" "apps/**/*.{ts,tsx,json}"` |
| `mobile/` | `test` | `vitest run` |
| `mobile/apps/student` | `dev` / `build` / `typecheck` | `vite` / `vite build` / `tsc --noEmit` |
| `mobile/apps/staff` | `start` / `android` / `typecheck` | `expo start` / `expo run:android` / `tsc --noEmit` |

### 5.2 App & Build Configurations
- **Student (`capacitor.config.ts`):** `appId: 'com.uvchm.student'`, `appName: 'UVCHM Student'`, `webDir: 'dist'`.
- **Staff (`app.json`):** `name: 'UVCHM Staff'`, `slug: 'uvchm-staff'`, `scheme: 'uvchm-staff'`, `android.package: 'com.uvchm.staff'`, `version: '1.0.0'`, `updates.checkAutomatically: 'ON_LOAD'`, `runtimeVersion.policy: 'appVersion'`.
- **Staff EAS Profiles (`eas.json`):** `development` (devClient, internal APK), `preview` (internal APK, channel `preview`), `apk` (internal APK, channel `production`).
- **TypeScript (`tsconfig.base.json`):** `target: ES2022`, `moduleResolution: Bundler`, `strict: true`, `noUncheckedIndexedAccess: true`, `isolatedModules: true`.

### 5.3 Environment Variable Names (No Secrets)
- Student: `VITE_API_BASE_URL` (defaults to `https://portal.uvchm.com/api/v1`)
- Staff: `EXPO_PUBLIC_API_BASE_URL` (defaults to `https://portal.uvchm.com/api/v1`)

### 5.4 Remote Runtime Configuration (`GET /api/v1/app-config`)
Returns `{ student: { min_version, latest_version }, staff: { min_version, latest_version, apk_url }, maintenance_mode, attendance_threshold }`.

---

## 6. User Workflows

1. **Student OTP Login:** Enter `enrollment_number` + 10-digit `mobile` → `POST /auth/student/request-otp` → enter 6-digit OTP → `POST /auth/student/verify-otp` with `device_id` → token & role `'student'` stored in SecureStorage → enters `ShellLayout` Home tab.
2. **Parent OTP Login & Child Switching:** Select Parent tab → enter 10-digit `mobile` → `POST /auth/parent/request-otp` → verify OTP → receives `token` + `children[]` → selects first child as `X-Student-Id` → header dropdown switches active child and invalidates all React Query caches.
3. **Staff Login & Optional OTP:** Enter email/password → `POST /staff/auth/login` → if `otp_required: true`, shows 6-digit OTP step → `POST /staff/auth/verify-otp` → stores token in SecureStore → enters `(tabs)/index`.
4. **Encrypted Lesson Playback:** Student opens `/learn` → taps lesson → navigates to `/learn/lessons/:lessonId` → fetches `/playback` (and `/key` for textbooks) → streams/decrypts with rotating watermark → posts progress on pause/end/mark-completed.
5. **Staff Call Sync:** Open `/call-logs` → sign DPDP notice & optional Work SIM label → tap Sync Now → requests Android `READ_CALL_LOG` & `READ_PHONE_STATE` → refreshes encrypted caller directory → fetches `/staff/calls/numbers` → filters personal calls out locally → posts matching calls to `/staff/calls/sync` → updates cursor & stats.
6. **Announcement Broadcast:** Staff with `send announcements` opens `/announcements` → fills title/body/channel/audience/optional IST `send_at` → posts to `/staff/announcements` → refreshes list and push stats.

---

## 7. Input & Output

### 7.1 Shared Zod Schemas (`@uvchm/schemas`)
| Schema | Key Fields & Rules |
| :--- | :--- |
| `studentRequestOtpSchema` | `enrollment_number` (trimmed, 1–64 chars), `mobile` (`/^[6-9][0-9]{9}$/`) |
| `studentVerifyOtpSchema` | `enrollment_number`, `otp` (`/^\d{6}$/`), `device_id` (1–128), `device_name` (1–128) |
| `parentRequestOtpSchema` | `mobile` (`/^[6-9][0-9]{9}$/`) |
| `parentVerifyOtpSchema` | `mobile`, `otp` (`/^\d{6}$/`), `device_name` (optional, max 128) |
| `staffLoginSchema` | `email`, `password` (min 1), `device_id`, `device_name`, `platform?`, `app_version?` |
| `staffVerifyOtpSchema` | `email`, `otp` (`/^\d{6}$/`), `device_id`, `device_name`, `platform?`, `app_version?` |
| `studentMeSchema` | `id`, `enrollment_number`, `name`, `email?`, `student_mobile?`, `status?`, `batch_id?`, `photo_url?` |
| `staffMeSchema` | `id`, `name`, `email`, `phone?`, `status?`, `roles[]`, `permissions[]`, `mentees[]` |
| `appConfigSchema` | `student.{min,latest}_version`, `staff.{min,latest}_version,apk_url`, `maintenance_mode`, `attendance_threshold` |

### 7.2 API Envelope Contract
- **Success:** `{ "success": true, "data": <T>, "error": null, "meta": <object> }`
- **Failure:** `{ "success": false, "data": null, "error": { "code": "<CODE>", "message": "<text>", "errors"?: { "<field>": ["..."] } }, "meta": null }`

---

## 8. Validations & Error Handling

- **Standard Error Codes (`apiErrorCodeSchema`):** `VALIDATION_FAILED`, `UNAUTHENTICATED`, `FORBIDDEN`, `NOT_FOUND`, `RATE_LIMITED`, `INVALID_CREDENTIALS`, `OTP_INVALID`, `OTP_EXPIRED`, `PARENT_NOT_FOUND`, `PARENT_READ_ONLY`, `STUDENT_ACCESS_DENIED`, `ACCOUNT_INACTIVE`, `PHONE_REQUIRED`, `HTTP_ERROR`, `SERVER_ERROR`, `NETWORK_ERROR`.
- **Non-JSON Responses:** If `response.json()` fails, `@uvchm/api-client` falls back to `ApiError('HTTP_ERROR', "Request failed with status <status>", status)`.
- **Network Failures:** Retried once for `GET`; throws `ApiError('NETWORK_ERROR', message, 0)`.
- **Graceful Degradation:** Push initialization, Crashlytics initialization, OTA checks, caller directory sync, and logout API calls catch and ignore failures so startup/sign-out are never blocked.

---

## 9. Roles & Permissions

### 9.1 Student/Parent/Learner Routes (`routes/api_v1.php`)
- Public: `/health`, `/app-config`, `/catalog`, `/catalog/{course}`, `/auth/*/request-otp`, `/auth/*/verify-otp`, `/staff/auth/login`, `/staff/auth/verify-otp`
- `auth:sanctum` (any ability): `/auth/logout`, `/auth/account`, `/auth/device/fcm-token`
- `abilities:student`: `/me*`, `/documents*`, `/attendance*`, `/fees*`, `/payments*`, `/timetable`, `/syllabus`, `/marks`, `/faculty`, `/daily-updates*`, `/mentors*`, `/bookings*`, `/ojt/logs*`, `/opportunities*`, `/applications*`, `/readiness-score`, `/resume*`
- `abilities:parent` (+ `parent.student` for child-scoped routes): `/parent/children`, `/parent/me*`, `/parent/attendance*`, `/parent/fees*`, `/parent/payments*`, `/parent/timetable`, `/parent/syllabus`, `/parent/marks`, `/parent/faculty`, `/parent/daily-updates*` (read-only)
- `abilities:learner`: `/learner/me`
- `ability:student,parent,learner`: `/notifications*`, `/notification-preferences`
- `ability:student,alumni`: `/alumni`, `/me/career`, `/me/achievements`
- `ability:student,learner`: `/courses*`, `/lessons/{lesson}/playback`, `/lessons/{lesson}/key` (throttled `content-key`), `/lessons/{lesson}/progress`, `/certificates*`, `/quizzes*`

### 9.2 Staff App Menu & Permission Guards (`mobile/apps/staff/lib/menu.ts`)
- `super-admin` bypasses all permission filters.
- Permission-gated menu entries: `attendance` (`take/manage/view attendance`), `students` (`view/manage students`), `admissions` (`view/manage enquiries`, `manage admissions`), `fees` (`manage/view financials`), `calls` (`view call logs`), `approvals` (`manage leaves`, `manage students`), `announcements` (`send announcements`).
- Ungated entries: `dashboard`, `notifications`, `mentoring-slots`, `notification-settings`, `devices`.
- Backend enforces matching Spatie `role:`/`permission:` middleware across all 534 routes in `routes/api_v1_staff.php`.

---

## 10. Dependencies & Integrations

- **Student App:** `@aparajita/capacitor-secure-storage`, `@capacitor/core`, `@capacitor/android`, `@capacitor/push-notifications`, `@capacitor-firebase/crashlytics`, `@tanstack/react-query`, `react-hook-form`, `@hookform/resolvers`, `i18next`, `react-i18next`, `react-router-dom`, `tailwindcss` v4.
- **Staff App:** `expo` 53, `expo-router` 5, `expo-secure-store`, `expo-local-authentication`, `expo-notifications`, `expo-updates`, `expo-constants`, `expo-device`, `@react-native-firebase/app`, `@react-native-firebase/crashlytics`, `@tanstack/react-query`, `react-hook-form`, `@hookform/resolvers`, plus local Android native module `modules/call-log`.
- **Backend API v1:** Laravel Sanctum token abilities, Spatie Laravel Permission, `EnsureParentOwnsStudent`, named throttles (`otp-request`, `otp-verify`, `api-v1-read`, `api-v1-write`, `content-key`), FCM push pipeline.

---

## 11. Database & Data Flow

Mobile apps have **no local SQLite database**; all state is held in:
1. **Encrypted Key-Value Storage:** `SecureStorage` (Student) / `SecureStore` (Staff) for bearer tokens, device IDs, active parent child ID, call-sync notice timestamp, cursor, work SIM label, and last sync timestamp.
2. **Encrypted Android SharedPreferences (Staff only):** `DirectoryCrypto.kt` stores caller-ID JSON encrypted with AES-256-GCM (Android Keystore) indexed by salted SHA-256 `phoneKey` hashes.
3. **In-Memory Query Cache:** TanStack Query manages all API responses; invalidated on mutations, push receipt, and parent child switch.
4. **Server Sync:** All mutations write directly to Laravel `/api/v1/*` endpoints. No offline write queue is implemented.

---

## 12. Edge Cases

- **Student app in browser / non-native:** `Capacitor.isNativePlatform()` guards push notifications and Crashlytics so web previews do not error.
- **Staff app in Expo Go / web:** `isExpoGo` and `nativeModule` guards safely disable `expo-notifications` and `CallLog` (`NativeCallLog === null`).
- **Newest-first Android call log OEM quirk:** `readPage()` detects descending timestamps and sets `truncated: true` to prevent infinite re-reading of the same page.
- **Cross-account push tap on shared staff phone:** `PushHandler` drops notification taps if `data.recipient_id !== String(user.id)`.
- **Version comparison:** `isVersionLower()` parses dot-separated integers with `|| 0` fallback and pads mismatched lengths.
- **Lost Keystore key in `DirectoryCrypto`:** `open()` catches decryption errors and returns `null`, causing a clean cache miss until the next directory sync.
- **Logout while offline:** Both apps catch logout HTTP errors and always clear local auth tokens.

---

## 13. Existing Functionality Verification

| Area | Status | Notes / Verified Discrepancies |
| :--- | :--- | :--- |
| Monorepo (`@uvchm/schemas`, `@uvchm/api-client`) | **Implemented** | Complete with envelope, error codes, auth schemas, and Vitest tests |
| Student App UI (20+ screens, EN/TE i18n) | **Implemented** | Covers auth, gates, home, profile/ID, docs, attendance, fees, timetable, academics, faculty, daily updates, mentoring, OJT, LMS player, placements, resume, certificates, alumni, notifications |
| Student App `FLAG_SECURE` (`PrivacyScreen`) | **Gap / Bug** | `LessonPlayerPage.tsx` calls `Capacitor.Plugins.PrivacyScreen.enable()`, which is **not installed** in `mobile/apps/student/package.json` — silently no-ops |
| Student App language persistence | **Gap** | `i18n.changeLanguage()` works in-session only; resets to `'en'` on app restart |
| Student App offline cache / write queue | **Planned / Missing** | `11-build-plan.md` notes offline ID card/timetable cache; `QueryClient` has no persister configured |
| Staff App Auth, Gates, Idle Lock, OTA, Push | **Implemented** | Works via `expo-secure-store`, `expo-local-authentication`, `expo-updates`, `PushHandler` |
| Staff App Call Logs + Native Android Module | **Implemented** | Complete Kotlin module with AES-256-GCM caller directory, DPDP notice gate, recording finder/player, and `callMatch.ts` tests |
| Staff App Home Menu Navigation | **Gap / Bug** | `app/(tabs)/index.tsx` renders menu items as plain `<View><Text>` with no `<Pressable>` navigation; screens for `/attendance`, `/students`, `/admissions`, `/fees`, `/approvals`, `/devices` do not exist yet |
| Staff App Push Route Mismatch | **Gap / Bug** | `lib/push-routes.ts` maps `missed_call` to `/calls` (actual route is `/call-logs`) and `leave_request` to `/approvals` (screen does not exist) |
| Staff App `FLAG_SECURE` & PIN Fallback | **Gap** | Native `setSecure()` and `staffStorage.getPin/setPin` exist but are never called by any screen |
| Staff App Zod Form Validation | **Gap** | `@hookform/resolvers` is installed, but staff screens use raw `useState` without Zod validation |
| Backend API v1 Coverage vs Mobile UI | **Discrepancy** | `routes/api_v1.php` has **89 routes** and `routes/api_v1_staff.php` has **534 routes**, far ahead of the **5 implemented Staff feature screens** and missing Student screens (e.g. `/quizzes`, `/learner/*`, `/auth/account` deletion) |
| `11-build-plan.md` Checkbox Drift | **Doc Drift** | Only T1.12 and T3.1 are ticked `[x]` in `11-build-plan.md`, even though T1.13–T1.16, T5.4, and much of Phases 1–4 are already implemented in code |
