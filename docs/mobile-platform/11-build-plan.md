# 11. Build Plan (for the AI coding agent)

The ordered list of tasks that builds [10-prd.md](./10-prd.md). Written for an AI coding agent (Google Antigravity) with a human reviewing every pull request. Rules the agent must follow are in [`/AGENTS.md`](../../AGENTS.md); the `/build-task` workflow ([`.agents/workflows/build-task.md`](../../.agents/workflows/build-task.md)) runs one task end to end.

## How to use this file

* **One task = one branch = one pull request.** Branch name `task/<id>-<short-name>`, e.g. `task/T1.4-attendance-threshold`.
* **Order:** take the first unchecked task whose **Needs** are all checked. Backend and app tasks of the same phase may run in parallel in separate agent sessions.
* **Tasks marked ✋** need the owner's written OK in the PR before merge (they change behaviour people use today, or touch money).
* **Coarse tasks** (later phases) say *"Split first"*: the agent writes the sub-tasks into this file as `T5.3a`, `T5.3b`… in its first PR, then builds them one by one.
* **When a task is done:** tick its box, add the PR link after it, and fix any detail doc the work proved wrong.
* **Every task's "Done when"** also includes: `php artisan test` green, `vendor/bin/pint --dirty` clean, `vendor/bin/phpstan analyse` no new errors; for app tasks `npm run typecheck && npm test` green in `mobile/`.

## Where code goes

| What | Where |
| :--- | :--- |
| Laravel API, migrations, services, tests | This repo, as today (`app/`, `routes/api_v1.php`, `routes/api_v1_staff.php`, `database/migrations/`, `tests/`) |
| Both apps and shared packages | This repo under **`mobile/`** (npm workspaces): `mobile/apps/student` (Vite + React + Capacitor), `mobile/apps/staff` (Expo), `mobile/packages/schemas` (Zod), `mobile/packages/api-client` (typed fetch client). Paths written as `apps/staff/…` in doc 07 mean `mobile/apps/staff/…` |
| Ridhzo code to copy (read-only) | `~/Documents/ridhzo app` (Expo app) and `~/Documents/ridhzo` (server). Add both folders to the Antigravity workspace. **Never edit them** |

Production deploys with `git pull origin main` on the server (`deploy.sh`), so **nothing reaches `main` without a reviewed PR**. `mobile/` is never built on the server.

---

## Stage 0: Safety and security (do first, ship to production on its own)

- [ ] **T0.1 Safe test database.** Today `phpunit.xml` has no test DB, so `php artisan test` runs against whatever `.env` points to.
  * Do: add `.env.testing.example` with `DB_DATABASE=uvchm_testing`; in `phpunit.xml` set `DB_DATABASE` to `uvchm_testing`; add a guard in `tests/TestCase.php` that stops the run if the connected database name does not end in `_testing`; document `cp .env.testing.example .env.testing` + `php artisan migrate --env=testing` in AGENTS.md.
  * Done when: tests refuse to run against a non-`_testing` database; existing tests pass on `uvchm_testing`.
- [ ] **T0.2 Close open dashboard endpoints.** Needs T0.1.
  * Do: the `api` prefix group in `routes/web.php` with only `web` middleware (`api/college-admin/academic-metrics`, `api/college-admin/enrollment-trends`, `api/dashboard/attendance-data`, `api/dashboard/my-payment-data`, `api/dashboard/my-activities`): add `auth` and the same role the web dashboard uses. Find callers in `resources/` first; if a route has none, delete it instead.
  * Tests: a guest gets 401/302 on each; a logged-in user with the role gets 200.
  * Done when: tests pass and the web dashboards still load (check their JS fetches send the session cookie).
- [ ] **T0.3 Delete debug routes.** Needs T0.1.
  * Do: remove `GET /csrf-debug`, `GET /test-route-conflict`, `ANY /api/debug-realtime`, `GET /api/test`, `GET /api/v1/test`, `GET /api/v1/profile` (`Api\TestController`) and the controller if nothing else uses it.
  * Tests: each returns 404.
- [ ] **T0.4 Broken attendance webhook routes.** `POST /api/attendance` and `POST /api/webhooks/attendance` point to `Api\AttendanceController@store`, which does not exist.
  * Do: search logs (`storage/logs`) and biometric/eTimeOffice config for callers. No caller → delete both routes. Caller found → stop and ask.
- [ ] **T0.5 Free the `/api/v1/` namespace.** Needs T0.3.
  * Do: move the existing `/api/v1/students/*` and `POST /api/v1/admin/students` routes to `/api/v1/staff/…` (same controllers, `auth:sanctum` + permission), after finding their callers. Keep `POST api/v1/webhooks/{slug}` exactly as it is.
  * Done when: `php artisan route:list --path=api/v1` shows only webhooks and staff routes.
- [~] **T0.6 (Skipped — no change) Keep allowing `father_mobile` on the web student portal.** `StudentPortalController::authenticate` continues to accept both `student_mobile` and `father_mobile` as today.
  * Note: only the mobile API separates student (`student_mobile` only, T1.7) and parent (`father_mobile` / `primary_phone_hash`, T1.8) tokens.

## Phase 1: Foundation (student weeks 1–3) and S-A (staff weeks 1–3)

### Backend
- [ ] **T1.1 API skeleton.** Needs Stage 0.
  * Do: `routes/api_v1.php`, `routes/api_v1_staff.php` registered in `bootstrap/app.php`; `App\Http\Responses\ApiResponse` (`ok($data, $meta)`, `fail($code, $message, $status)`); exception rendering for `api/v1/*` that always returns the envelope (validation → 422 `VALIDATION_FAILED` with field errors, auth → 401, policy → 403, not found → 404, throttle → 429); named rate limiters from [05 §2](./05-api-auth-and-data-model.md#2-api-conventions); `GET /api/v1/health`.
  * Tests: envelope shape for success and each error status.
- [ ] **T1.2 App config.** Needs T1.1. `GET /api/v1/app-config` (public): `min_version`, `latest_version` for `student` and `staff`, `maintenance_mode`, `attendance_threshold`, `staff_apk_url`, read from `Setting`. Settings editable in the web admin settings page.
- [ ] **T1.3 Roles.** Seeder adds `principal`, `management`, `hod`, `placement-officer`, `alumni` and the new permissions `view call logs`, `listen call recordings`, `send announcements`. Idempotent; never removes existing permissions.
- [ ] **T1.4 ✋ Attendance threshold setting.** Needs T0.1.
  * Do: first write tests pinning today's results at 75% for each of the ~8 places that hard-code it (`Traits/Attendance/CalculatesMetrics`, `Models/Attendance/AttendanceCache`, `MenteeController`, `Student/DashboardController`, `Admin/AttendanceReportController`, `Admin/FacultyAttendanceReportController`, `Admin/StudentAnalyticsController`; grep for others). Then replace each with `Setting::get('attendance_threshold', 75)`. Tests still pass at 75 and change when the setting is 90.
  * Careful: `75` also appears in unrelated code (grade bands, sizes). Change only attendance-threshold checks.
- [ ] **T1.5 R2 storage.** Install `league/flysystem-aws-s3-v3`; `r2` disk in `config/filesystems.php` from env; `App\Support\SignedFile::url($key, $seconds)` for private files. Test with `Storage::fake('r2')`.
- [ ] **T1.6 OTP service.** Needs T1.1. `otp_codes` table and `OtpService` (6 digits, hashed, 5-minute expiry, 5 attempts, rate limits) sending through the existing `WhatsAppService` with SMS fallback interface; in `testing` the code is readable from a fake. Tests: expiry, attempts, rate limit, reuse rejected.
- [ ] **T1.7 Student login and device lock.** Needs T1.6. `HasApiTokens` on `Student`; `device_tokens` table; `POST auth/student/request-otp`, `verify-otp`, `logout`, `GET me`; `student_mobile` only; verify revokes other `device:mobile` tokens; token 90 days. Tests per [05 §1](./05-api-auth-and-data-model.md#login-flows), including "father's number cannot log in as student".
- [ ] **T1.8 Parent login.** Needs T1.6. `primary_phone_hash` on `parent_contacts` + backfill command (decrypts `primary_phone`); `HasApiTokens` on `ParentContact`; `auth/parent/request-otp`, `verify-otp` (returns children); middleware `EnsureParentOwnsStudent` reading `X-Student-Id`. Tests: sibling switch, a child of another parent → 403, write endpoints → 403.
- [ ] **T1.9 Staff login and devices.** Needs T1.6. Endpoints in [08 §5](./08-api-catalogue.md#staff-login-and-devices-s-a): login (OTP when the user has a sensitive role: finance, HR, users, permissions, settings), `verify-otp`, `logout`, `GET staff/me` (roles, permissions, mentees), my devices, admin sign-out of another user's device. Tests for each path.
- [ ] **T1.10 Push foundation.** Needs T1.7, T1.9. Everything in [09 §9](./09-push-notifications.md#9-build-plan-and-cost) "Student Phase 1": port Ridhzo's `fcm.ts` to `App\Services\Push\FcmSender` (Laravel `Http`, `openssl_sign`, no SDK) and its tests; `config/push.php` channels; `NotificationService::notify()` (inbox row → preferences → quiet hours → queued `SendPush` after commit → `notification_logs`); `Notifiable` on `Student` and `ParentContact`; `notification_preferences` polymorphic migration; token, inbox and preferences endpoints for both apps. Only the security events in this task; feature events come with their features.
- [ ] **T1.11 Lookups.** Needs T1.9. `GET staff/lookups?types=…` per [08 §5](./08-api-catalogue.md#lookups-replaces-72-form-pages), filtered by permission, cached 10 minutes.
- [x] **T1.12 S1 dashboard and search APIs.** Needs T1.9. Split into:
  - [x] **T1.12a Global search & server time.** `GET /api/v1/staff/global-search`, `GET /api/v1/staff/search`, `GET /api/v1/staff/server-time` via shared `GlobalSearchService`.
  - [x] **T1.12b Dashboard & metrics.** `GET /api/v1/staff/dashboard*`, `POST /api/v1/staff/dashboard/metrics`, `GET /api/v1/staff/faculty/dashboard` (using existing dashboard services).
  - [x] **T1.12c Calendar & profile.** `GET /api/v1/staff/calendar`, `POST /api/v1/staff/follow-up-calendar/update`, `PATCH/DELETE /api/v1/staff/profile`.

### Apps
- [ ] **T1.13 Mobile monorepo.** `mobile/package.json` (npm workspaces, Node 22 LTS or later), shared `tsconfig`, ESLint + Prettier, Vitest; `packages/schemas` (Zod: envelope, error codes, auth, me); `packages/api-client` (fetch wrapper: base URL, bearer token, `X-Student-Id`, unwraps the envelope, throws typed `ApiError`, one retry on network error for GETs only). Add `mobile/node_modules`, `mobile/**/android/app/build`, `*.keystore`, `google-services.json` to `.gitignore`.
- [ ] **T1.14 Student app shell.** Needs T1.13, T1.7. Vite + React + TypeScript + Tailwind + React Router + TanStack Query + React Hook Form + Zod; Capacitor Android (`com.uvchm.student`); token in encrypted storage (`@aparajita/capacitor-secure-storage`); OTP login screens for student and parent; force-update and maintenance screens from `app-config`; bottom tabs (Home, Attendance, Fees, Learn, More); English + Telugu strings (i18next); Crashlytics.
- [ ] **T1.15 Staff app shell.** Needs T1.13, T1.9. Start from the Ridhzo app's structure (Expo Router, `lib/api`, `lib/auth`, `lib/storage`, TanStack Query); package `com.uvchm.staff`; login + OTP; PIN / fingerprint lock with `expo-local-authentication` and 5-minute idle lock; menu built from `me.permissions`; global student search; EAS `apk` build profile; `expo-updates`; update prompt from `app-config`; Crashlytics.
- [ ] **T1.16 Push in both apps.** Needs T1.10, T1.14, T1.15. Staff: copy Ridhzo `lib/push.ts` and `components/PushHandler.tsx` (keep the token-listener fix), channels from [09 §5](./09-push-notifications.md#5-android-channels). Student: same behaviour with `@capacitor/push-notifications`. Inbox screen, badge, deep links, settings screen in both.
### Web
- [ ] **T1.18 Web: staff phones on the Users page.** Needs T1.9. "Phones" panel on `admin/users/{user}`: device name, app version, last seen, notifications on/off, **Sign out this phone** (`manage users`), logged in the activity log. Call-sync columns added in T5.6. See [12](./12-web-changes.md) §2.
- [ ] **T1.19 Web: staff APK download page.** Needs T1.2. `/staff-app` behind staff login: current version, download (signed R2 URL from `app-config`), install steps. Never public. See [12](./12-web-changes.md) §4.

- [ ] **T1.17 Phase 1 device check.** Run the device checklist rows for login, lock, force update and push on a Xiaomi and a Samsung phone; record results in the PR.

## Phase 2: Student core (weeks 4–6)

- [ ] **T2.1 Profile, change requests, QR ID.** STU-03, STU-04. Endpoints from [05 §3](./05-api-auth-and-data-model.md#3-endpoint-map-by-module); reuse `StudentRequestController` logic via a service; ID card offline.
- [ ] **T2.2 Documents vault.** STU-05. `student_documents`, R2 upload with type and size checks, admin verify in web and Staff app (S14), push on decision.
- [ ] **T2.3 Attendance.** STU-06. Read-only from existing `Api\AttendanceController` / attendance logic as-is (do not alter existing student/parent attendance logic or calculations); parent access.
- [ ] **T2.4 ✋ Fees and receipts.** STU-07. Read-only from existing fee services/logic as-is (do not alter existing student/parent finance calculations or logic); receipt PDF through the same code as the web receipt; parent access. Totals tested against the web for 5 real-shaped students.
- [ ] **T2.5 Timetable.** STU-08, offline cache.
- [ ] **T2.6 Parent screens and child switcher.** PAR-01, PAR-02.
- [ ] **T2.7 Student and parent alerts.** PAR-03 and the attendance/fee rows of [09 §4](./09-push-notifications.md#students-and-parents-student-app): hook `attendance:send-daily-absent-webhook`, `SendLowAttendanceAlerts`, `payments:enhanced-reminders`, payment store into `NotificationService::notify()`; WhatsApp stays as it is.
- [ ] **T2.9 Web: student App tab.** Needs T1.7, T1.8. Tab on `admin/students/{student}`: phone, last app login, notifications on/off, **Reset device** (revokes the `device:mobile` token, logged), linked parent accounts. See [12](./12-web-changes.md) §2.
- [ ] **T2.10 Web: public pages for Play.** `/privacy` (content from the DPDP notice, owner approves wording ✋), `/delete-account` (mobile + OTP → deletion request, rate-limited), `/.well-known/assetlinks.json` for both app package names. See [12](./12-web-changes.md) §4.
- [ ] **T2.8 Play closed testing.** Needs T2.10. Signed AAB, internal track, privacy notice and consent screen (DPDP), Data Safety draft.

## S-B: Faculty (staff weeks 4–7). Must finish before Phase 3

- [x] **T3.1 S2 faculty daily work.** Split into:
  - [x] **T3.1a Mentees & availability.** `GET /api/v1/staff/my-mentees`, `GET /api/v1/staff/my-mentees/{student}`, `POST /api/v1/staff/my-mentees/{student}/notes`, `POST /api/v1/staff/my-mentees/{student}/escalate`, `POST /api/v1/staff/my-availability` via `MenteeService`.
  - [x] **T3.1b Faculty leave & HR approvals.** `GET/POST /api/v1/staff/faculty/my-leave`, `GET /api/v1/staff/leave-applications`, `POST /api/v1/staff/leave-applications/{application}/update-status`.
- [ ] **T3.2 Daily updates (faculty post).** `daily_updates`, `daily_update_reads`, attachments to R2, push to the batch.
- [ ] **T3.3 Approvals inbox (S14).** Leave, profile changes, documents, with push to approvers and applicants.
- [ ] **T3.4 Faculty alerts.** Attendance not marked 15 minutes after class; mentee absent 3 days.

## Phase 3: Academics, daily updates, mentoring (student weeks 7–9)

- [ ] **T4.1 Syllabus, internal marks, faculty directory.** STU-09.
- [ ] **T4.2 Daily updates feed.** STU-10 (reads T3.2's data).
- [ ] **T4.3 Mentoring.** STU-11, Staff app slot management, reminders.
- [ ] **T4.4 OJT logbook.** STU-12.

## S-C: Students, admissions and call logs (staff weeks 8–12)

- [ ] **T5.1 S3 admissions and enquiries.** Split first. Extraction from `EnquiryController`, `AdmissionController`.
- [ ] **T5.2 S4 students.** Split first. Extraction from `Admin\StudentController`.
- [ ] **T5.3 Call logs backend.** Split first. Port Ridhzo `callSync.test.ts` and `callStats.test.ts` to PHPUnit **first**; then `call_logs`, `call_log_links`, `call_recordings`, `users.last_call_sync_at`; `CallSyncService` (match keys, caller directory, sync, sibling linking, missed-call alerts), `CallStats`; endpoints in [05 §3](./05-api-auth-and-data-model.md#3-endpoint-map-by-module). All rules in [07 §6](./07-staff-app.md#6-call-logs-students--parents).
- [ ] **T5.4 Call logs in the Staff app.** Needs T5.3. Copy `modules/call-log/` (renaming `ridhzo_*` keys), `lib/callMatch.ts`, `lib/callLog.ts`, `app/call-logs.tsx` from the Ridhzo app; point API calls at `/api/v1/staff/calls/*`; work-SIM setting; signed-notice screen before first sync.
- [ ] **T5.5 ✋ Call recordings.** Needs T5.4 and Decision #9. Upload, playback via signed URL, `listen call recordings`, activity log, 6-month deletion job.
- [ ] **T5.6 Calls in the web admin.** Calls page (Ridhzo `/calls` layout), student profile Calls tab, calls in enquiry/admission follow-up history, call-sync on/off and last sync on the Users page (T1.18), all in Blade.

## Phase 4: Placements and resume (student weeks 10–11)

- [ ] **T6.1 Placements.** STU-13: opportunities, eligibility filter, applications, offers; extend the existing placement portal.
- [ ] **T6.2 Resume builder.** STU-14: templates, OpenRouter polish (server-side, saved once), PDF to R2.
- [ ] **T6.3 Readiness score.** STU-15.

## S-D: Fees and payments (staff weeks 13–16)

- [ ] **T7.1 ✋ S7 fees and payments.** Split first. Extraction from `ComponentPaymentController`, `PaymentReminderController` and the rest of S7 in 08 §8. **Release blocker:** a parity test suite comparing web and API totals for a full month of seeded data.

## Phase 5: Learning centre (student weeks 12–14)

- [ ] **T8.1 Content pipeline and key server.** Split first. BE-15 per [02](./02-tech-stack-and-security.md): HLS AES-128 packaging script, key endpoint with 1-device check, encrypted textbook delivery.
- [ ] **T8.2 Player and reader.** STU-16: HLS player, audio, textbook reader, `FLAG_SECURE`, moving watermark, progress, sequential unlock.
- [ ] **T8.3 Courses admin and learners.** Admin unlock, learners table and login (LRN-01), public catalog.
- [ ] **T8.4 Certificates.** STU-17.
- [ ] **T8.5 Web: learning content admin.** Needs T8.1. Split first. `admin/learning`: courses → modules → lessons, upload video/audio/textbook to R2, start packaging and show progress, free-preview flag, publish. See [12](./12-web-changes.md) §3.

## S-E and S-F: remaining staff modules (staff weeks 17–24)

- [ ] **T9.1 S5 academics.** Split first.
- [ ] **T9.2 S6 attendance admin.** Split first.
- [ ] **T9.3 ✋ S8 HR and payroll.** Split first. Payslip parity test.
- [ ] **T9.4 S9 finance and assets.** Split first.
- [ ] **T9.5 S10 certificates and ID cards.** Split first.
- [ ] **T9.6 S11 reports.** Split first.
- [ ] **T9.7 S12 placement.** Split first.
- [ ] **T9.8 S13 system administration.** Split first. Backups, API tokens and webhook setup stay web-only ([08 §7](./08-api-catalogue.md#7-web-only-on-purpose-no-api)).
- [ ] **T9.9 Announcements.** STF-12, in the web admin and the Staff app: compose, audience, schedule, push stats ([09 §8](./09-push-notifications.md#8-apis-and-tables), [12](./12-web-changes.md) §3).
- [ ] **T9.10 Coverage check.** Script that compares `php artisan route:list` with the API routes and lists any web action from 08 §8 with no API. Done when the list is empty or every item is on the web-only list.

## Phase 6: Alumni, analytics and launch (student weeks 15–16)

- [ ] **T10.1 Alumni.** STU-18.
- [ ] **T10.2 Account deletion.** BE-16, STU-20.
- [ ] **T10.4 ✋ Web: retire the old student portal.** After the Play launch: `/student/*` login disabled, a "Get the UVCHM app" page with the Play link; `StudentPortalLogsController` history kept. Owner picks the date.
- [ ] **T10.3 Launch checks.** Full device checklist, Data Safety form, staged rollout, restore-from-backup test.

## After launch

- [ ] **T11 Phase 7 AI practice.** Split first, only after Decision #7. [03 Module 11](./03-features-and-enhancements.md#module-11-ai-interview-coach--subject-quizzes).
- [ ] **T12 Phase 8 Telugu tracks.** Split first, only after Decision #8. [03 Module 12](./03-features-and-enhancements.md#module-12-telugu-subtitles--dubbed-audio).
